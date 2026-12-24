<?php
/**
 * Position (GET)    where a record stands in its machine, as JSON, for the timeline
 * Schema (GET)      the complete diagram of a machine, as an SVG fragment
 * Decide (POST)     a decision taken by a button: table, id, transition
 * Index (GET)       the Processes screen: every machine, its diagram, the records at each step
 * Run (POST)        one run of the periodic task, at once
 * Redraw (POST)     draws the diagrams again
 * Install (POST)    creates the tables of the plugin
 */
class MachineController extends ActionController {
	# -------------------------------------------------------
	// State-changing actions: POST with the session security token only (idc_hosting CA-19)
	const POST_ONLY_ACTIONS = ['Decide', 'Run', 'Redraw', 'Install', 'Link'];
	/** @var StateMachineConfig */
	protected $config;
	/** @var StateMachineEngine */
	protected $engine;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/stateMachine';
		$this->config = StateMachineConfig::instance($plugin_path);
		if (!$this->config->enabled()) { throw new ApplicationException(_t('stateMachine is not enabled'), 404); }
		if (!$this->request->isLoggedIn()) { throw new ApplicationException(_t('Access denied'), 403); }
		stateMachinePlugin::loadTranslations($plugin_path);
		$this->engine = new StateMachineEngine($this->config);
	}
	# -------------------------------------------------------
	/** The record named by the request, when the user may read it */
	private function record(bool $for_edit=false) : ?BaseModel {
		$table = (string)$this->request->getParameter('table', pString);
		$id = (int)$this->request->getParameter('id', pInteger);
		if (!preg_match('/^ca_[a-z_]+$/', $table) || !($t_record = StateMachineConditions::load($table, $id))) { return null; }
		if (method_exists($t_record, 'isReadable') && !$t_record->isReadable($this->request)) { return null; }
		if ($for_edit && method_exists($t_record, 'isSaveable') && !$t_record->isSaveable($this->request)) { return null; }
		return $t_record;
	}
	# -------------------------------------------------------
	private function json(array $data, int $code=200) : void {
		$this->response->setContentType('application/json');
		if ($code !== 200) { $this->response->setHTTPResponseCode($code, ''); }
		$this->response->addContent(json_encode($data, JSON_UNESCAPED_UNICODE));
	}
	# -------------------------------------------------------
	/**
	 * A writing action runs on POST, with the security token of the session. The dispatcher of the
	 * IdéesCulture fork already refuses anything else (POST_ONLY_ACTIONS); checked here too, so that the
	 * plugin does not depend on it.
	 */
	private function requirePost() : void {
		if ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !caValidateCSRFToken($this->request)) {
			throw new ApplicationException(_t('Access denied'), 403);
		}
	}
	# -------------------------------------------------------
	public function Position() {
		if (!($t_record = $this->record()) || !($described = $this->engine->describe($t_record))) { $this->json(['ok' => false], 404); return; }
		$can_decide = $this->request->user->canDoAction('can_decide_state_machines') && (!method_exists($t_record, 'isSaveable') || $t_record->isSaveable($this->request));
		if (!$can_decide) { $described['buttons'] = []; }
		$described['ok'] = true;
		$described['history'] = $this->engine->history($t_record);
		$described['table'] = $t_record->tableName();
		$described['id'] = (int)$t_record->getPrimaryKey();
		$described['pending'] = StateMachineStore::isQueued((int)$t_record->tableNum(), (int)$t_record->getPrimaryKey());
		$can_save = !method_exists($t_record, 'isSaveable') || $t_record->isSaveable($this->request);
		$actions = false;
		foreach($described['states'] as $i => $state) {
			$action = $state['action'] ?? null;
			unset($described['states'][$i]['action']);
			if (is_array($action) && $can_save && ($resolved = $this->stateAction($t_record, $action))) { $described['states'][$i]['action'] = $resolved; $actions = true; }
		}
		$described['token'] = (sizeof($described['buttons']) || $actions) ? caGenerateCSRFToken($this->request) : null;
		$this->json($described);
	}
	# -------------------------------------------------------
	/**
	 * What the user can do to bring a record into a derived state, as declared on the state (key action):
	 *   kind = bundle  the editing screen that holds a bundle (bundle = ...), where the user acts
	 *   kind = link    a record of another table to link (table, types, relationship), searched by name
	 * Returns what the timeline needs (label and URLs), null when the user may not do it here.
	 */
	private function stateAction(BaseModel $t_record, array $action) : ?array {
		$label = (string)($action['label'] ?? '');
		if (($action['kind'] ?? '') === 'bundle') {
			$bundle = (string)($action['bundle'] ?? '');
			$t_ui = ca_editor_uis::loadDefaultUI($t_record->tableName(), $this->request, $t_record->getTypeID());
			if (!$bundle || !$t_ui || !$t_ui->getPrimaryKey()) { return null; }
			$qr = (new Db())->query("
				SELECT s.screen_id FROM ca_editor_ui_bundle_placements p INNER JOIN ca_editor_ui_screens s ON s.screen_id = p.screen_id
				WHERE s.ui_id = ? AND p.bundle_name = ? ORDER BY s.`rank`, s.screen_id", [(int)$t_ui->getPrimaryKey(), $bundle]);
			$url = caEditorUrl($this->request, $t_record->tableName(), $t_record->getPrimaryKey());
			if (!$qr->nextRow()) { return null; }
			$screen = 'Screen'.(int)$qr->get('screen_id');
			return ['kind' => 'bundle', 'label' => $label, 'url' => preg_replace('!/Edit/!', '/Edit/'.$screen.'/', $url.'/', 1)];
		}
		if (($action['kind'] ?? '') === 'link') {
			$other = (string)($action['table'] ?? '');
			if (!preg_match('/^ca_[a-z_]+$/', $other) || !($t_other = Datamodel::getInstance($other, true)) || empty($action['relationship'])) { return null; }
			if ($this->request->user->getBundleAccessLevel($t_record->tableName(), $other) != __CA_BUNDLE_ACCESS_EDIT__) { return null; }
			$types = array_values(array_filter((array)($action['types'] ?? []), fn($code) => (bool)$t_other->getTypeIDForCode((string)$code)));
			if (is_array($action['types'] ?? null) && sizeof($action['types']) && !sizeof($types)) { return null; }		// every type was withdrawn from this installation
			$lookup = caJSONLookupServiceUrl($this->request, $other);
			if (!is_array($lookup) || empty($lookup['search'])) { return null; }
			$resolved = ['kind' => 'link', 'label' => $label, 'lookup' => $lookup['search'], 'types' => join(';', $types), 'new' => null];
			$new_type = (string)($action['new_type'] ?? '');
			if ($new_type && ($type_id = (int)$t_other->getTypeIDForCode($new_type)) && $this->request->user->canDoAction('can_create_'.$other)) {
				$resolved['new'] = caEditorUrl($this->request, $other, 0, false, ['type_id' => $type_id]);
				$resolved['new_label'] = (string)($action['new_label'] ?? '');
			}
			return $resolved;
		}
		return null;
	}
	# -------------------------------------------------------
	/**
	 * Links the record to the record picked in the panel of a state (POST: table, id, state, related_id).
	 * Table and relationship type come from the configuration of the state, never from the request.
	 */
	public function Link() {
		$this->requirePost();
		if (!($t_record = $this->record(true)) || !($machine = $this->engine->machineFor($t_record))) { throw new ApplicationException(_t('Access denied'), 403); }
		$action = $machine['states'][(string)$this->request->getParameter('state', pString)]['action'] ?? null;
		$related_id = (int)$this->request->getParameter('related_id', pInteger);
		if (!is_array($action) || (($action['kind'] ?? '') !== 'link') || !$related_id || !$this->stateAction($t_record, $action)) { $this->json(['ok' => false, 'errors' => [_t('Invalid parameters')]]); return; }
		$other = (string)$action['table'];
		$t_other = StateMachineConditions::load($other, $related_id);
		if (!$t_other || (method_exists($t_other, 'isReadable') && !$t_other->isReadable($this->request))) { throw new ApplicationException(_t('Access denied'), 403); }
		$types = array_filter((array)($action['types'] ?? []), 'strlen');
		if (sizeof($types) && !in_array((string)$t_other->getTypeCode(), array_map('strval', $types), true)) { $this->json(['ok' => false, 'errors' => [_t('Invalid parameters')]]); return; }
		if ($t_record->relationshipExists($other, $related_id, (string)$action['relationship'])) { $this->json(['ok' => false, 'errors' => [IdC::_t('This record is already linked.')]]); return; }
		$t_rel = $t_record->addRelationship($other, $related_id, (string)$action['relationship']);
		if (!$t_rel || $t_record->numErrors()) { $this->json(['ok' => false, 'errors' => $t_record->getErrors() ?: [_t('Could not create relationship')]]); return; }
		StateMachineStore::push((int)$t_record->tableNum(), (int)$t_record->getPrimaryKey());
		// shown on the page the timeline reloads: the link alone does not change the situation
		$this->notification->addNotification(IdC::_t('Linked to %1. The situation follows as soon as that record is under way.', trim((string)$t_other->getLabelForDisplay().' ('.(string)$t_other->get($other.'.idno').')')), __NOTIFICATION_TYPE_INFO__);
		$this->json(['ok' => true]);
	}
	# -------------------------------------------------------
	public function Schema() {
		$machine = $this->config->machine((string)$this->request->getParameter('machine', pString));
		if (!$machine) { $this->response->setHTTPResponseCode(404, 'Not found'); return; }
		$this->response->setContentType('image/svg+xml');
		$this->response->addContent(StateMachineDiagram::svg($this->config, $this->engine, $machine));
	}
	# -------------------------------------------------------
	public function Decide() {
		$this->requirePost();
		if (!$this->request->user->canDoAction('can_decide_state_machines') || !($t_record = $this->record(true))) { throw new ApplicationException(_t('Access denied'), 403); }
		$result = $this->engine->decide($t_record, (string)$this->request->getParameter('transition', pString), $this->request->user);
		if ($result['ok']) {
			// what follows from the decision (next automatic steps, dependent records) is left to the periodic task
			StateMachineStore::push((int)$t_record->tableNum(), (int)$t_record->getPrimaryKey());
		}
		$this->notification->addNotification($result['message'], $result['ok'] ? __NOTIFICATION_TYPE_INFO__ : __NOTIFICATION_TYPE_ERROR__);
		$this->response->setRedirect(caEditorUrl($this->request, $t_record->tableName(), $t_record->getPrimaryKey()));
	}
	# -------------------------------------------------------
	public function Index() {
		if (!$this->request->user->canDoAction('can_view_state_machines')) { throw new ApplicationException(_t('Access denied'), 403); }
		$machines = [];
		foreach($this->config->machines() as $code => $machine) {
			if (!$this->typesInUse($machine)) { continue; }	// every type of the machine was withdrawn from this installation
			$machines[$code] = [
				'machine' => $machine,
				'svg' => ($machine['kind'] === 'manual') ? '' : StateMachineDiagram::svg($this->config, $this->engine, $machine),
				'counts' => $this->counts($machine)
			];
		}
		$o_vars = new ApplicationVars();
		$state = $o_vars->getVar(stateMachinePlugin::STATE_VAR);
		$this->view->setVar('machines', $machines);
		$this->view->setVar('engine', $this->engine);
		$this->view->setVar('installed', StateMachineStore::installed());
		$this->view->setVar('queue_length', StateMachineStore::queueLength());
		$this->view->setVar('last_run', is_array($state) ? ($state['last_run'] ?? null) : null);
		$this->view->setVar('last_result', is_array($state) ? ($state['last_result'] ?? null) : null);
		$this->view->setVar('can_run', $this->request->user->canDoAction('can_run_state_machines'));
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	/** False when a machine names record types and none of them exists any more (withdrawn types are logically deleted) */
	private function typesInUse(array $machine) : bool {
		if (!sizeof($machine['types']) || !($t_instance = Datamodel::getInstance($machine['table'], true)) || !method_exists($t_instance, 'getTypeIDForCode')) { return true; }
		foreach($machine['types'] as $code) { if ((int)$t_instance->getTypeIDForCode($code) > 0) { return true; } }
		return false;
	}
	# -------------------------------------------------------
	/** Number of records at each state of a machine: state code => count */
	private function counts(array $machine) : array {
		$counts = array_fill_keys(array_keys($machine['states']), 0);
		if (!($t_instance = Datamodel::getInstance($machine['table'], true)) || !($element_id = ca_metadata_elements::getElementID($machine['status_element']))) { return $counts; }
		$pk = $t_instance->primaryKey();
		$where = ['a.table_num = ?', 'a.element_id = ?'];
		$params = [(int)$t_instance->tableNum(), (int)$element_id];
		if ($t_instance->hasField('deleted')) { $where[] = 't.deleted = 0'; }
		if (sizeof($machine['types'])) {
			$type_ids = array_values(array_filter(array_map(fn($c) => (int)$t_instance->getTypeIDForCode($c), $machine['types'])));
			if (!sizeof($type_ids)) { return $counts; }
			$where[] = 't.type_id IN (?)';
			$params[] = $type_ids;
		}
		$o_db = new Db();
		$qr = $o_db->query("
			SELECT li.idno, count(DISTINCT a.row_id) c
			FROM ca_attributes a
			INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
			INNER JOIN ca_list_items li ON li.item_id = v.item_id
			INNER JOIN {$machine['table']} t ON t.{$pk} = a.row_id
			WHERE ".join(' AND ', $where)."
			GROUP BY li.idno
		", $params);
		while($qr->nextRow()) {
			if (isset($counts[$qr->get('idno')])) { $counts[$qr->get('idno')] = (int)$qr->get('c'); }
		}
		return $counts;
	}
	# -------------------------------------------------------
	private function administer(callable $action) : void {
		if (!$this->request->user->canDoAction('can_run_state_machines')) { throw new ApplicationException(_t('Access denied'), 403); }
		try {
			$this->notification->addNotification($action(), __NOTIFICATION_TYPE_INFO__);
		} catch (Throwable $e) {
			$this->notification->addNotification($e->getMessage(), __NOTIFICATION_TYPE_ERROR__);
		}
		$this->response->setRedirect(caNavUrl($this->request, 'stateMachine', 'Machine', 'Index'));
	}
	# -------------------------------------------------------
	/** Left column of the processes screen: where the records of each process stand, and how statuses move */
	public function Info($pa_parameters) {
		if (!$this->request->user->canDoAction('can_view_state_machines')) { return ''; }
		$machines = [];
		foreach($this->config->machines() as $code => $machine) {
			if (!$this->typesInUse($machine)) { continue; }
			$machines[$code] = ['machine' => $machine, 'counts' => $this->counts($machine)];
		}
		$o_vars = new ApplicationVars();
		$state = $o_vars->getVar(stateMachinePlugin::STATE_VAR);
		$this->view->setVar('machines', $machines);
		$this->view->setVar('engine', $this->engine);
		$this->view->setVar('queue_length', StateMachineStore::queueLength());
		$this->view->setVar('last_run', is_array($state) ? ($state['last_run'] ?? null) : null);
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
	public function Run() {
		$this->requirePost();
		$this->administer(function() {
			$result = stateMachinePlugin::runOnce($this->config);
			return IdC::_t('%1 queued record(s) handled, %2 changed; %3 record(s) gone over again, %4 changed', $result['queue']['processed'], $result['queue']['changed'], $result['sweep']['processed'], $result['sweep']['changed']);
		});
	}
	# -------------------------------------------------------
	public function Redraw() {
		$this->requirePost();
		$this->administer(function() {
			foreach($this->config->machines() as $machine) { if (!$this->typesInUse($machine) || ($machine['kind'] === 'manual')) { continue; } StateMachineDiagram::svg($this->config, $this->engine, $machine, true); }
			return IdC::_t('The diagrams were drawn again');
		});
	}
	# -------------------------------------------------------
	public function Install() {
		$this->requirePost();
		$this->administer(function() {
			return StateMachineStore::install() ? IdC::_t('The tables of the plugin are in place') : IdC::_t('The tables could not be created');
		});
	}
	# -------------------------------------------------------
}
