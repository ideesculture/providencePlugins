<?php
/**
 * profileSetup: fits a shared profile to one establishment (record types withdrawn, movements offered
 * or not for each type), from a screen reserved to the first administrator.
 */
class profileSetupPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	/** Application variable holding, per table, the type codes movements are not offered for */
	const MOVEMENTS_VAR = 'profileSetup_no_movements';
	/** Application variable holding the types withdrawn from this screen: [table][code] => ['item_id', 'label', 'parent_id', 'user', 'date'] */
	const WITHDRAWN_VAR = 'profileSetup_withdrawn';
	/** Application variable holding the journal of withdrawals and restorations (latest last) */
	const LOG_VAR = 'profileSetup_log';
	/** Words that tell, in a menu entry, which table it is about (most specific first) */
	const TABLE_WORDS = ['ca_object_lots' => 'lot', 'ca_occurrences' => 'occurrence', 'ca_loans' => 'loan', 'ca_movements' => 'movement', 'ca_objects' => 'object', 'ca_entities' => 'entit', 'ca_collections' => 'collection'];
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Fits a shared profile to one establishment: record types withdrawn, movements offered or not for each type.');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('profileSetup')) { IdC::registerFile('profileSetup', $plugin_path.'/conf/profileSetup_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/profileSetup.conf overrides conf/profileSetup.conf key by key */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/profileSetup.conf');
		$local = file_exists($path.'/conf/local/profileSetup.conf') ? Configuration::load($path.'/conf/local/profileSetup.conf') : null;
		$scalar = fn($key) => ($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key);
		$list = fn($key) => array_values(array_filter(($local && is_array($v = $local->getList($key)) && sizeof($v)) ? $v : ($base->getList($key) ?: []), 'strlen'));
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'), 'setup_open' => (bool)$scalar('setup_open'), 'setup_user_id' => (int)($scalar('setup_user_id') ?: 1), 'setup_user_ids' => array_values(array_unique(array_filter(array_map('intval', array_merge([(int)($scalar('setup_user_id') ?: 1)], $list('setup_user_ids')))))),
			'modules' => array_filter(($local && is_array($v = $local->getAssoc('modules')) && sizeof($v)) ? $v : ($base->getAssoc('modules') ?: []), 'is_array'),
			'tables' => $list('tables'), 'related_type_tables' => $list('related_type_tables'), 'menus' => $list('menus'),
			'locked_types' => array_filter(($local && is_array($v = $local->getAssoc('locked_types')) && sizeof($v)) ? $v : ($base->getAssoc('locked_types') ?: []), 'is_array'), 'menu' => (string)($scalar('menu') ?: 'idc_tools'), 'menu_label' => (string)$scalar('menu_label')
		];
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	/**
	 * Types of a table that exist: [code => ['item_id', 'label', 'parent_id', 'group']]. A group is a type
	 * that cannot be chosen (is_enabled = 0, the native way to make a heading of a list value).
	 */
	public static function types(string $table) : array {
		$t_instance = Datamodel::getInstance($table, true);
		if (!$t_instance || !method_exists($t_instance, 'getTypeListCode') || !($list_code = $t_instance->getTypeListCode())) { return []; }
		$o_db = new Db();
		$qr = $o_db->query("
			SELECT i.item_id, i.idno, i.parent_id, i.is_enabled, i.rank,
				(SELECT l.name_singular FROM ca_list_item_labels l WHERE l.item_id = i.item_id AND l.is_preferred = 1 ORDER BY (l.locale_id = ?) DESC LIMIT 1) AS label
			FROM ca_list_items i INNER JOIN ca_lists ls ON ls.list_id = i.list_id
			WHERE ls.list_code = ? AND i.deleted = 0 AND i.parent_id IS NOT NULL
			ORDER BY i.rank, i.item_id", [(int)($GLOBALS['g_ui_locale_id'] ?? 0) ?: (int)ca_locales::getDefaultCataloguingLocaleID(), $list_code]);
		$types = [];
		while($qr->nextRow()) {
			$types[(string)$qr->get('idno')] = ['item_id' => (int)$qr->get('item_id'), 'label' => (string)($qr->get('label') ?: $qr->get('idno')), 'parent_id' => (int)$qr->get('parent_id'), 'group' => !(bool)$qr->get('is_enabled')];
		}
		return $types;
	}
	# -------------------------------------------------------
	/**
	 * Types withdrawn from the setup screen, still restorable: [table => [code => entry]].
	 * A withdrawn type is logically deleted (deleted = 1): nothing in the application lists it any more.
	 * Entries whose list item was purged or restored by other means are left out.
	 */
	public static function withdrawnTypes(?ApplicationVars $o_vars=null) : array {
		$o_vars = $o_vars ?: new ApplicationVars();
		$stored = $o_vars->getVar(self::WITHDRAWN_VAR);
		if (!is_array($stored) || !sizeof($stored)) { return []; }
		$ids = [];
		foreach($stored as $entries) { foreach((array)$entries as $entry) { if (!empty($entry['item_id'])) { $ids[] = (int)$entry['item_id']; } } }
		if (!sizeof($ids)) { return []; }
		$o_db = new Db();
		$qr = $o_db->query("SELECT item_id FROM ca_list_items WHERE item_id IN (?) AND deleted = 1", [$ids]);
		$still = [];
		while($qr->nextRow()) { $still[(int)$qr->get('item_id')] = true; }
		$withdrawn = [];
		foreach($stored as $table => $entries) {
			foreach((array)$entries as $code => $entry) { if (isset($still[(int)($entry['item_id'] ?? 0)])) { $withdrawn[(string)$table][(string)$code] = $entry; } }
		}
		return $withdrawn;
	}
	# -------------------------------------------------------
	/** Adds a line to the journal held by an ApplicationVars the caller saves (one instance only: two would overwrite each other) */
	public static function log(ApplicationVars $o_vars, string $action, string $table, string $code, string $label, string $user) : void {
		$log = $o_vars->getVar(self::LOG_VAR);
		$log = is_array($log) ? array_slice($log, -199) : [];
		$log[] = ['date' => time(), 'user' => $user, 'action' => $action, 'table' => $table, 'code' => $code, 'label' => $label];
		$o_vars->setVar(self::LOG_VAR, $log);
	}
	# -------------------------------------------------------
	/** Withdrawn type codes per table, for the tables of the configuration */
	private function withdrawn() : array {
		static $withdrawn = null;
		if (is_array($withdrawn)) { return $withdrawn; }
		$withdrawn = [];
		$tables = self::settings($this->ops_plugin_path)['tables'];
		foreach(self::withdrawnTypes() as $table => $entries) {
			if (!in_array($table, $tables, true)) { continue; }
			foreach(array_keys($entries) as $code) { $withdrawn[$table][$code] = true; }
		}
		return $withdrawn;
	}
	# -------------------------------------------------------
	public static function noMovements() : array {
		$o_vars = new ApplicationVars();
		$value = $o_vars->getVar(self::MOVEMENTS_VAR);
		return is_array($value) ? $value : [];
	}
	# -------------------------------------------------------
	/** Takes the entries of withdrawn types out of a menu, and the groups left empty */
	private function prune(array $navigation, array $withdrawn) : array {
		foreach($navigation as $key => $entry) {
			if (!is_array($entry)) { continue; }
			// children first: a group whose own type cannot be entered is kept as long as it holds something
			$has_children = false; $kept_children = 0;
			foreach([['navigation'], ['submenu', 'navigation']] as $path) {
				$children = (sizeof($path) === 1) ? ($entry['navigation'] ?? null) : ($entry['submenu']['navigation'] ?? null);
				if (!is_array($children) || !sizeof($children)) { continue; }
				$has_children = true;
				$kept = $this->prune($children, $withdrawn);
				$kept_children += sizeof($kept);
				if (sizeof($path) === 1) { $navigation[$key]['navigation'] = $kept; } else { $navigation[$key]['submenu']['navigation'] = $kept; }
			}
			if ($has_children) {
				// a group that only held withdrawn types goes with them
				if (!$kept_children) { unset($navigation[$key]); }
				continue;
			}
			$type = (string)($entry['parameters']['type_id'] ?? '');
			if ($type === '') { continue; }
			$where = strtolower((string)($entry['default']['module'] ?? '').' '.(string)($entry['default']['controller'] ?? ''));
			foreach(self::TABLE_WORDS as $table => $word) {
				if (strpos($where, $word) === false) { continue; }
				if (isset($withdrawn[$table][$type])) { unset($navigation[$key]); }
				break;
			}
		}
		return $navigation;
	}
	# -------------------------------------------------------
	/** Left column of the screens of the plugin (action Info of its controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		if (!(self::settings($this->ops_plugin_path)['enabled'])) { return $pa_widgets_config; }
		$pa_widgets_config['profileSetupInfo'] = [
			'domain' => ['module' => 'profileSetup', 'controller' => 'Setup'],
			'handler' => ['module' => 'profileSetup', 'controller' => 'Setup', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
	public function hookRenderMenuBar($pa_menu_bar) {
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !is_array($pa_menu_bar)) { return $pa_menu_bar; }
		if (sizeof($withdrawn = $this->withdrawn())) {
			foreach($settings['menus'] as $menu) {
				if (is_array($pa_menu_bar[$menu]['navigation'] ?? null)) { $pa_menu_bar[$menu]['navigation'] = $this->prune($pa_menu_bar[$menu]['navigation'], $withdrawn); }
			}
		}
		if ($settings['setup_open'] && ($o_request = $this->getRequest()) && $o_request->isLoggedIn() && in_array((int)$o_request->getUserID(), $settings['setup_user_ids'], true)) {
			$menu = $settings['menu'];
			if (!isset($pa_menu_bar[$menu])) { $pa_menu_bar[$menu] = ['displayName' => $settings['menu_label'] ?: IdC::_t('Tools'), 'navigation' => []]; }
			if (!is_array($pa_menu_bar[$menu]['navigation'] ?? null)) { $pa_menu_bar[$menu]['navigation'] = []; }
			$pa_menu_bar[$menu]['navigation']['profileSetup'] = ['displayName' => IdC::_t('Establishment setup'), 'default' => ['module' => 'profileSetup', 'controller' => 'Setup', 'action' => 'Index']];
		}
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	/** Movement panels leave the forms of the types movements are not offered for */
	public function hookBundleFormHTML($pa_params) {
		$settings = self::settings($this->ops_plugin_path);
		$t_subject = $pa_params['subject'] ?? null;
		if (!$settings['enabled'] || !($t_subject instanceof BaseModel) || !is_array($pa_params['bundles'] ?? null) || !method_exists($t_subject, 'getTypeCode')) { return $pa_params; }
		$off = self::noMovements();
		$type = (string)$t_subject->getTypeCode();
		if (($type === '') && ($o_request = $this->getRequest())) {
			// a record being created has no type yet: it comes with the request
			$wanted = (string)$o_request->getParameter('type_id', pString);
			$type = ctype_digit($wanted) ? (string)$t_subject->getTypeCodeForID((int)$wanted) : $wanted;
		}
		if (($type === '') || empty($off[$t_subject->tableName()][$type])) { return $pa_params; }
		foreach(array_keys($pa_params['bundles']) as $key) {
			if (strpos((string)$key, 'ca_movements') !== false) { unset($pa_params['bundles'][$key]); }
		}
		return $pa_params;
	}
	# -------------------------------------------------------
}
