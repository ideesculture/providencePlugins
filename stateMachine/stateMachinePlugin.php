<?php
/**
 * stateMachine: the status of records moves forward and back by itself, from rules declared in one
 * configuration file per machine, and these rules are shown to the user: a timeline above the editing
 * form and the complete diagram of the process, both drawn from the same file the engine reads.
 *
 * Saving a record computes nothing: the record is queued. The queue is worked through right after the
 * page of the save has been sent to the browser, and by the periodic task of CollectiveAccess, which
 * is also what makes the statuses that depend on dates move. No type, list or element is written in the code.
 */
require_once(__DIR__.'/lib/StateMachineConfig.php');
require_once(__DIR__.'/lib/StateMachineStore.php');
require_once(__DIR__.'/lib/StateMachineConditions.php');
require_once(__DIR__.'/lib/StateMachineHistoryResolver.php');
require_once(__DIR__.'/lib/StateMachineEngine.php');
require_once(__DIR__.'/lib/StateMachineDiagram.php');

class stateMachinePlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	/** @var StateMachineConfig */
	private $opo_config;
	/** @var string */
	private $ops_plugin_path;
	/** @var array|null tables of the machines and of what they watch, as keys */
	private $opa_tables = null;
	/** Application variable holding where the periodic sweep stopped and when the task last ran */
	const STATE_VAR = 'stateMachine_state';
	/** @var bool the queue is already set to be worked through at the end of this request */
	private static $s_after_response = false;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Moves the status of records forward by itself from declared rules, and shows the process as a timeline and a diagram.');
		parent::__construct();
		$this->opo_config = StateMachineConfig::instance($ps_plugin_path);
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('stateMachine')) { IdC::registerFile('stateMachine', $plugin_path.'/conf/stateMachine_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return [
			'description' => $this->getDescription(),
			'errors' => [],
			'warnings' => [],
			'available' => $this->opo_config->enabled()
		];
	}
	# -------------------------------------------------------
	private function concerns(string $table) : bool {
		if (is_null($this->opa_tables)) { $this->opa_tables = array_flip($this->opo_config->concernedTables()); }
		return isset($this->opa_tables[$table]);
	}
	# -------------------------------------------------------
	/**
	 * Flags a record that was just written. Nothing is computed here: one row goes in the queue.
	 * A relationship is queued as such when one of its ends is concerned; both ends are flagged later.
	 */
	private function flag($instance) : void {
		if (!$this->opo_config->enabled() || StateMachineEngine::isWriting() || !($instance instanceof BaseModel)) { return; }
		if (!($id = (int)$instance->getPrimaryKey())) { return; }
		if ($instance instanceof BaseRelationshipModel) {
			if (!$this->concerns((string)$instance->getLeftTableName()) && !$this->concerns((string)$instance->getRightTableName())) { return; }
		} elseif (!$this->concerns($instance->tableName())) {
			return;
		}
		StateMachineStore::push((int)$instance->tableNum(), $id);
		$this->afterResponse();
	}
	# -------------------------------------------------------
	public function hookSaveItem(array $pa_params = []) {
		$this->flag($pa_params['instance'] ?? null);
		return $pa_params;
	}
	# -------------------------------------------------------
	public function hookInsertItem(array $pa_params = []) {
		$this->flag($pa_params['instance'] ?? null);
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Fired by every update of a record, whatever its source: batch editor, importer, API, other plugins */
	public function hookAfterBundleUpdate(array $pa_params = []) {
		$this->flag($pa_params['instance'] ?? null);
		return $pa_params;
	}
	# -------------------------------------------------------
	public function hookDeleteItem(array $pa_params = []) {
		$this->flag($pa_params['instance'] ?? null);
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Fired before the relationship is created: both records are flagged */
	public function hookAddRelationship(array $pa_params = []) {
		if (!$this->opo_config->enabled() || StateMachineEngine::isWriting()) { return $pa_params; }
		$this->flag($pa_params['instance'] ?? null);
		$related = $pa_params['related_table'] ?? null;
		$related_table = is_numeric($related) ? Datamodel::getTableName((int)$related) : (string)$related;
		if ($related_table && $this->concerns($related_table) && ($related_id = (int)($pa_params['rel_id'] ?? 0)) && ($t_related = Datamodel::getInstance($related_table, true))) {
			StateMachineStore::push((int)$t_related->tableNum(), $related_id);
			$this->afterResponse();
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	/**
	 * Works through the queue once the response of this request has been sent: the user who saved sees
	 * the new status within seconds, without waiting for the periodic task. Web requests only; the
	 * number of records handled here is capped (queue_after_save), the periodic task takes the rest.
	 */
	private function afterResponse() : void {
		if (self::$s_after_response || (PHP_SAPI === 'cli')) { return; }
		if (($limit = (int)$this->opo_config->get('queue_after_save')) <= 0) { return; }
		self::$s_after_response = true;
		$config = $this->opo_config;
		register_shutdown_function(static function() use ($config, $limit) {
			try {
				if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
				ignore_user_abort(true);
				$o_engine = new StateMachineEngine($config);
				$o_engine->runQueue($limit, 0);
			} catch (Throwable $e) {
				caLogEvent('ERR', 'stateMachine: '.$e->getMessage(), 'stateMachinePlugin::afterResponse');
			}
		});
	}
	# -------------------------------------------------------
	/** Works through the queue, then goes over a slice of every machine again */
	public function hookPeriodicTask(&$pa_params) {
		if (!$this->opo_config->enabled()) { return true; }
		try {
			self::runOnce($this->opo_config);
		} catch (Throwable $e) {
			caLogEvent('ERR', 'stateMachine: '.$e->getMessage(), 'stateMachinePlugin::hookPeriodicTask');
		}
		return true;
	}
	# -------------------------------------------------------
	/**
	 * One run of the task: also what the "run now" button of the Processes screen does.
	 *
	 * @return array ['queue' => ['processed', 'changed'], 'sweep' => ['processed', 'changed']]
	 */
	public static function runOnce(StateMachineConfig $config) : array {
		if (!StateMachineStore::installed()) { StateMachineStore::install(); }
		$o_vars = new ApplicationVars();
		$state = $o_vars->getVar(self::STATE_VAR);
		if (!is_array($state)) { $state = []; }
		$cursors = is_array($state['cursors'] ?? null) ? $state['cursors'] : [];

		$o_engine = new StateMachineEngine($config);
		$limit = max(1, (int)$config->get('queue_per_run'));
		$result = ['queue' => $o_engine->runQueue($limit)];
		$result['sweep'] = $o_engine->sweep((int)$config->get('sweep_per_run'), $cursors);
		// what the sweep changed queued other records: handle them in the same run
		$after = $o_engine->runQueue($limit);
		$result['queue']['processed'] += $after['processed'];
		$result['queue']['changed'] += $after['changed'];

		$o_vars->setVar(self::STATE_VAR, ['cursors' => $cursors, 'last_run' => time(), 'last_result' => $result]);
		$o_vars->save();
		return $result;
	}
	# -------------------------------------------------------
	/**
	 * The timeline. Nothing visible is written in the inspector: only a script, which reserves the room
	 * of the timeline above the editing form, then fetches the position of the record and draws it.
	 */
	public function hookAppendToEditorInspector(array $pa_params = []) {
		if (!$this->opo_config->enabled()) { return $pa_params; }
		$t_item = $pa_params['t_item'] ?? null;
		$o_request = $this->getRequest();
		if (!$t_item || !$t_item->getPrimaryKey() || !$o_request || !$o_request->isLoggedIn()) { return $pa_params; }
		$o_engine = new StateMachineEngine($this->opo_config);
		if (!$o_engine->machineFor($t_item)) { return $pa_params; }

		$settings = [
			'position' => caNavUrl($o_request, 'stateMachine', 'Machine', 'Position', ['table' => $t_item->tableName(), 'id' => (int)$t_item->getPrimaryKey()]),
			'schema' => caNavUrl($o_request, 'stateMachine', 'Machine', 'Schema'),
			'decide' => caNavUrl($o_request, 'stateMachine', 'Machine', 'Decide'),
			'link' => caNavUrl($o_request, 'stateMachine', 'Machine', 'Link'),
			'history_element' => (string)$this->opo_config->get('history_element'),
			'texts' => [
				'h_date' => IdC::_t('Date'), 'h_from' => IdC::_t('From'), 'h_to' => IdC::_t('To'), 'h_reason' => IdC::_t('Reason'), 'h_origin' => IdC::_t('Origin'),
				'h_empty' => IdC::_t('No status change yet.'),
				'schema' => IdC::_t('See the whole process'),
				'waiting' => IdC::_t('Waiting for: %1'),
				'where' => IdC::_t('(to fill in: %1)'),
				'pending' => IdC::_t('Recalculation in progress'),
				'confirm' => IdC::_t('Apply this decision: %1?'),
				'missing' => IdC::_t('Missing: %1'),
				'here' => IdC::_t('You are here'),
				'locked' => IdC::_t('This record is closed in its current status: use the button above to reopen it before changing it.'),
				'which' => IdC::_t('which ones?'), 'more' => IdC::_t('and %1 more'), 'advisory' => IdC::_t('Expected, but does not hold the record back'),
				'close' => IdC::_t('Close'),
				'search' => IdC::_t('Type a name or a number'), 'or' => IdC::_t('or'), 'linking' => IdC::_t('Linking...'), 'failed' => IdC::_t('The record could not be linked.'),
				'how_title' => IdC::_t('How does a record get here?'),
				'legend' => IdC::_t('Coloured: steps this record went through. Outlined: where it stands.')
			]
		];
		$script = "<script type='text/javascript'>(function(){ var settings = ".json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP).";\n"
			."var css = ".json_encode((string)@file_get_contents($this->ops_plugin_path.'/assets/stateMachine.css'), JSON_HEX_TAG | JSON_HEX_AMP).";\n"
			.(string)@file_get_contents($this->ops_plugin_path.'/assets/stateMachine.js')
			."\n})();</script>";
		$pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '').$script;
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Entry of the menu leading to the Processes screen */
	/** Left column of the screens of the plugin (action Info of its controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		if (!($this->opo_config->enabled())) { return $pa_widgets_config; }
		$pa_widgets_config['stateMachineInfo'] = [
			'domain' => ['module' => 'stateMachine', 'controller' => 'Machine'],
			'handler' => ['module' => 'stateMachine', 'controller' => 'Machine', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!$this->opo_config->enabled() || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_view_state_machines')) { return $pa_menu_bar; }
		$menu = (string)($this->opo_config->get('menu') ?: 'idc_tools');
		// The menu shared by the plugins is created by the first one that needs it
		if (!isset($pa_menu_bar[$menu])) { $pa_menu_bar[$menu] = ['displayName' => (string)($this->opo_config->get('menu_label') ?: IdC::_t('Tools')), 'navigation' => []]; }
		if (!is_array($pa_menu_bar[$menu]['navigation'] ?? null)) { $pa_menu_bar[$menu]['navigation'] = []; }
		if (true) {
			$pa_menu_bar[$menu]['navigation']['stateMachine'] = [
				'displayName' => IdC::_t('Processes and statuses'),
				'default' => ['module' => 'stateMachine', 'controller' => 'Machine', 'action' => 'Index']
			];
		}
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_view_state_machines' => [
				'label' => IdC::_t('Can see the processes'),
				'description' => IdC::_t('User can open the screen showing the diagram of every process and the number of records at each step.')
			],
			'can_decide_state_machines' => [
				'label' => IdC::_t('Can take the decisions of a process'),
				'description' => IdC::_t('User can use the decision buttons of the timeline (grant or refuse a loan, accept a quote...), on the records they may edit.')
			],
			'can_run_state_machines' => [
				'label' => IdC::_t('Can run the recalculation of statuses'),
				'description' => IdC::_t('User can run the recalculation of statuses at once, redraw the diagrams and install the tables of the plugin.')
			]
		];
	}
	# -------------------------------------------------------
}
