<?php
/**
 * migrationCheck: reconciliation of a migration, by comparing a list of identifiers of the former
 * system with the records of the database. Read-only.
 */
class migrationCheckPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Reconciles a migration: a list of identifiers of the former system compared with the records of the database.');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('migrationCheck')) { IdC::registerFile('migrationCheck', $plugin_path.'/conf/migrationCheck_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/migrationCheck.conf overrides conf/migrationCheck.conf key by key */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/migrationCheck.conf');
		$local = file_exists($path.'/conf/local/migrationCheck.conf') ? Configuration::load($path.'/conf/local/migrationCheck.conf') : null;
		$scalar = fn($key) => ($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key);
		$tables = ($local && is_array($t = $local->getAssoc('tables')) && sizeof($t)) ? $t : ($base->getAssoc('tables') ?: []);
		$clean = [];
		foreach($tables as $table => $fields) { if (is_array($fields) && sizeof($fields = array_values(array_filter($fields, 'strlen')))) { $clean[(string)$table] = $fields; } }
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'), 'menu' => (string)($scalar('menu') ?: 'idc_tools'), 'menu_label' => (string)$scalar('menu_label'), 'tables' => $clean,
			'max_upload_size' => (int)($scalar('max_upload_size') ?: 10), 'max_lines' => (int)($scalar('max_lines') ?: 200000), 'max_rows' => (int)($scalar('max_rows') ?: 200)
		];
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	/** Left column of the screens of the plugin (action Info of its controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		if (!(self::settings($this->ops_plugin_path)['enabled'])) { return $pa_widgets_config; }
		$pa_widgets_config['migrationCheckInfo'] = [
			'domain' => ['module' => 'migrationCheck', 'controller' => 'Check'],
			'handler' => ['module' => 'migrationCheck', 'controller' => 'Check', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
	public function hookRenderMenuBar($pa_menu_bar) {
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_check_migration')) { return $pa_menu_bar; }
		$menu = $settings['menu'];
		if (!isset($pa_menu_bar[$menu])) { $pa_menu_bar[$menu] = ['displayName' => $settings['menu_label'] ?: IdC::_t('Tools'), 'navigation' => []]; }
		if (!is_array($pa_menu_bar[$menu]['navigation'] ?? null)) { $pa_menu_bar[$menu]['navigation'] = []; }
		$pa_menu_bar[$menu]['navigation']['migrationCheck'] = ['displayName' => IdC::_t('Migration check'), 'default' => ['module' => 'migrationCheck', 'controller' => 'Check', 'action' => 'Index']];
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_check_migration' => [
				'label' => IdC::_t('Can reconcile a migration'),
				'description' => IdC::_t('User can compare a list of identifiers of the former system with the records of the database. The lists show identifiers of every record, whatever the access of the user.')
			]
		];
	}
	# -------------------------------------------------------
}
