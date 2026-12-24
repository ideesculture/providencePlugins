<?php
/**
 * returnCheck: one screen to tick the objects of a file that came back. A single validation writes the
 * return dates on the relationships, puts the objects back in their locations, creates the movement and
 * prepares the return condition reports. Files, elements and relationship types come from the configuration.
 */
class returnCheckPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('One screen to tick the objects of a loan or a treatment that came back.');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('returnCheck')) { IdC::registerFile('returnCheck', $plugin_path.'/conf/returnCheck_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/returnCheck.conf overrides conf/returnCheck.conf key by key, "files" and "movement" as a whole */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/returnCheck.conf');
		$local = file_exists($path.'/conf/local/returnCheck.conf') ? Configuration::load($path.'/conf/local/returnCheck.conf') : null;
		$scalar = fn($key) => ($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key);
		$assoc = fn($key) => ($local && is_array($v = $local->getAssoc($key)) && sizeof($v)) ? $v : ($base->getAssoc($key) ?: []);
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'), 'movements_off_var' => (string)$scalar('movements_off_var'),
			'max_locations' => (int)($scalar('max_locations') ?: 3000), 'location_relationship' => (string)$scalar('location_relationship'),
			'files' => array_filter($assoc('files'), 'is_array'), 'movement' => $assoc('movement')
		];
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	/** On a file: a button to the screen, with the number of objects still away */
	/** Left column of the screens of the plugin (action Info of its controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		if (!(self::settings($this->ops_plugin_path)['enabled'])) { return $pa_widgets_config; }
		$pa_widgets_config['returnCheckInfo'] = [
			'domain' => ['module' => 'returnCheck', 'controller' => 'Check'],
			'handler' => ['module' => 'returnCheck', 'controller' => 'Check', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
	public function hookAppendToEditorInspector(array $pa_params = []) {
		$t_item = $pa_params['t_item'] ?? null;
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($t_item instanceof BaseModel) || !$t_item->getPrimaryKey()) { return $pa_params; }
		if (!($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_check_returns')) { return $pa_params; }
		require_once($this->ops_plugin_path.'/lib/ReturnCheck.php');
		try {
			$o_check = new ReturnCheck($settings);
			if (!($file = $o_check->fileFor($t_item))) { return $pa_params; }
			$rows = $o_check->rows($t_item, $file);
		} catch (Throwable $e) {
			caLogEvent('ERR', 'returnCheck: '.$e->getMessage(), 'returnCheckPlugin::hookAppendToEditorInspector');
			return $pa_params;
		}
		if (!sizeof($rows)) { return $pa_params; }
		$away = sizeof(array_filter($rows, fn($row) => !$row['returned']));
		$url = caNavUrl($o_request, 'returnCheck', 'Check', 'Index', ['table' => $t_item->tableName(), 'id' => (int)$t_item->getPrimaryKey()]);
		// one line in the style of the other blocks of the left column: what is still away, and a small button
		$pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '')
			."<div class='returnCheck' style='display:flex;align-items:center;justify-content:space-between;gap:6px;margin:4px 0;padding:5px 8px;border:1px solid ".($away ? '#cfd4d8' : 'rgba(128,128,128,.45)').";border-radius:3px;font-size:12px;line-height:1.3;'>"
			."<span>".htmlspecialchars(IdC::_t('Returns'), ENT_QUOTES)." <span style='opacity:.7'>(".htmlspecialchars($away ? IdC::_t('%1 to come back', $away) : IdC::_t('every object is back'), ENT_QUOTES).")</span></span>"
			."<a href='".htmlspecialchars($url, ENT_QUOTES)."' title='".htmlspecialchars((string)($file['label'] ?? ''), ENT_QUOTES)."' style='flex:none;padding:2px 8px;border-radius:3px;background:".($away ? '#1b6f7a' : '#78909c').";color:#fff;font-size:11px;text-decoration:none;'>".htmlspecialchars(IdC::_t('Check in'), ENT_QUOTES)."</a></div>";
		return $pa_params;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_check_returns' => [
				'label' => IdC::_t('Can check returns'),
				'description' => IdC::_t('User can tick the objects of a loan or a treatment that came back, on the records they may edit.')
			]
		];
	}
	# -------------------------------------------------------
}
