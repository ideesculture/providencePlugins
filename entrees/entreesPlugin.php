<?php
/**
 * entrees: what is announced and what has been received, on object lots and on the lines of a
 * repeatable block (arrivals of an archaeological operation). Reads the records, stores nothing.
 */
class entreesPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Entries: announced and received');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('entrees')) { IdC::registerFile('entrees', $plugin_path.'/conf/entrees_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/entrees.conf overrides conf/entrees.conf key by key, "records", "blocks" and "unit_codes" as a whole */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/entrees.conf');
		$local = file_exists($path.'/conf/local/entrees.conf') ? Configuration::load($path.'/conf/local/entrees.conf') : null;
		$scalar = fn($key) => trim((string)(($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key)));
		$assoc = fn($key) => ($local && is_array($v = $local->getAssoc($key)) && sizeof($v)) ? $v : ($base->getAssoc($key) ?: []);
		$units = array_map('strval', $assoc('unit_codes'));
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'),
			'records' => array_filter($assoc('records'), 'is_array'), 'blocks' => array_filter($assoc('blocks'), 'is_array'),
			'unit_codes' => ['ml' => $units['ml'] ?? 'ml', 'm3' => $units['m3'] ?? 'm3']
		];
	}
	# -------------------------------------------------------
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	/** Left column of a lot or of a record with a block of arrivals: announced, received, difference. Added to what other plugins put there. */
	public function hookAppendToEditorInspector(array $pa_params = []) {
		$t_item = $pa_params['t_item'] ?? null;
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($t_item instanceof BaseModel) || !in_array($t_item->tableName(), ['ca_object_lots', 'ca_collections'], true) || !($id = (int)$t_item->getPrimaryKey())) { return $pa_params; }
		if (!($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_view_entrees')) { return $pa_params; }
		try {
			require_once($this->ops_plugin_path.'/lib/Entrees.php');
			$o_engine = new Entrees($settings);
			if (!$o_engine->concerns($t_item)) { return $pa_params; }
			require_once($this->ops_plugin_path.'/lib/EntreesView.php');
			$pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '').EntreesView::inspector($o_request, $o_engine, $t_item->tableName(), $id);
		} catch (Throwable $e) {
			caLogEvent('ERR', 'entrees: '.$e->getMessage(), 'entreesPlugin::hookAppendToEditorInspector');
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Entry of the shared menu "Outils" (created by the first plugin that needs it) */
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!(self::settings($this->ops_plugin_path)['enabled']) || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_menu_bar; }
		if (!$o_request->user->canDoAction('can_view_entrees')) { return $pa_menu_bar; }
		if (!isset($pa_menu_bar['idc_tools'])) { $pa_menu_bar['idc_tools'] = ['displayName' => IdC::_t('Tools'), 'navigation' => []]; }
		if (!is_array($pa_menu_bar['idc_tools']['navigation'] ?? null)) { $pa_menu_bar['idc_tools']['navigation'] = []; }
		// The list joins the "Archives" entry of the menu, shared with the archives plugin (key idc_archives),
		// created here when that plugin has not run yet or is absent
		$entry = ['displayName' => IdC::_t('Entries announced and received'), 'default' => ['module' => 'entrees', 'controller' => 'Entrees', 'action' => 'Index'], 'is_enabled' => 1];
		if (!is_array($pa_menu_bar['idc_tools']['navigation']['idc_archives']['submenu']['navigation'] ?? null)) {
			$pa_menu_bar['idc_tools']['navigation']['idc_archives'] = ['displayName' => _t('Archives'), 'default' => $entry['default'], 'submenu' => ['navigation' => []]];
		}
		$pa_menu_bar['idc_tools']['navigation']['idc_archives']['submenu']['navigation']['entrees'] = $entry;
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_view_entrees' => ['label' => IdC::_t('Can see the entries announced and received'), 'description' => IdC::_t('User can see the list of the entries and what was received against what was announced.')]
		];
	}
	# -------------------------------------------------------
	/** Left column of the screens of the plugin (action Info of their controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		$pa_widgets_config['entreesInfo'] = [
			'domain' => ['module' => 'entrees', 'controller' => 'Entrees'],
			'handler' => ['module' => 'entrees', 'controller' => 'Entrees', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
}
