<?php
/**
 * consultation: reading room register. A reader (an account, as for the native lending) asks for documents;
 * an agent grants or refuses, takes them out and takes them back. Kept apart from the native lending:
 * own table, own screens. A copy the library can lend is mirrored in the native lending while it is out.
 */
class consultationPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Reading room: consultation register');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('consultation')) { IdC::registerFile('consultation', $plugin_path.'/conf/consultation_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/consultation.conf overrides conf/consultation.conf key by key, lists as a whole */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/consultation.conf');
		$local = file_exists($path.'/conf/local/consultation.conf') ? Configuration::load($path.'/conf/local/consultation.conf') : null;
		$scalar = fn($key) => trim((string)(($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key)));
		$list = fn($key) => array_values(array_filter(array_map('strval', ($local && is_array($v = $local->getList($key)) && sizeof($v)) ? $v : ($base->getList($key) ?: [])), 'strlen'));
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'),
			'types' => $list('types'),
			'communicability_element' => $scalar('communicability_element'),
			'not_communicable_values' => $list('not_communicable_values'), 'undetermined_values' => $list('undetermined_values'),
			'mirror_in_native_lending' => (bool)$scalar('mirror_in_native_lending'),
			'anonymise_after_days' => max(0, (int)$scalar('anonymise_after_days')), 'anonymous_user_name' => $scalar('anonymous_user_name'),
			'register_limit' => max(10, (int)$scalar('register_limit') ?: 50)
		];
	}
	# -------------------------------------------------------
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	private function engine() : ?Consultation {
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled']) { return null; }
		require_once($this->ops_plugin_path.'/lib/Consultation.php');
		if (!Consultation::installed()) { Consultation::install(); }
		return new Consultation($settings);
	}
	# -------------------------------------------------------
	/** Left column of a record: its consultation in progress or asked for. Added to what other plugins put there. */
	public function hookAppendToEditorInspector(array $pa_params = []) {
		$t_item = $pa_params['t_item'] ?? null;
		if (!($t_item instanceof BaseModel) || ($t_item->tableName() !== 'ca_objects') || !($id = (int)$t_item->getPrimaryKey())) { return $pa_params; }
		if (!($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_params; }
		if (!$o_request->user->canDoAction('can_view_consultations') && !$o_request->user->canDoAction('can_manage_consultations')) { return $pa_params; }
		try {
			if (!($o_engine = $this->engine())) { return $pa_params; }
			require_once($this->ops_plugin_path.'/lib/ConsultationView.php');
			$buf = ConsultationView::inspector($o_request, $o_engine, $id);
			if ($buf !== '') { $pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '').$buf; }
		} catch (Throwable $e) {
			caLogEvent('ERR', 'consultation: '.$e->getMessage(), 'consultationPlugin::hookAppendToEditorInspector');
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Closes the consultations whose mirror was given back at the lending desk, then makes old ones anonymous */
	public function hookPeriodicTask(&$pa_params) {
		try {
			if ($o_engine = $this->engine()) { $o_engine->syncMirrors(); $o_engine->anonymise(); }
		} catch (Throwable $e) {
			caLogEvent('ERR', 'consultation: '.$e->getMessage(), 'consultationPlugin::hookPeriodicTask');
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Entry "Reading room" of the shared menu "Outils" (created by the first plugin that needs it) */
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!(self::settings($this->ops_plugin_path)['enabled']) || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_menu_bar; }
		if (!$o_request->user->canDoAction('can_view_consultations') && !$o_request->user->canDoAction('can_manage_consultations')) { return $pa_menu_bar; }
		if (!isset($pa_menu_bar['idc_tools'])) { $pa_menu_bar['idc_tools'] = ['displayName' => IdC::_t('Tools'), 'navigation' => []]; }
		if (!is_array($pa_menu_bar['idc_tools']['navigation'] ?? null)) { $pa_menu_bar['idc_tools']['navigation'] = []; }
		$pa_menu_bar['idc_tools']['navigation']['consultation'] = [
			'displayName' => IdC::_t('Reading room'), 'default' => ['module' => 'consultation', 'controller' => 'Consultation', 'action' => 'Index'], 'is_enabled' => 1
		];
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	/** Left column of the screens of the plugin (action Info of their controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		$pa_widgets_config['consultationInfo'] = [
			'domain' => ['module' => 'consultation', 'controller' => 'Consultation'],
			'handler' => ['module' => 'consultation', 'controller' => 'Consultation', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_view_consultations' => ['label' => IdC::_t('Can see the reading room register'), 'description' => IdC::_t('User can see the requests, the documents in the reading room and the register, with the names of the readers.')],
			'can_manage_consultations' => ['label' => IdC::_t('Can run the reading room'), 'description' => IdC::_t('User can record a request, grant or refuse it, take a document out to a reader and take it back.')]
		];
	}
	# -------------------------------------------------------
}
