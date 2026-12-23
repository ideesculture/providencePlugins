<?php
/**
 * trackingViews: follow-up views of the registrar (works not returned, late returns, condition reports
 * to do, workload of each conservator...), declared in the configuration.
 */
require_once(__DIR__.'/lib/TrackingViewsConfig.php');
require_once(__DIR__.'/lib/TrackingViewsEngine.php');

class trackingViewsPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	/** @var TrackingViewsConfig */
	private $opo_config;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->description = _t('Follow-up views of the registrar: works not returned, late returns, condition reports to do.');
		parent::__construct();
		$this->opo_config = TrackingViewsConfig::instance($ps_plugin_path);
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('trackingViews')) { IdC::registerFile('trackingViews', $plugin_path.'/conf/trackingViews_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => $this->opo_config->enabled()];
	}
	# -------------------------------------------------------
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!$this->opo_config->enabled() || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_use_tracking_views')) { return $pa_menu_bar; }
		$menu = (string)($this->opo_config->get('menu') ?: 'idc_tools');
		// The menu shared by the plugins is created by the first one that needs it
		if (!isset($pa_menu_bar[$menu])) { $pa_menu_bar[$menu] = ['displayName' => (string)($this->opo_config->get('menu_label') ?: IdC::_t('Tools')), 'navigation' => []]; }
		if (!is_array($pa_menu_bar[$menu]['navigation'] ?? null)) { $pa_menu_bar[$menu]['navigation'] = []; }
		$pa_menu_bar[$menu]['navigation']['trackingViews'] = [
			'displayName' => IdC::_t('Follow-up'),
			'default' => ['module' => 'trackingViews', 'controller' => 'Views', 'action' => 'Index']
		];
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_use_tracking_views' => [
				'label' => IdC::_t('Can use the follow-up views'),
				'description' => IdC::_t('User can open the follow-up views (works not returned, late returns, condition reports to do...) and export them.')
			]
		];
	}
	# -------------------------------------------------------
}
