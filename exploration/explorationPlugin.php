<?php
/**
 * exploration: the storage locations drawn on the plans of the establishment. A room is a storage location
 * whose georeference is an outline; it shows its objects, the objects to watch and its occupation.
 */
class explorationPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Visual exploration of the storage locations on the plans');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('exploration')) { IdC::registerFile('exploration', $plugin_path.'/conf/exploration_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/exploration.conf overrides conf/exploration.conf key by key, lists and blocks as a whole */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/exploration.conf');
		$local = file_exists($path.'/conf/local/exploration.conf') ? Configuration::load($path.'/conf/local/exploration.conf') : null;
		$has = fn($key) => $local && in_array($key, $local->getScalarKeys() ?: [], true);
		$scalar = fn($key) => trim((string)($has($key) ? $local->get($key) : $base->get($key)));
		// a list or a block of the local file replaces the delivered one as a whole
		$list = fn($key) => array_values(array_filter(array_map('strval', ($local && is_array($v = $local->getList($key)) && sizeof($v)) ? $v : ($base->getList($key) ?: [])), 'strlen'));
		$assoc = fn($key) => ($local && is_array($v = $local->getAssoc($key)) && sizeof($v)) ? $v : ($base->getAssoc($key) ?: []);
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'),
			'mode' => (strtolower($scalar('mode')) === 'contour') ? 'contour' : 'emplacement',
			'georeference_element' => $scalar('georeference_element'),
			'location_relationship' => $scalar('location_relationship'), 'content_relationship' => $scalar('content_relationship'),
			'object_types' => $list('object_types'),
			'watch' => array_filter($assoc('watch'), 'is_array'),
			'thumbnails' => max(0, (int)($scalar('thumbnails') ?: 24)),
			'height' => preg_match('!^\d+(px|vh|em|rem)$!', $scalar('height')) ? $scalar('height') : '640px'
		];
	}
	# -------------------------------------------------------
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	/** Left column of a storage location that is a room: its number of objects and the way to its plan */
	public function hookAppendToEditorInspector(array $pa_params = []) {
		$t_item = $pa_params['t_item'] ?? null;
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($t_item instanceof BaseModel) || ($t_item->tableName() !== 'ca_storage_locations') || !($id = (int)$t_item->getPrimaryKey())) { return $pa_params; }
		if (!($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_use_exploration')) { return $pa_params; }
		try {
			require_once($this->ops_plugin_path.'/lib/Exploration.php');
			$o_engine = new Exploration($settings);
			if (!sizeof($layers = $o_engine->layers($o_request->getBaseUrlPath())) || !isset(($rooms = $o_engine->rooms($layers))[$id])) { return $pa_params; }
			$count = sizeof($o_engine->objectsByRoom($layers)[$id] ?? []);
			$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
			$pa_params['caEditorInspectorAppend'] = ($pa_params['caEditorInspectorAppend'] ?? '')
				."<div style='margin:8px 0;padding:6px 8px;border:1px solid #ccc;background:#fff;color:#111;font-size:12px;'><b>".$e(IdC::_t('Visual exploration'))."</b><br>"
				.$e(IdC::_t('%1 object(s) in this room', $count))."<br>"
				."<a href='".$e(caNavUrl($o_request, 'exploration', 'Exploration', 'Index', ['room' => $id]))."' style='display:inline-block;margin-top:4px;padding:2px 8px;border-radius:3px;background:#1b6f7a;color:#fff;font-size:11px;text-decoration:none;'>".$e(IdC::_t('See on the plan'))."</a></div>";
		} catch (Throwable $e) {
			caLogEvent('ERR', 'exploration: '.$e->getMessage(), 'explorationPlugin::hookAppendToEditorInspector');
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Entry in the "Find" menu of the application */
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!(self::settings($this->ops_plugin_path)['enabled']) || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_menu_bar; }
		if (!$o_request->user->canDoAction('can_use_exploration') || !isset($pa_menu_bar['find']) || !is_array($pa_menu_bar['find']['navigation'] ?? null)) { return $pa_menu_bar; }
		$pa_menu_bar['find']['navigation']['exploration'] = [
			'displayName' => IdC::_t('Visual exploration'),
			'default' => ['module' => 'exploration', 'controller' => 'Exploration', 'action' => 'Index']
		];
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_use_exploration' => ['label' => IdC::_t('Can use the visual exploration'), 'description' => IdC::_t('User can see the storage locations on the plans, with their objects and their occupation.')]
		];
	}
	# -------------------------------------------------------
}
