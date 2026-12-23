<?php
/**
 * Index (GET)   the record types of the establishment: offered or withdrawn, with or without movements
 * Save (POST)   records the choices
 */
class SetupController extends ActionController {
	# -------------------------------------------------------
	// State-changing actions: POST with the session security token only (idc_hosting CA-19)
	const POST_ONLY_ACTIONS = ['Save'];
	protected $settings;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/profileSetup';
		$this->settings = profileSetupPlugin::settings($plugin_path);
		if (!$this->settings['enabled'] || !$this->settings['setup_open']) { throw new ApplicationException(_t('profileSetup is not open'), 404); }
		if (!$this->request->isLoggedIn() || ((int)$this->request->getUserID() !== $this->settings['setup_user_id'])) { throw new ApplicationException(_t('Access denied'), 403); }
		profileSetupPlugin::loadTranslations($plugin_path);
	}
	# -------------------------------------------------------
	public function Index() {
		$o_db = new Db();
		$off = profileSetupPlugin::noMovements();
		$tables = [];
		foreach($this->settings['tables'] as $table) {
			if (!($t_instance = Datamodel::getInstance($table, true)) || !sizeof($types = profileSetupPlugin::types($table))) { continue; }
			$counts = [];
			$qr = $o_db->query("SELECT type_id, COUNT(*) AS n FROM $table ".($t_instance->hasField('deleted') ? 'WHERE deleted = 0' : '')." GROUP BY type_id");
			while($qr->nextRow()) { $counts[(int)$qr->get('type_id')] = (int)$qr->get('n'); }
			$ids = array_flip(array_column($types, 'item_id'));
			foreach($types as $code => $type) {
				$depth = 0;
				for($parent = $type['parent_id']; isset($ids[$parent]) && ($depth < 6); $depth++) {
					$parent = (int)(array_values(array_filter($types, fn($t) => $t['item_id'] === $parent))[0]['parent_id'] ?? 0);
				}
				$types[$code]['depth'] = $depth;
				$types[$code]['count'] = $counts[$type['item_id']] ?? 0;
				$types[$code]['movements'] = empty($off[$table][$code]);
			}
			$tables[$table] = ['label' => (string)$t_instance->getProperty('NAME_PLURAL'), 'types' => $types, 'has_movements' => ($table !== 'ca_movements') && (bool)$t_instance->getRelationshipTableName('ca_movements')];
		}
		$this->view->setVar('tables', $tables);
		$this->render('setup_html.php');
	}
	# -------------------------------------------------------
	public function Save() {
		$offered = $this->request->getParameter('offered', pArray) ?: [];
		$movements = $this->request->getParameter('movements', pArray) ?: [];
		$o_db = new Db();
		$off = []; $changed = 0;
		foreach($this->settings['tables'] as $table) {
			$t_instance = Datamodel::getInstance($table, true);
			foreach(profileSetupPlugin::types($table) as $code => $type) {
				$wanted = !empty($offered[$table][$code]);
				if ($wanted !== $type['enabled']) {
					// is_enabled is the native way to take a value out of a list without deleting it
					$o_db->query("UPDATE ca_list_items SET is_enabled = ? WHERE item_id = ?", [$wanted ? 1 : 0, $type['item_id']]);
					$changed++;
				}
				if ($t_instance && ($table !== 'ca_movements') && $t_instance->getRelationshipTableName('ca_movements') && empty($movements[$table][$code])) { $off[$table][$code] = 1; }
			}
		}
		$o_vars = new ApplicationVars();
		$o_vars->setVar(profileSetupPlugin::MOVEMENTS_VAR, $off);
		$o_vars->save();
		if ($changed) { CompositeCache::flush(); }
		$this->notification->addNotification(IdC::_t('Setup saved: %1 type(s) changed.', $changed), __NOTIFICATION_TYPE_INFO__);
		$this->response->setRedirect(caNavUrl($this->request, 'profileSetup', 'Setup', 'Index'));
	}
	# -------------------------------------------------------
}
