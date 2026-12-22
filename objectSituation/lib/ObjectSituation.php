<?php
/**
 * Derives the current situation of an object from its history (history tracking policy) and stores it
 * in metadata elements of the object, so that searches, facets, sets and reports can use it natively.
 */
class ObjectSituation {
	# -------------------------------------------------------
	/** @var Configuration */
	private $config;
	/** @var bool true while the plugin itself is saving an object: its own save must not trigger a new computation */
	private static $writing = false;
	# -------------------------------------------------------
	public function __construct(Configuration $config) {
		$this->config = $config;
	}
	# -------------------------------------------------------
	public static function isWriting() : bool {
		return self::$writing;
	}
	# -------------------------------------------------------
	/** Tables whose records appear in the rules */
	public function trackedTables() : array {
		return array_values(array_unique(array_filter(array_map(fn($r) => $r['table'] ?? null, $this->rules()))));
	}
	# -------------------------------------------------------
	private function rules() : array {
		$rules = $this->config->getAssoc('rules');
		return is_array($rules) ? $rules : [];
	}
	# -------------------------------------------------------
	/**
	 * Situation of one object, computed and not stored.
	 *
	 * @return array|null ['situation' => list item code, 'record' => text, 'return' => date text or null], null when no rule applies
	 */
	public function compute(ca_objects $t_object) : ?array {
		$policy = (string)$this->config->get('policy');
		if (!ca_objects::isValidHistoryTrackingCurrentValuePolicy($policy)) { return null; }
		$history = $t_object->getHistory(['policy' => $policy, 'noCache' => true]);
		if (!is_array($history)) { return null; }
		$now = time();
		foreach($history as $entries) {				// most recent first
			foreach($entries as $entry) {
				if (($entry['status'] ?? null) === 'FUTURE') { continue; }
				if (!($rule = $this->matchingRule($entry))) { continue; }
				$end = $this->endOf($entry, $rule);
				if (!is_null($end['timestamp']) && ($end['timestamp'] < $now)) { continue; }		// over: look at older entries
				// The relationship between the object and the record may say more than the record: this object
				// came back earlier than the others, or is expected back on a date of its own
				$own = $this->relationDates($entry, $rule);
				if (!is_null($own['end']['timestamp']) && ($own['end']['timestamp'] < $now)) { continue; }
				if (!is_null($own['return']['text'])) { $end = $own['return']; }
				return [
					'situation' => (string)$rule['situation'],
					'record' => trim(html_entity_decode(strip_tags((string)($entry['display'] ?? '')), ENT_QUOTES)),
					'return' => $end['text']
				];
			}
		}
		return null;
	}
	# -------------------------------------------------------
	private function matchingRule(array $entry) : ?array {
		$table = Datamodel::getTableName((int)($entry['current_table_num'] ?? 0));
		foreach($this->rules() as $rule) {
			if (($rule['table'] ?? null) !== $table) { continue; }
			$types = $rule['types'] ?? null;
			if (is_array($types) && sizeof($types)) {
				$type_code = caGetListItemIdno((int)($entry['current_type_id'] ?? 0));
				if (!in_array($type_code, $types, true)) { continue; }
			}
			return $rule;
		}
		return null;
	}
	# -------------------------------------------------------
	/** End of the record behind a history entry: ['timestamp' => unix time or null, 'text' => displayable date or null] */
	private function endOf(array $entry, array $rule) : array {
		$none = ['timestamp' => null, 'text' => null];
		$specs = $rule['end_date'] ?? null;
		if (!$specs) { return $none; }
		if (!is_array($specs)) { $specs = [$specs]; }
		if (!($t_record = Datamodel::getInstance((string)$rule['table'], true)) || !$t_record->load((int)$entry['current_row_id'])) { return $none; }
		return $this->lastDayOf($t_record, $specs);
	}
	# -------------------------------------------------------
	/** Parsed end of the first date found among elements of a record: ['timestamp' => unix time or null, 'text' => date or null] */
	private function lastDayOf(BaseModel $t_record, array $specs) : array {
		$o_tep = new TimeExpressionParser();
		foreach($specs as $spec) {
			$value = trim((string)$t_record->get($spec));
			if (!strlen($value) || !$o_tep->parse($value)) { continue; }
			$stamps = $o_tep->getUnixTimestamps();
			if (!is_array($stamps) || !isset($stamps['end'])) { continue; }
			$o_end = new TimeExpressionParser();
			$o_end->setUnixTimestamps($stamps['end'], $stamps['end']);
			return ['timestamp' => (int)$stamps['end'], 'text' => $o_end->getText(['timeOmit' => true])];
		}
		return ['timestamp' => null, 'text' => null];
	}
	# -------------------------------------------------------
	/**
	 * Dates carried by the relationship between the object and the record of a history entry.
	 * 'end' is the actual end for this object (rule key relation_end), 'return' its expected return (relation_return).
	 */
	private function relationDates(array $entry, array $rule) : array {
		$none = ['timestamp' => null, 'text' => null];
		$dates = ['end' => $none, 'return' => $none];
		$relation_id = (int)($entry['relation_id'] ?? 0);
		if (!$relation_id || (empty($rule['relation_end']) && empty($rule['relation_return']))) { return $dates; }
		$path = Datamodel::getPath('ca_objects', (string)$rule['table']);
		if (!is_array($path) || (sizeof($path) !== 3)) { return $dates; }
		$rel_table = array_keys($path)[1];
		if (!($t_rel = Datamodel::getInstance($rel_table, true)) || !$t_rel->load($relation_id)) { return $dates; }
		foreach(['end' => 'relation_end', 'return' => 'relation_return'] as $key => $option) {
			$codes = $rule[$option] ?? null;
			if (!$codes) { continue; }
			$dates[$key] = $this->lastDayOf($t_rel, array_map(fn($c) => "{$rel_table}.{$c}", is_array($codes) ? $codes : [$codes]));
		}
		return $dates;
	}
	# -------------------------------------------------------
	/**
	 * Computes the situation of an object and stores it when it differs from what the object holds.
	 *
	 * @return bool|null true when the object was changed, false when it was already up to date, null on error
	 */
	public function update(int $object_id) : ?bool {
		$t_object = new ca_objects($object_id);
		if (!$t_object->getPrimaryKey() || (bool)$t_object->get('deleted')) { return null; }
		$situation_code = (string)$this->config->get('situation_element');
		if (!$situation_code || !ca_metadata_elements::getElementID($situation_code)) { return null; }

		$computed = $this->compute($t_object);
		$wanted = [
			$situation_code => $computed['situation'] ?? '',
			(string)$this->config->get('record_element') => $computed['record'] ?? '',
			(string)$this->config->get('return_element') => $computed['return'] ?? ''
		];
		unset($wanted['']);

		$changed = false;
		foreach($wanted as $code => $value) {
			if (!ca_metadata_elements::getElementID($code)) { continue; }
			$current = ($code === $situation_code)
				? (string)$t_object->get("ca_objects.{$code}", ['convertCodesToIdno' => true])
				: trim((string)$t_object->get("ca_objects.{$code}"));
			if ($current === (string)$value) { continue; }
			$changed = true;
			if (!strlen((string)$value)) {
				$t_object->removeAttributes($code);
			} else {
				$t_object->replaceAttribute([$code => $value], $code);
			}
		}
		if (!$changed) { return false; }

		self::$writing = true;
		try {
			$t_object->update();
		} finally {
			self::$writing = false;
		}
		return $t_object->numErrors() ? null : true;
	}
	# -------------------------------------------------------
	/** Objects linked to a record of one of the tracked tables */
	public function objectsLinkedTo(string $table, int $row_id, int $limit) : array {
		if (!($t_record = Datamodel::getInstance($table, true)) || !$t_record->load($row_id)) { return []; }
		$ids = $t_record->getRelatedItems('ca_objects', ['returnAs' => 'ids', 'limit' => $limit + 1]);
		return is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : [];
	}
	# -------------------------------------------------------
	/**
	 * Recomputes a slice of all objects, in primary key order, starting after $after_id.
	 *
	 * @return array ['processed' => n, 'changed' => n, 'errors' => n, 'last_id' => last object looked at, 0 once the end is reached]
	 */
	public function updateSlice(int $after_id, int $count) : array {
		$o_db = new Db();
		$qr = $o_db->query("SELECT object_id FROM ca_objects WHERE deleted = 0 AND object_id > ? ORDER BY object_id LIMIT ".max(1, $count), [$after_id]);
		$result = ['processed' => 0, 'changed' => 0, 'errors' => 0, 'last_id' => 0];
		while($qr->nextRow()) {
			$result['last_id'] = (int)$qr->get('object_id');
			$result['processed']++;
			$outcome = $this->update($result['last_id']);
			if ($outcome === true) { $result['changed']++; } elseif (is_null($outcome)) { $result['errors']++; }
		}
		if ($result['processed'] < $count) { $result['last_id'] = 0; }
		return $result;
	}
	# -------------------------------------------------------
}
