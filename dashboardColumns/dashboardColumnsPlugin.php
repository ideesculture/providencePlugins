<?php
/**
 * dashboardColumns: more than two columns of widgets on the dashboard. The stock dashboard stores any number
 * of columns but only draws and reorders two: this plugin saves the order of all the columns, and the dashboard
 * view of the theme draws them when the plugin is enabled.
 */
class dashboardColumnsPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		self::loadTranslations($ps_plugin_path);
		$this->description = IdC::_t('More than two columns of widgets on the dashboard.');
		parent::__construct();
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('dashboardColumns')) { IdC::registerFile('dashboardColumns', $plugin_path.'/conf/dashboardColumns_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/dashboardColumns.conf overrides conf/dashboardColumns.conf key by key */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/dashboardColumns.conf');
		$local = file_exists($path.'/conf/local/dashboardColumns.conf') ? Configuration::load($path.'/conf/local/dashboardColumns.conf') : null;
		$scalar = fn($key) => ($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key);
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'),
			'columns' => max(2, min(6, (int)$scalar('columns') ?: 3))
		];
	}
	# -------------------------------------------------------
	/** Number of columns the dashboard view should draw: 2, as the stock dashboard, when the plugin is disabled */
	public static function columnCount() : int {
		$settings = self::settings();
		return $settings['enabled'] ? $settings['columns'] : 2;
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	static public function getRoleActionList() {
		return [];
	}
	# -------------------------------------------------------
}
