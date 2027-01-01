<?php
/**
 * setDispatch: pours the records of a set into a record and its parts (the objects of a selection into
 * an exhibition, each one in the room chosen for it). Targets are declared in the configuration.
 */
class setDispatchPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Pours the records of a set into a record and its parts, an exhibition and its rooms for example.');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('setDispatch')) { IdC::registerFile('setDispatch', $plugin_path.'/conf/setDispatch_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/setDispatch.conf overrides conf/setDispatch.conf key by key, "targets" as a whole */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/setDispatch.conf');
		$local = file_exists($path.'/conf/local/setDispatch.conf') ? Configuration::load($path.'/conf/local/setDispatch.conf') : null;
		$enabled = ($local && in_array('enabled', $local->getScalarKeys() ?: [], true)) ? $local->get('enabled') : $base->get('enabled');
		$targets = ($local && is_array($t = $local->getAssoc('targets')) && sizeof($t)) ? $t : ($base->getAssoc('targets') ?: []);
		return $settings[$path] = ['enabled' => (bool)$enabled, 'targets' => array_filter($targets, 'is_array')];
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	/** On a set: one button per target the set can be poured into */
	/** Left column of the screens of the plugin (action Info of its controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		if (!(self::settings($this->ops_plugin_path)['enabled'])) { return $pa_widgets_config; }
		$pa_widgets_config['setDispatchInfo'] = [
			'domain' => ['module' => 'setDispatch', 'controller' => 'Dispatch'],
			'handler' => ['module' => 'setDispatch', 'controller' => 'Dispatch', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
	public function hookAppendToEditorInspector(array $pa_params = []) {
		$t_item = $pa_params['t_item'] ?? null;
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($t_item instanceof ca_sets) || !$t_item->getPrimaryKey()) { return $pa_params; }
		if (!($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_dispatch_sets')) { return $pa_params; }
		$set_table = (string)Datamodel::getTableName((int)$t_item->get('table_num'));
		$buf = '';
		foreach($settings['targets'] as $code => $target) {
			if ((string)($target['set_table'] ?? '') !== $set_table) { continue; }
			// a target whose record types were all withdrawn from this installation is not offered
			$types = array_values(array_filter((array)($target['types'] ?? []), 'strlen'));
			if (sizeof($types) && ($t_target = Datamodel::getInstance((string)($target['table'] ?? ''), true)) && method_exists($t_target, 'getTypeIDForCode')
				&& !sizeof(array_filter(array_map(fn($c) => (int)$t_target->getTypeIDForCode($c), $types)))) { continue; }
			$url = caNavUrl($o_request, 'setDispatch', 'Dispatch', 'Choose', ['set_id' => (int)$t_item->getPrimaryKey(), 'target' => $code]);
			$buf .= "<a href='".htmlspecialchars($url, ENT_QUOTES)."' style='display:block;box-sizing:border-box;line-height:1.3;margin:6px 0 2px 0;padding:7px 10px;border-radius:3px;background:#1b6f7a;color:#fff;font-size:12px;text-decoration:none;'>"
				.htmlspecialchars((string)($target['label'] ?? $code), ENT_QUOTES)."</a>";
		}
		if ($buf !== '') { $pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '')."<div class='setDispatch' style='margin:10px 0;'>$buf</div>"; }
		return $pa_params;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_dispatch_sets' => [
				'label' => IdC::_t('Can pour a set into a record'),
				'description' => IdC::_t('User can link every record of a set to a record or to its parts (the objects of a set to the rooms of an exhibition), on the records they may edit.')
			]
		];
	}
	# -------------------------------------------------------
}
