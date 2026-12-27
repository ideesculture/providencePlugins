<?php
/**
 * visiteGuidee: guided tour of CollectiveAccess.
 * A player page shows the application in a frame and plays lessons in it (fake pointer, typing, banner).
 * Lessons are data files (lecons/*.json): the player knows gestures, a lesson says which ones.
 */
class visiteGuideePlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Guided tour of CollectiveAccess: lessons played in the real application.');
		parent::__construct();
	}
	# -------------------------------------------------------
	/** conf/local/visiteGuidee.conf overrides, key by key, conf/visiteGuidee.conf */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = null;
		if ($settings !== null) { return $settings; }
		$path = rtrim($plugin_path ?: __DIR__, '/');
		$base = Configuration::load($path.'/conf/visiteGuidee.conf');
		$local = file_exists($path.'/conf/local/visiteGuidee.conf') ? Configuration::load($path.'/conf/local/visiteGuidee.conf') : null;
		$enabled = ($local && in_array('enabled', $local->getScalarKeys() ?: [], true)) ? $local->get('enabled') : $base->get('enabled');
		$groups = null;
		try { if ($local && is_array($g = $local->getAssoc('groups')) && sizeof($g)) { $groups = $g; } } catch (Throwable $e) { $groups = null; }
		if (!is_array($groups)) { $groups = $base->getAssoc('groups') ?: []; }
		return $settings = ['enabled' => (bool)$enabled, 'groups' => array_map('strval', array_filter($groups, 'is_scalar'))];
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('visiteGuidee')) { IdC::registerFile('visiteGuidee', $plugin_path.'/conf/visiteGuidee_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	/**
	 * Lessons of the plugin, read from lecons/*.json: [code => lesson]. A file that cannot be read, or whose
	 * lesson has no step, is left out.
	 */
	public static function lessons(?string $plugin_path=null) : array {
		$path = rtrim($plugin_path ?: __DIR__, '/'); $out = [];
		foreach(glob($path.'/lecons/*.json') ?: [] as $file) {
			$lesson = json_decode((string)file_get_contents($file), true);
			$code = basename($file, '.json');
			if (!is_array($lesson) || !preg_match('/^[a-z0-9-]+$/', $code) || !is_array($lesson['etapes'] ?? null) || !sizeof($lesson['etapes'])) { continue; }
			$lesson['code'] = $code;
			$out[$code] = $lesson;
		}
		uasort($out, fn($a, $b) => [(int)($a['rang'] ?? 500), (string)$a['titre']] <=> [(int)($b['rang'] ?? 500), (string)$b['titre']]);
		return $out;
	}
	# -------------------------------------------------------
	/** Entry of the shared menu "Outils" (created by the first plugin that needs it) */
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!self::settings($this->ops_plugin_path)['enabled'] || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_use_visite_guidee')) { return $pa_menu_bar; }
		self::loadTranslations($this->ops_plugin_path);
		if (!isset($pa_menu_bar['idc_tools'])) { $pa_menu_bar['idc_tools'] = ['displayName' => IdC::_t('Tools'), 'navigation' => []]; }
		if (!is_array($pa_menu_bar['idc_tools']['navigation'] ?? null)) { $pa_menu_bar['idc_tools']['navigation'] = []; }
		$pa_menu_bar['idc_tools']['navigation']['visite_guidee'] = ['displayName' => IdC::_t('Guided tour'), 'default' => ['module' => 'visiteGuidee', 'controller' => 'Visite', 'action' => 'Index'], 'is_enabled' => 1];
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_use_visite_guidee' => ['label' => IdC::_t('Can follow the guided tour'), 'description' => IdC::_t('User can open the lessons of the guided tour. The lessons act with the rights of the user: they create and change records.')]
		];
	}
	# -------------------------------------------------------
}
