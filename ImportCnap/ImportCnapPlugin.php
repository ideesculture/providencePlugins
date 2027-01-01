<?php
/**
 * ImportCnap: searches the online collection of the Cnap (Centre national des arts plastiques,
 * public navigart API), shows what the import would write, then creates an ordinary object record.
 * The fields written come from the configuration; the plugin does not depend on any other plugin.
 */
class ImportCnapPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Import of object records from the online collection of the Cnap');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('ImportCnap')) { IdC::registerFile('ImportCnap', $plugin_path.'/conf/ImportCnap_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/ImportCnap.conf overrides conf/ImportCnap.conf key by key, "dimensions" as a whole */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/ImportCnap.conf');
		$local = file_exists($path.'/conf/local/ImportCnap.conf') ? Configuration::load($path.'/conf/local/ImportCnap.conf') : null;
		$scalar = fn($key) => trim((string)(($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key)));
		$assoc = fn($key) => ($local && is_array($v = $local->getAssoc($key)) && sizeof($v)) ? $v : ($base->getAssoc($key) ?: []);
		$out = ['enabled' => (bool)$scalar('enabled'), 'results_per_page' => min(100, max(5, (int)($scalar('results_per_page') ?: 25))), 'author_create' => (bool)$scalar('author_create'), 'dimensions' => array_map('strval', $assoc('dimensions'))];
		foreach (['controle_action', 'api_base', 'public_url', 'user_agent', 'object_type', 'locale', 'number_target', 'title_element', 'denomination_element', 'description_element',
			'date_element', 'materials_element', 'source_element', 'author_relationship', 'author_entity_type', 'author_name_order'] as $key) { $out[$key] = $scalar($key); }
		$out['api_base'] = rtrim($out['api_base'], '/');
		if ($out['number_target'] === '') { $out['number_target'] = 'idno'; }
		if ($out['locale'] === '') { $out['locale'] = 'fr_FR'; }
		if ($out['user_agent'] === '') { $out['user_agent'] = 'CollectiveAccess (ImportCnap)'; }
		return $settings[$path] = $out;
	}
	# -------------------------------------------------------
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	/** Entry of the Import menu, for the accounts holding the action of the key controle_action */
	public function hookRenderMenuBar($pa_menu_bar) {
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_menu_bar; }
		if (($settings['controle_action'] === '') || !$o_request->user->canDoAction($settings['controle_action'])) { return $pa_menu_bar; }
		if (!isset($pa_menu_bar['Import'])) { $pa_menu_bar['Import'] = ['displayName' => _t('Import'), 'navigation' => []]; }
		if (!is_array($pa_menu_bar['Import']['navigation'] ?? null)) { $pa_menu_bar['Import']['navigation'] = []; }
		$pa_menu_bar['Import']['navigation']['ImportCnap_import'] = [
			'displayName' => IdC::_t('Cnap import'),
			'default' => ['module' => 'ImportCnap', 'controller' => 'Import', 'action' => 'Index']
		];
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		return [];
	}
	# -------------------------------------------------------
}
