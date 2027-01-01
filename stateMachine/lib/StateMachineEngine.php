<?php
/**
 * Moves records through their machine.
 *
 * The state of a record is never taken for granted: it is derived again from the last thing a person
 * did (a decision by button, a status typed by hand, the entry in the process), by replaying from
 * there every automatic transition whose conditions hold. A condition that stops holding (a condition
 * report deleted, a return date corrected) therefore takes the record back, with no rule to declare.
 * A status set by a person is kept: the machine only moves on from it when a transition allows it.
 */
class StateMachineEngine {
	# -------------------------------------------------------
	/** @var StateMachineConfig */
	private $config;
	/** @var bool true while the engine saves a record: the hooks must not queue it again */
	private static $writing = false;
	/** @var array labels of list items, by "element/code" */
	private static $labels = [];
	# -------------------------------------------------------
	public function __construct(StateMachineConfig $config) {
		$this->config = $config;
	}
	# -------------------------------------------------------
	public static function isWriting() : bool {
		return self::$writing;
	}
	# -------------------------------------------------------
	/** Machine a record belongs to, null when none (or when its type was retired) */
	public function machineFor(BaseModel $t_record) : ?array {
		$table = $t_record->tableName();
		$type = method_exists($t_record, 'getTypeCode') ? (string)$t_record->getTypeCode() : '';
		foreach($this->config->machines() as $machine) {
			if ($machine['table'] !== $table) { continue; }
			if (sizeof($machine['types']) && !in_array($type, $machine['types'], true)) { continue; }
			if (!ca_metadata_elements::getElementID($machine['status_element'])) { continue; }
			return $machine;
		}
		return null;
	}
	# -------------------------------------------------------
	public function stateOf(BaseModel $t_record, array $machine) : string {
		return (string)$t_record->get($machine['table'].'.'.$machine['status_element'], ['convertCodesToIdno' => true]);
	}
	# -------------------------------------------------------
	/** Label of a state: the one of the machine file, else the one of the list item */
	public function stateLabel(array $machine, ?string $state) : string {
		if (!strlen((string)$state)) { return ''; }
		if (strlen($label = (string)($machine['states'][$state]['label'] ?? ''))) { return $label; }
		$key = $machine['status_element'].'/'.$state;
		if (isset(self::$labels[$key])) { return self::$labels[$key]; }
		$label = $state;
		if (($list_id = ca_metadata_elements::getElementListID($machine['status_element'])) && ($item_id = caGetListItemID($list_id, $state))) {
			$label = (string)caGetListItemByIDForDisplay($item_id) ?: $state;
		}
		return self::$labels[$key] = $label;
	}
	# -------------------------------------------------------
	/** Code of the default item of the status list, '' when there is none */
	private function defaultOf(array $machine) : string {
		if (!($list_id = ca_metadata_elements::getElementListID($machine['status_element']))) { return ''; }
		$t_list = new ca_lists();
		$item_id = $t_list->getDefaultItemID($list_id);
		return $item_id ? (string)caGetListItemIdno($item_id) : '';
	}
	# -------------------------------------------------------
	/** Automatic transitions leaving a state, in the order of the machine file */
	private function automaticFrom(array $machine, string $state) : array {
		return array_filter($machine['transitions'], fn($t) => empty($t['button']) && in_array($state, $t['from'], true) && ((string)$t['to'] !== $state));
	}
	# -------------------------------------------------------
	/** Loops that brought the record into a state: ['loops' => count, 'last_loop' => unix time or null] */
	private function loopContext(array $log, string $state) : array {
		$loops = array_values(array_filter($log, fn($e) => (int)$e['is_loop'] && ($e['to_state'] === $state)));
		return ['loops' => sizeof($loops), 'last_loop' => sizeof($loops) ? (int)end($loops)['logged_at'] : null];
	}
	# -------------------------------------------------------
	/**
	 * Replays the automatic transitions from a state.
	 *
	 * @return array ['path' => [[state, transition code or null], ...] starting with the given state,
	 *                'blocked' => ['transition' => code, 'tests' => results] for the first automatic transition that does not hold, or null]
	 */
	private function replay(BaseModel $t_record, array $machine, string $from, array $log) : array {
		$path = [[$from, null]];
		$seen = [$from => true];
		$blocked = null;
		$state = $from;
		for($i = 0; $i <= sizeof($machine['states']); $i++) {
			$moved = false;
			foreach($this->automaticFrom($machine, $state) as $code => $transition) {
				$result = StateMachineConditions::evaluate($t_record, $transition['when'], $this->loopContext($log, $state));
				if ($result['ok'] && !isset($seen[(string)$transition['to']])) {
					$state = (string)$transition['to'];
					$seen[$state] = true;
					$path[] = [$state, (string)$code];
					$moved = true;
					$blocked = null;
					break;
				}
				if (!$result['ok'] && is_null($blocked)) { $blocked = ['transition' => (string)$code, 'tests' => $result['tests']]; }
			}
			if (!$moved) { break; }
		}
		return ['path' => $path, 'blocked' => $blocked];
	}
	# -------------------------------------------------------
	/**
	 * Recomputes a record and stores its new state when it differs.
	 *
	 * @param array $context ['origin' => [table_num, row_id] of the record whose saving led here, or null for the periodic sweep]
	 * @return bool true when the state changed
	 */
	public function process(BaseModel $t_record, array $context=[]) : bool {
		if (!($machine = $this->machineFor($t_record)) || !StateMachineStore::installed()) { return false; }
		if ($t_record->hasField('deleted') && (bool)$t_record->get('deleted')) { return false; }
		if ($machine['kind'] === 'derived') { return $this->processDerived($t_record, $machine, $context); }
		if ($machine['kind'] === 'manual') { return $this->processManual($t_record, $machine); }

		$table_num = (int)$t_record->tableNum();
		$row_id = (int)$t_record->getPrimaryKey();
		$log = StateMachineStore::logOf($table_num, $row_id);
		$last = sizeof($log) ? end($log) : null;
		$current = $this->stateOf($t_record, $machine);
		$steps = [];

		if (!isset($machine['states'][$current])) {
			// A record without status, or left on the default value of the list, enters the machine. Any
			// other status foreign to the process was chosen by somebody: the machine stays silent.
			if (!isset($machine['states'][$machine['initial']]) || (strlen($current) && ($current !== $this->defaultOf($machine)))) { return false; }
			$steps[] = ['from' => $current ?: null, 'to' => $machine['initial'], 'mode' => 'init', 'reason' => IdC::_t('Entry in the process')];
			$anchor = $machine['initial'];
		} elseif (!$last) {
			// a record that had its status before the machine was switched on: taken as it is, silently
			StateMachineStore::log(['table_num' => $table_num, 'row_id' => $row_id, 'machine' => $machine['code'], 'from' => null, 'to' => $current, 'mode' => 'init']);
			$anchor = $current;
		} elseif ($last['to_state'] !== $current) {
			// somebody typed a status in the form
			$user = $this->lastEditor($t_record);
			$steps[] = ['from' => $last['to_state'], 'to' => $current, 'mode' => 'manual', 'reason' => IdC::_t('Status set by hand'), 'origin_text' => $user['name'], 'user_id' => $user['id']];
			$anchor = $current;
		} else {
			$anchor = $current;
			for($i = sizeof($log) - 1; $i >= 0; $i--) {
				if (in_array($log[$i]['mode'], ['init', 'button', 'manual'], true)) { $anchor = (string)$log[$i]['to_state']; break; }
			}
			if (!isset($machine['states'][$anchor])) { $anchor = $current; }
		}
		$position = sizeof($steps) ? (string)end($steps)['to'] : $current;

		$replay = $this->replay($t_record, $machine, $anchor, $log);
		$states = array_column($replay['path'], 0);
		$target = (string)end($states);
		$origin = $context['origin'] ?? null;

		if ($target !== $position) {
			$at = array_search($position, $states, true);
			if (($at !== false) && ($at < sizeof($states) - 1)) {
				// forward: one history entry per step
				for($i = $at + 1; $i < sizeof($states); $i++) {
					$code = $replay['path'][$i][1];
					$transition = $machine['transitions'][$code];
					$steps[] = [
						'from' => $states[$i - 1], 'to' => $states[$i], 'mode' => 'auto', 'transition' => $code,
						'reason' => (string)($transition['reason'] ?? '') ?: join(', ', array_filter(array_map(fn($c, $k) => empty($c['advisory']) ? (string)($c['label'] ?? $k) : '', $transition['when'], array_keys($transition['when'])), 'strlen')),	// advisory conditions do not make the step: they stay out of its reason
						'origin' => $origin
					];
				}
			} else {
				// backward: what justified the state no longer holds
				$failing = [];
				foreach(($replay['blocked']['tests'] ?? []) as $test) { if (!$test['ok'] && empty($test['advisory'])) { $failing[] = $test['label']; } }
				$steps[] = [
					'from' => $position, 'to' => $target, 'mode' => 'auto', 'transition' => $replay['blocked']['transition'] ?? null,
					'reason' => IdC::_t('No longer true: %1', join(', ', $failing) ?: '?'), 'origin' => $origin
				];
			}
		}
		if (!sizeof($steps)) { return false; }
		return $this->write($t_record, $machine, $steps);
	}
	# -------------------------------------------------------
	/**
	 * A status the users type themselves, with no rule: the machine only writes the history, one entry
	 * each time the status found differs from the last one it saw.
	 */
	private function processManual(BaseModel $t_record, array $machine) : bool {
		$table_num = (int)$t_record->tableNum();
		$row_id = (int)$t_record->getPrimaryKey();
		$log = StateMachineStore::logOf($table_num, $row_id);
		$last = sizeof($log) ? end($log) : null;
		$current = $this->stateOf($t_record, $machine);
		if (!strlen($current) || ($last && ((string)$last['to_state'] === $current))) { return false; }
		$user = $this->lastEditor($t_record);
		$step = ['from' => $last ? (string)$last['to_state'] : null, 'to' => $current, 'mode' => $last ? 'manual' : 'init',
			'reason' => $last ? IdC::_t('Status set by hand') : IdC::_t('First status'), 'origin_text' => $user['name'], 'user_id' => $user['id']];
		return $this->write($t_record, $machine, [$step]);
	}
	# -------------------------------------------------------
	private function processDerived(BaseModel $t_record, array $machine, array $context) : bool {
		$resolved = StateMachineHistoryResolver::resolve($t_record, $machine);
		$table = $machine['table'];
		$current = $this->stateOf($t_record, $machine);
		$target = (string)($resolved['state'] ?? '');
		if (strlen($target) && !isset($machine['states'][$target])) { return false; }

		// elements written along with the state
		$outputs = [];
		foreach(['record', 'return'] as $key) {
			$code = (string)($machine['outputs'][$key] ?? '');
			if (!$code || !ca_metadata_elements::getElementID($code)) { continue; }
			$wanted = (string)($resolved[$key] ?? '');
			if (trim((string)$t_record->get("{$table}.{$code}")) !== $wanted) { $outputs[$code] = $wanted; }
		}
		$steps = [];
		if ($target !== $current) {
			$steps[] = [
				'from' => $current ?: null, 'to' => $target, 'mode' => 'auto',
				'reason' => (string)($resolved['record'] ?? '') ?: IdC::_t('Nothing in the history any more'),
				'origin' => $resolved['origin'] ?? ($context['origin'] ?? null)
			];
		}
		if (!sizeof($steps) && !sizeof($outputs)) { return false; }
		$this->write($t_record, $machine, $steps, $outputs);
		return sizeof($steps) > 0;
	}
	# -------------------------------------------------------
	/**
	 * A decision taken by a person, through a button.
	 *
	 * @return array ['ok' => bool, 'message' => text]
	 */
	public function decide(BaseModel $t_record, string $transition_code, ca_users $t_user) : array {
		if (!($machine = $this->machineFor($t_record)) || !StateMachineStore::installed()) { return ['ok' => false, 'message' => IdC::_t('This record follows no process')]; }
		$transition = $machine['transitions'][$transition_code] ?? null;
		$current = $this->stateOf($t_record, $machine);
		if (!$transition || empty($transition['button']) || !in_array($current, $transition['from'], true)) {
			return ['ok' => false, 'message' => IdC::_t('This decision is not available from the current status')];
		}
		$log = StateMachineStore::logOf((int)$t_record->tableNum(), (int)$t_record->getPrimaryKey());
		$result = StateMachineConditions::evaluate($t_record, $transition['when'], $this->loopContext($log, $current));
		if (!$result['ok']) {
			$failing = array_map(fn($t) => $t['label'], array_filter($result['tests'], fn($t) => !$t['ok'] && empty($t['advisory'])));
			return ['ok' => false, 'message' => IdC::_t('Missing: %1', join(', ', $failing))];
		}
		$sets = [];
		foreach(is_array($transition['set'] ?? null) ? $transition['set'] : [] as $code => $value) {
			if (!ca_metadata_elements::getElementID((string)$code) || strlen(trim((string)$t_record->get($machine['table'].'.'.$code)))) { continue; }
			$sets[(string)$code] = ($value === 'today') ? date('Y-m-d') : (string)$value;
		}
		$name = trim($t_user->get('fname').' '.$t_user->get('lname')) ?: (string)$t_user->get('user_name');
		$step = [
			'from' => $current, 'to' => (string)$transition['to'], 'mode' => 'button', 'transition' => $transition_code, 'loop' => !empty($transition['loop']),
			'reason' => (string)($transition['reason'] ?? '') ?: (string)$transition['button'],
			'origin_text' => $name, 'user_id' => (int)$t_user->getPrimaryKey()
		];
		if (!$this->write($t_record, $machine, [$step], $sets)) {
			return ['ok' => false, 'message' => join('; ', $t_record->getErrors()) ?: IdC::_t('The record could not be saved')];
		}
		return ['ok' => true, 'message' => IdC::_t('%1: status is now "%2"', (string)$transition['button'], $this->stateLabel($machine, (string)$transition['to']))];
	}
	# -------------------------------------------------------
	/** Stores the last state of a series of steps, one history entry per step, and extra element values */
	private function write(BaseModel $t_record, array $machine, array $steps, array $values=[]) : bool {
		global $g_ui_locale_id;
		$table_num = (int)$t_record->tableNum();
		$row_id = (int)$t_record->getPrimaryKey();
		$status = $machine['status_element'];
		$history = (string)$this->config->get('history_element');
		$fields = $this->config->getAssoc('history_fields');
		$has_history = $history && ca_metadata_elements::getElementID($history) && $this->elementApplies($t_record, $history);

		foreach($steps as $i => $step) {
			$steps[$i]['origin_text'] = $step['origin_text'] ?? $this->originText($step['origin'] ?? null, $table_num, $row_id);
			if (!$has_history) { continue; }
			$entry = ['locale_id' => $g_ui_locale_id];
			foreach([
				'from' => $this->stateLabel($machine, $step['from'] ?? null),
				'to' => $this->stateLabel($machine, $step['to']),
				'reason' => (string)$step['reason'],
				'date' => date('Y-m-d H:i'),
				'origin' => $steps[$i]['origin_text']
			] as $key => $value) {
				if (!empty($fields[$key]) && ca_metadata_elements::getElementID((string)$fields[$key]) && strlen((string)$value)) { $entry[(string)$fields[$key]] = $value; }
			}
			$t_record->addAttribute($entry, $history);
		}
		if (sizeof($steps)) {
			$final = (string)end($steps)['to'];
			if (strlen($final)) { $t_record->replaceAttribute(['locale_id' => $g_ui_locale_id, $status => $final], $status); } else { $t_record->removeAttributes($status); }
		}
		foreach($values as $code => $value) {
			if (strlen((string)$value)) { $t_record->replaceAttribute(['locale_id' => $g_ui_locale_id, $code => $value], $code); } else { $t_record->removeAttributes($code); }
		}

		self::$writing = true;
		try {
			$t_record->update();
		} finally {
			self::$writing = false;
		}
		if ($t_record->numErrors()) {
			caLogEvent('ERR', 'stateMachine: '.$t_record->tableName().' '.$row_id.': '.join('; ', $t_record->getErrors()), 'StateMachineEngine::write');
			return false;
		}
		foreach($steps as $step) {
			$report = $machine['transitions'][(string)($step['transition'] ?? '')]['report'] ?? null;
			if (is_array($report)) { $this->report($t_record, $report); }
		}
		foreach($steps as $step) {
			StateMachineStore::log([
				'table_num' => $table_num, 'row_id' => $row_id, 'machine' => $machine['code'],
				'from' => $step['from'] ?? null, 'to' => $step['to'], 'transition' => $step['transition'] ?? null, 'mode' => $step['mode'],
				'loop' => !empty($step['loop']), 'origin_table_num' => $step['origin'][0] ?? null, 'origin_row_id' => $step['origin'][1] ?? null,
				'user_id' => $step['user_id'] ?? null
			]);
		}
		return true;
	}
	# -------------------------------------------------------
	/**
	 * Copies values of a record to the records linked to it, when a transition says so (the condition
	 * found by a report, written on the object once the report is validated).
	 *
	 *   report = { to = ca_objects, only_newer = proc_dates_reelles, values = { target element = source element or ^template } }
	 *
	 * A target element that does not exist, or is not bound to the type of the linked record, is left out.
	 * With only_newer, a linked record whose target date is later than the date of this record is left alone.
	 */
	private function report(BaseModel $t_record, array $report) : void {
		global $g_ui_locale_id;
		$table = $t_record->tableName();
		$other = (string)($report['to'] ?? '');
		$values = is_array($report['values'] ?? null) ? $report['values'] : [];
		if (!Datamodel::tableExists($other) || !sizeof($values)) { return; }
		$date_source = (string)($report['only_newer'] ?? '');
		$date_target = $date_source ? (string)(array_search($date_source, $values, true) ?: '') : '';
		$own = $date_source ? StateMachineConditions::dateBounds($t_record, "{$table}.{$date_source}") : null;
		foreach(array_unique(array_map('intval', (array)$t_record->getRelatedItems($other, ['returnAs' => 'ids']))) as $other_id) {
			if (!($t_other = StateMachineConditions::load($other, $other_id)) || ($t_other->hasField('deleted') && (bool)$t_other->get('deleted'))) { continue; }
			if ($own && $date_target && ($theirs = StateMachineConditions::dateBounds($t_other, "{$other}.{$date_target}")) && ($theirs['start'] > $own['start'])) { continue; }
			$changed = false;
			foreach($values as $target => $source) {
				$target = (string)$target; $source = (string)$source;
				if (!ca_metadata_elements::getElementID($target) || !$this->elementApplies($t_other, $target)) { continue; }
				$value = (strpos($source, '^') !== false)
					? trim(strip_tags((string)$t_record->getWithTemplate($source)))
					: trim((string)$t_record->get("{$table}.{$source}", ['convertCodesToIdno' => true]));
				if (!strlen($value)) { continue; }
				$t_other->replaceAttribute(['locale_id' => $g_ui_locale_id, $target => $value], $target);
				$changed = true;
			}
			if (!$changed) { continue; }
			$t_other->update();
			if ($t_other->numErrors()) { caLogEvent('ERR', 'stateMachine: report to '.$other.' '.$other_id.': '.join('; ', $t_other->getErrors()), 'StateMachineEngine::report'); }
		}
	}
	# -------------------------------------------------------
	/** Is an element bound to the type of a record? */
	private function elementApplies(BaseModel $t_record, string $element) : bool {
		$codes = $t_record->getApplicableElementCodes(method_exists($t_record, 'getTypeID') ? $t_record->getTypeID() : null, false, false);
		return is_array($codes) && in_array($element, $codes, true);
	}
	# -------------------------------------------------------
	/** Text naming what caused a change: another record, or the periodic pass */
	private function originText(?array $origin, int $table_num, int $row_id) : string {
		if (!is_array($origin) || !(int)($origin[0] ?? 0) || !(int)($origin[1] ?? 0)) { return IdC::_t('Periodic check'); }
		if (((int)$origin[0] === $table_num) && ((int)$origin[1] === $row_id)) { return IdC::_t('Saving of this record'); }
		$table = Datamodel::getTableName((int)$origin[0]);
		if (!$table || !($t = StateMachineConditions::load($table, (int)$origin[1]))) { return IdC::_t('Periodic check'); }
		if ($t instanceof BaseRelationshipModel) { return IdC::_t('Change of a relationship'); }
		$label = method_exists($t, 'getLabelForDisplay') ? trim((string)$t->getLabelForDisplay()) : '';
		$idno = $t->hasField('idno') ? (string)$t->get('idno') : '';
		$type = method_exists($t, 'getTypeName') ? (string)$t->getTypeName() : '';
		return trim(($type ? $type.' : ' : '').$label.($idno ? " ({$idno})" : ''));
	}
	# -------------------------------------------------------
	/** Last person who changed a record, from the change log */
	private function lastEditor(BaseModel $t_record) : array {
		$info = $t_record->getLastChangeTimestamp();
		$name = is_array($info) ? trim(($info['fname'] ?? '').' '.($info['lname'] ?? '')) : '';
		return ['id' => is_array($info) ? ((int)($info['user_id'] ?? 0) ?: null) : null, 'name' => $name ?: IdC::_t('Manual entry')];
	}
	# -------------------------------------------------------
	/**
	 * Where a record stands in its machine, for the timeline and the diagram.
	 *
	 * @return array|null null when the record follows no machine
	 */
	/**
	 * Status history of a record as the users read it, newest first:
	 * [['date' => ..., 'from' => ..., 'to' => ..., 'reason' => ..., 'origin' => ...]]
	 */
	public function history(BaseModel $t_record, int $limit=200) : array {
		$history = (string)$this->config->get('history_element');
		$fields = $this->config->getAssoc('history_fields');
		if (!$history || !ca_metadata_elements::getElementID($history)) { return []; }
		$values = $t_record->get($t_record->tableName().'.'.$history, ['returnWithStructure' => true, 'convertCodesToDisplayText' => true]);
		$rows = [];
		foreach((is_array($values) ? $values : []) as $attributes) {
			foreach((is_array($attributes) ? $attributes : []) as $attribute_id => $attribute) {
				$row = ['id' => (int)$attribute_id];
				foreach(['date', 'from', 'to', 'reason', 'origin'] as $key) { $row[$key] = trim(strip_tags((string)($attribute[(string)($fields[$key] ?? '')] ?? ''))); }
				$rows[] = $row;
			}
		}
		usort($rows, fn($a, $b) => $b['id'] <=> $a['id']);
		return array_slice($rows, 0, $limit);
	}
	# -------------------------------------------------------
	public function describe(BaseModel $t_record) : ?array {
		if (!($machine = $this->machineFor($t_record))) { return null; }
		$table_num = (int)$t_record->tableNum();
		$row_id = (int)$t_record->getPrimaryKey();
		$log = StateMachineStore::logOf($table_num, $row_id);
		$current = $this->stateOf($t_record, $machine);
		$described = [
			'machine' => $machine['code'], 'label' => $machine['label'], 'layout' => $machine['layout'], 'kind' => $machine['kind'],
			'current' => $current, 'current_label' => $this->stateLabel($machine, $current),
			'states' => [], 'exit' => null, 'at' => $current, 'mentions' => [], 'next' => null, 'buttons' => [], 'detail' => null,
			'visited' => array_values(array_unique(array_filter(array_merge(array_column($log, 'from_state'), array_column($log, 'to_state'))))),
			// a state can ask for the editing form to be closed (a validated report is reopened before it is changed)
			'locked' => !empty($machine['states'][$current]['locked']),
		];
		$trunk = ($machine['layout'] === 'set') ? array_keys($machine['states']) : StateMachineConfig::trunk($machine);
		foreach($trunk as $state) {
			$step = ['code' => $state, 'label' => $this->stateLabel($machine, $state), 'color' => (string)($machine['states'][$state]['color'] ?? '607D8B')];
			// a derived state is not chosen: it says how it is reached, and may offer the way to get there (keys how, action)
			if (strlen($how = trim((string)($machine['states'][$state]['how'] ?? '')))) { $step['how'] = $how; }
			if (is_array($machine['states'][$state]['action'] ?? null)) { $step['action'] = $machine['states'][$state]['action']; }
			$described['states'][] = $step;
		}
		if (!empty($machine['states'][$current]['exit'])) {
			// the timeline freezes where the process stopped
			$described['exit'] = ['code' => $current, 'label' => $this->stateLabel($machine, $current), 'color' => (string)($machine['states'][$current]['color'] ?? 'C62828')];
			$at = null;
			for($i = sizeof($log) - 1; $i >= 0; $i--) {
				if (($log[$i]['to_state'] === $current) && in_array((string)$log[$i]['from_state'], $trunk, true)) { $at = (string)$log[$i]['from_state']; break; }
			}
			$described['at'] = $at;
		}
		// loops, counted per transition
		$counts = [];
		foreach($log as $entry) { if ((int)$entry['is_loop'] && $entry['transition']) { $counts[$entry['transition']] = ($counts[$entry['transition']] ?? 0) + 1; } }
		foreach($counts as $code => $count) {
			$mention = (string)($machine['transitions'][$code]['mention'] ?? '') ?: IdC::_t('went back');
			$described['mentions'][] = ($count > 1) ? IdC::_t('%1 %2 times', $mention, $count) : IdC::_t('%1 once', $mention);
		}
		if ($machine['kind'] === 'manual') { return $described; }
		if ($machine['kind'] === 'derived') {
			$parts = [];
			foreach(['record', 'return'] as $key) {
				$code = (string)($machine['outputs'][$key] ?? '');
				if ($code && strlen($value = trim((string)$t_record->get($machine['table'].'.'.$code)))) { $parts[$key] = $value; }
			}
			if (isset($parts['record'])) { $described['detail'] = $parts['record'].(isset($parts['return']) ? ' — '.IdC::_t('until %1', $parts['return']) : ''); }
			return $described;
		}
		if (!isset($machine['states'][$current])) { return $described; }

		// what the next automatic step is waiting for
		foreach($this->automaticFrom($machine, $current) as $code => $transition) {
			$result = StateMachineConditions::evaluate($t_record, $transition['when'], $this->loopContext($log, $current));
			$described['next'] = ['to' => (string)$transition['to'], 'to_label' => $this->stateLabel($machine, (string)$transition['to']), 'ok' => $result['ok'], 'tests' => array_values($result['tests'])];
			break;
		}
		// decisions that can be taken from here
		foreach($machine['transitions'] as $code => $transition) {
			if (empty($transition['button']) || !in_array($current, $transition['from'], true)) { continue; }
			$result = StateMachineConditions::evaluate($t_record, $transition['when'], $this->loopContext($log, $current));
			$described['buttons'][] = [
				'code' => (string)$code, 'label' => (string)$transition['button'], 'style' => (string)($transition['style'] ?? ''), 'enabled' => $result['ok'],
				'missing' => array_values(array_map(fn($t) => $t['label'], array_filter($result['tests'], fn($t) => !$t['ok'] && empty($t['advisory']))))
			];
		}
		return $described;
	}
	# -------------------------------------------------------
	/**
	 * Records of the machines that depend on a record: those declared under "watch".
	 *
	 * @return array [[table_num, row_id], ...]
	 */
	public function dependents(BaseModel $t_record) : array {
		$table = $t_record->tableName();
		$type = method_exists($t_record, 'getTypeCode') ? (string)$t_record->getTypeCode() : '';
		$found = [];
		foreach($this->config->machines() as $machine) {
			if (!($t_machine = Datamodel::getInstance($machine['table'], true))) { continue; }
			$machine_num = (int)$t_machine->tableNum();
			foreach($machine['watch'] as $watch) {
				if (!is_array($watch) || (($watch['table'] ?? null) !== $table)) { continue; }
				$types = is_array($watch['types'] ?? null) ? $watch['types'] : [];
				if (sizeof($types) && !in_array($type, $types, true)) { continue; }
				if (($watch['link'] ?? 'related') === 'parent') {
					if ($machine['table'] !== $table) { continue; }
					foreach($this->matchingAncestors($t_machine, [(int)$t_record->getPrimaryKey()], $machine, true) as $id) { $found["{$machine_num}/{$id}"] = [$machine_num, $id]; }
					continue;
				}
				$ids = [];
				foreach(StateMachineConditions::recordAndChildren($t_record, !empty($watch['with_children'])) as $source_id) {
					$t_source = ($source_id === (int)$t_record->getPrimaryKey()) ? $t_record : StateMachineConditions::load($table, $source_id);
					if ($t_source) { $ids = array_merge($ids, array_map('intval', (array)$t_source->getRelatedItems($machine['table'], ['returnAs' => 'ids']))); }
				}
				$ids = array_values(array_unique($ids));
				if (!sizeof($ids)) { continue; }
				foreach($this->matchingAncestors($t_machine, $ids, $machine, false, !empty($watch['via_children'])) as $id) { $found["{$machine_num}/{$id}"] = [$machine_num, $id]; }
			}
		}
		unset($found[$t_record->tableNum().'/'.$t_record->getPrimaryKey()]);
		return array_values($found);
	}
	# -------------------------------------------------------
	/**
	 * Among records and, on request, their ancestors, those of the types of a machine.
	 *
	 * @param bool $ancestors_only leave the given records themselves out
	 * @param bool $climb look at the ancestors of the records that do not match
	 */
	private function matchingAncestors(BaseModel $t_instance, array $ids, array $machine, bool $ancestors_only, bool $climb=true) : array {
		$o_db = new Db();
		$table = $t_instance->tableName();
		$pk = $t_instance->primaryKey();
		$has_parent = $t_instance->hasField('parent_id');
		$has_type = $t_instance->hasField('type_id');
		$fields = $pk.($has_type ? ', type_id' : '').($has_parent ? ', parent_id' : '');
		$deleted = $t_instance->hasField('deleted') ? ' AND deleted = 0' : '';
		$matching = [];
		$level = $ids;
		for($depth = 0; ($depth < 6) && sizeof($level); $depth++) {
			$qr = $o_db->query("SELECT {$fields} FROM {$table} WHERE {$pk} IN (?){$deleted}", [$level]);
			$level = [];
			while($qr->nextRow()) {
				$type = $has_type ? (string)caGetListItemIdno((int)$qr->get('type_id')) : '';
				$is_given = ($depth === 0);
				if ((!sizeof($machine['types']) || in_array($type, $machine['types'], true)) && !($is_given && $ancestors_only)) {
					$matching[] = (int)$qr->get($pk);
				} elseif ($has_parent && $climb && ($parent_id = (int)$qr->get('parent_id'))) {
					$level[] = $parent_id;
				}
			}
		}
		return array_values(array_unique($matching));
	}
	# -------------------------------------------------------
	/**
	 * Works through the queue.
	 *
	 * @return array ['processed' => n, 'changed' => n]
	 */
	public function runQueue(int $limit, int $lock_wait=20) : array {
		$result = ['processed' => 0, 'changed' => 0];
		if (!StateMachineStore::installed()) { return $result; }
		// one worker at a time (periodic task, end of a web request): the other one waits, or leaves the queue to it
		if (!StateMachineStore::lock($lock_wait)) { return $result; }
		try {
			return $this->runQueueLocked($limit, $result);
		} finally {
			StateMachineStore::unlock();
		}
	}
	# -------------------------------------------------------
	private function runQueueLocked(int $limit, array $result) : array {
		$max_depth = max(0, (int)$this->config->get('max_cascade_depth'));
		while($result['processed'] < $limit) {
			$rows = StateMachineStore::next(min(50, $limit - $result['processed']));
			if (!sizeof($rows)) { break; }
			foreach($rows as $row) {
				// removed first: a record that fails must not block the queue, the sweep will come back to it
				StateMachineStore::remove((int)$row['table_num'], (int)$row['row_id']);
				$result['processed']++;
				try {
					$origin = (int)$row['origin_table_num'] ? [(int)$row['origin_table_num'], (int)$row['origin_row_id']] : [(int)$row['table_num'], (int)$row['row_id']];
					if ($this->handle((int)$row['table_num'], (int)$row['row_id'], (int)$row['depth'], (bool)$row['propagate'], $origin, $max_depth)) { $result['changed']++; }
				} catch (Throwable $e) {
					caLogEvent('ERR', 'stateMachine: '.$e->getMessage(), 'StateMachineEngine::runQueue');
				}
			}
		}
		return $result;
	}
	# -------------------------------------------------------
	/** Recomputes one record, then queues the records that depend on it when it changed or was saved by a user */
	private function handle(int $table_num, int $row_id, int $depth, bool $propagate, ?array $origin, int $max_depth) : bool {
		$table = Datamodel::getTableName($table_num);
		if (!$table || !($t_record = StateMachineConditions::load($table, $row_id))) { return false; }
		if ($t_record instanceof BaseRelationshipModel) {
			// a relationship was changed: both ends are concerned
			foreach([[$t_record->getLeftTableName(), $t_record->getLeftTableFieldName()], [$t_record->getRightTableName(), $t_record->getRightTableFieldName()]] as $end) {
				if (($t_end = Datamodel::getInstance($end[0], true)) && ($end_id = (int)$t_record->get($end[1]))) {
					StateMachineStore::push((int)$t_end->tableNum(), $end_id, $depth, true, $table_num, $row_id);
				}
			}
			return false;
		}
		$changed = $this->process($t_record, ['origin' => $origin]);
		if (($propagate || $changed) && ($depth < $max_depth)) {
			foreach($this->dependents($t_record) as $dependent) {
				StateMachineStore::push($dependent[0], $dependent[1], $depth + 1, false, $table_num, $row_id);
			}
		}
		return $changed;
	}
	# -------------------------------------------------------
	/**
	 * Goes over a slice of the records of every machine again, queued or not: the safety net, and the
	 * way statuses that depend on time alone get updated.
	 *
	 * @param array $cursors machine code => last primary key looked at; updated in place (0 once the end is reached)
	 * @return array ['processed' => n, 'changed' => n]
	 */
	public function sweep(int $per_machine, array &$cursors) : array {
		$result = ['processed' => 0, 'changed' => 0];
		if (($per_machine <= 0) || !StateMachineStore::installed()) { return $result; }
		$max_depth = max(0, (int)$this->config->get('max_cascade_depth'));
		$o_db = new Db();
		foreach($this->config->machines() as $machine) {
			if (!($t_instance = Datamodel::getInstance($machine['table'], true)) || !ca_metadata_elements::getElementID($machine['status_element'])) { continue; }
			$pk = $t_instance->primaryKey();
			$where = ["{$pk} > ?"];
			$params = [(int)($cursors[$machine['code']] ?? 0)];
			if ($t_instance->hasField('deleted')) { $where[] = 'deleted = 0'; }
			if (sizeof($machine['types'])) {
				// a type that was retired makes its machine silent
				$type_ids = array_values(array_filter(array_map(fn($code) => (int)$t_instance->getTypeIDForCode($code), $machine['types'])));
				if (!sizeof($type_ids)) { continue; }
				$where[] = 'type_id IN (?)';
				$params[] = $type_ids;
			}
			$qr = $o_db->query("SELECT {$pk} FROM {$machine['table']} WHERE ".join(' AND ', $where)." ORDER BY {$pk} LIMIT ".$per_machine, $params);
			$seen = 0;
			$last = 0;
			while($qr->nextRow()) {
				$last = (int)$qr->get($pk);
				$seen++;
				$result['processed']++;
				try {
					if ($this->handle((int)$t_instance->tableNum(), $last, 0, false, null, $max_depth)) { $result['changed']++; }
				} catch (Throwable $e) {
					caLogEvent('ERR', 'stateMachine: '.$e->getMessage(), 'StateMachineEngine::sweep');
				}
			}
			$cursors[$machine['code']] = ($seen < $per_machine) ? 0 : $last;
		}
		return $result;
	}
	# -------------------------------------------------------
}
