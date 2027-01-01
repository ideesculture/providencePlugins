<?php
require_once(__CA_APP_DIR__.'/plugins/profileSetup/lib/ProfileSetupRelationFields.php');
require_once(__CA_APP_DIR__.'/plugins/profileSetup/lib/ProfileSetupModules.php');
/**
 * Index (GET)   the record types of the establishment: offered or withdrawn, with or without movements,
 *               and the fields shown on relationships
 * Save (POST)   records the choices
 * RemoveModule (POST)  deletes the fields, lists, types and editors of an optional module nothing uses
 */
class SetupController extends ActionController {
	# -------------------------------------------------------
	// State-changing actions: POST with the session security token only (idc_hosting CA-19)
	const POST_ONLY_ACTIONS = ['Save', 'RemoveModule'];
	protected $settings;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/profileSetup';
		$this->settings = profileSetupPlugin::settings($plugin_path);
		if (!$this->settings['enabled'] || !$this->settings['setup_open']) { throw new ApplicationException(_t('profileSetup is not open'), 404); }
		if (!$this->request->isLoggedIn() || !in_array((int)$this->request->getUserID(), $this->settings['setup_user_ids'], true)) { throw new ApplicationException(_t('Access denied'), 403); }
		profileSetupPlugin::loadTranslations($plugin_path);
	}
	# -------------------------------------------------------
	/** Records that are not in the bin, per type id */
	private function counts(string $table, BaseModel $t_instance) : array {
		$o_db = new Db();
		$counts = [];
		$qr = $o_db->query("SELECT type_id, COUNT(*) AS n FROM $table ".($t_instance->hasField('deleted') ? 'WHERE deleted = 0' : '')." GROUP BY type_id");
		while($qr->nextRow()) { $counts[(int)$qr->get('type_id')] = (int)$qr->get('n'); }
		return $counts;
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
	public function Index() {
		$off = profileSetupPlugin::noMovements();
		$withdrawn = profileSetupPlugin::withdrawnTypes();
		$tables = [];
		foreach($this->settings['tables'] as $table) {
			if (!($t_instance = Datamodel::getInstance($table, true))) { continue; }
			$types = profileSetupPlugin::types($table);
			if (!sizeof($types) && empty($withdrawn[$table])) { continue; }
			$counts = $this->counts($table, $t_instance);
			$locked = array_map('strval', (array)($this->settings['locked_types'][$table] ?? []));
			$by_id = array_column($types, null, 'item_id');
			foreach($types as $code => $type) {
				$depth = 0;
				for($parent = $type['parent_id']; isset($by_id[$parent]) && ($depth < 6); $depth++) { $parent = (int)$by_id[$parent]['parent_id']; }
				$types[$code] += ['depth' => $depth, 'count' => $counts[$type['item_id']] ?? 0, 'movements' => empty($off[$table][$code]), 'locked' => in_array((string)$code, $locked, true),
					'children' => sizeof(array_filter($types, fn($t) => $t['parent_id'] === $type['item_id']))];
			}
			$tables[$table] = [
				'label' => (string)$t_instance->getProperty('NAME_PLURAL'), 'types' => $types, 'withdrawn' => $withdrawn[$table] ?? [],
				'has_movements' => ($table !== 'ca_movements') && (bool)$t_instance->getRelationshipTableName('ca_movements')
			];
		}
		$o_vars = new ApplicationVars();
		$log = $o_vars->getVar(profileSetupPlugin::LOG_VAR);
		$this->view->setVar('tables', $tables);
		$this->view->setVar('relations', ProfileSetupRelationFields::describe());
		$this->view->setVar('reltypes', ProfileSetupRelationFields::describeTypes($this->settings['related_type_tables']));
		$modules = ProfileSetupModules::modules($this->settings);
		foreach($modules as $code => $module) { $modules[$code]['state'] = ProfileSetupModules::state($module); }
		$this->view->setVar('modules', $modules);
		$this->view->setVar('log', is_array($log) ? array_reverse(array_slice($log, -20)) : []);
		$this->render('setup_html.php');
	}
	# -------------------------------------------------------
	/**
	 * A type is withdrawn by logical deletion (deleted = 1), the one filter everything in the application
	 * applies: no list, search, menu or plugin shows it afterwards. It is refused while records of the type
	 * exist, and undone by restoring the list item.
	 */
	/** Left column: what withdrawing a type does */
	public function Info($pa_parameters) {
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
	public function Save() {
		$this->requirePost();
		$offered = $this->request->getParameter('offered', pArray) ?: [];
		$restore = $this->request->getParameter('restore', pArray) ?: [];
		$movements = $this->request->getParameter('movements', pArray) ?: [];
		$o_db = new Db();
		$o_vars = new ApplicationVars();
		$user = trim((string)$this->request->user->get('fname').' '.(string)$this->request->user->get('lname'));
		$withdrawn = profileSetupPlugin::withdrawnTypes($o_vars);
		$off = []; $changed = 0; $refused = [];

		foreach($this->settings['tables'] as $table) {
			if (!($t_instance = Datamodel::getInstance($table, true))) { continue; }
			// restorations first: a restored parent lets its children be restored in the same pass
			foreach(($withdrawn[$table] ?? []) as $code => $entry) {
				if (empty($restore[$table][$code])) { continue; }
				$qr = $o_db->query("SELECT COUNT(*) AS n FROM ca_list_items WHERE item_id = ? AND deleted = 0", [(int)$entry['parent_id']]);
				$qr->nextRow();
				if (!(int)$qr->get('n')) { $refused[] = IdC::_t('%1: restore the type it belongs to first.', $entry['label']); continue; }
				$o_db->query("UPDATE ca_list_items SET deleted = 0 WHERE item_id = ?", [(int)$entry['item_id']]);
				unset($withdrawn[$table][$code]);
				profileSetupPlugin::log($o_vars, 'restored', $table, (string)$code, (string)$entry['label'], $user);
				$changed++;
			}
			$types = profileSetupPlugin::types($table);
			$counts = $this->counts($table, $t_instance);
			$locked = array_map('strval', (array)($this->settings['locked_types'][$table] ?? []));
			$has_movements = ($table !== 'ca_movements') && $t_instance->getRelationshipTableName('ca_movements');
			foreach($types as $code => $type) {
				if ($has_movements && empty($movements[$table][$code])) { $off[$table][$code] = 1; }
				if ($type['group'] || !empty($offered[$table][$code]) || !isset($offered[$table]['__shown'][$code])) { continue; }		// kept, or not on the form
				if (in_array((string)$code, $locked, true)) { $refused[] = IdC::_t('%1: this type is part of the base profile and cannot be withdrawn.', $type['label']); continue; }
				if ($n = (int)($counts[$type['item_id']] ?? 0)) { $refused[] = IdC::_t('%1: %2 record(s) of this type exist. Delete or retype them first.', $type['label'], $n); continue; }
				if (sizeof(array_filter($types, fn($t) => $t['parent_id'] === $type['item_id']))) { $refused[] = IdC::_t('%1: withdraw the types it contains first.', $type['label']); continue; }
				$t_item = new ca_list_items((int)$type['item_id']);
				if (!$t_item->getPrimaryKey()) { continue; }
				$t_item->delete(false);		// logical deletion: the item keeps its settings and comes back whole if restored
				if ($t_item->numErrors()) { $refused[] = $type['label'].' : '.join('; ', $t_item->getErrors()); continue; }
				$withdrawn[$table][$code] = ['item_id' => (int)$type['item_id'], 'label' => (string)$type['label'], 'parent_id' => (int)$type['parent_id'], 'user' => $user, 'date' => time()];
				unset($types[$code]);
				profileSetupPlugin::log($o_vars, 'withdrawn', $table, (string)$code, (string)$type['label'], $user);
				$changed++;
			}
		}
		// fields shown on relationships: only the tables the form showed are touched
		$relfields = $this->request->getParameter('relfields', pArray) ?: [];
		$fields_changed = 0;
		if (sizeof($relfields)) {
			$fields = ProfileSetupRelationFields::save($relfields);
			$fields_changed = (int)$fields['changed'];
			foreach($fields['journal'] as $line) { profileSetupPlugin::log($o_vars, $line['action'], $line['table'], $line['code'], $line['label'], $user); }
			foreach($fields['errors'] as $error) { $refused[] = $error; }
			// the application variables were rewritten by save(): read them again before writing ours
			$log = $o_vars->getVar(profileSetupPlugin::LOG_VAR);
			$o_vars = new ApplicationVars();
			$o_vars->setVar(profileSetupPlugin::LOG_VAR, $log);
		}
		// record type shown beside a linked record: only when the form showed that part
		$reltypes = $this->request->getParameter('reltypes', pArray) ?: [];
		if (!empty($reltypes['__shown'])) {
			if ($n = ProfileSetupRelationFields::saveTypes($this->settings['related_type_tables'], $reltypes)) {
				$fields_changed += $n;
				$log = $o_vars->getVar(profileSetupPlugin::LOG_VAR);
				$o_vars = new ApplicationVars();
				$o_vars->setVar(profileSetupPlugin::LOG_VAR, $log);
			}
		}
		$o_vars->setVar(profileSetupPlugin::WITHDRAWN_VAR, $withdrawn);
		$o_vars->setVar(profileSetupPlugin::MOVEMENTS_VAR, $off);
		$o_vars->save();
		if ($changed || $fields_changed) { CompositeCache::flush(); }
		// the menus of this session are rebuilt at once; other sessions get them when they next log in or save their preferences
		AppNavigation::clearMenuBarCache($this->request);
		$this->notification->addNotification(IdC::_t('Setup saved: %1 type(s) changed.', $changed).($fields_changed ? ' '.IdC::_t('Relationship fields updated.') : ''), __NOTIFICATION_TYPE_INFO__);
		if (sizeof($refused)) { $this->notification->addNotification(join(' ', $refused), __NOTIFICATION_TYPE_ERROR__); }
		$this->response->setRedirect(caNavUrl($this->request, 'profileSetup', 'Setup', 'Index'));
	}
	# -------------------------------------------------------
	public function RemoveModule() {
		$this->requirePost();
		$modules = ProfileSetupModules::modules($this->settings);
		$code = (string)$this->request->getParameter('module', pString);
		if (!isset($modules[$code])) { throw new ApplicationException(_t('Access denied'), 403); }
		$result = ProfileSetupModules::remove($modules[$code]);
		$label = IdC::_t($modules[$code]['label']);
		if (in_array('in_use', $result['errors'], true)) {
			$this->notification->addNotification(IdC::_t('%1 is in use and was not removed: %2 value(s), %3 record(s), %4 relationship(s).', $label, (int)$result['state']['values'], (int)$result['state']['records'], (int)$result['state']['relations']), __NOTIFICATION_TYPE_ERROR__);
		} else {
			$o_vars = new ApplicationVars();
			profileSetupPlugin::log($o_vars, 'module_removed', '', $code, $label, trim((string)$this->request->user->get('fname').' '.(string)$this->request->user->get('lname')));
			$o_vars->save();
			AppNavigation::clearMenuBarCache($this->request);
			$this->notification->addNotification(IdC::_t('%1 removed: %2 part(s) of the data model deleted.', $label, sizeof($result['removed'])), __NOTIFICATION_TYPE_INFO__);
			if (sizeof($result['errors'])) { $this->notification->addNotification(join(' ; ', $result['errors']), __NOTIFICATION_TYPE_ERROR__); }
		}
		$this->response->setRedirect(caNavUrl($this->request, 'profileSetup', 'Setup', 'Index'));
	}
	# -------------------------------------------------------
}
