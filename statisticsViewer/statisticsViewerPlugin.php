<?php
/* ----------------------------------------------------------------------
 * statisticsViewerPlugin.php : ready-made statistics for CollectiveAccess
 * ----------------------------------------------------------------------
 * Plugin by idéesculture – Gautier MICHELIN
 *
 * This source code is free and modifiable under the terms of
 * GNU General Public License v3. (http://www.gnu.org/copyleft/gpl.html).
 * ----------------------------------------------------------------------
 *
 * Reports are declared in XML files, one file per universe (objects, loans...). Each report
 * is a stored SQL query shown as a table, with a chart and a CSV export.
 */
require_once(__DIR__.'/lib/StatisticsViewerConfig.php');
require_once(__DIR__.'/lib/StatisticsViewerCatalog.php');
require_once(__DIR__.'/lib/StatisticsViewerQuery.php');

class statisticsViewerPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	/** @var StatisticsViewerConfig */
	private $opo_config;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->description = _t('Ready-made statistics: stored queries shown as tables and charts.');
		parent::__construct();
		$this->opo_config = StatisticsViewerConfig::instance($ps_plugin_path);
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('statisticsViewer')) { IdC::registerFile('statisticsViewer', $plugin_path.'/conf/statisticsViewer_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => $this->opo_config->enabled()];
	}
	# -------------------------------------------------------
	/**
	 * One entry, "Statistics", in the "Tools" menu shared by the IdéesCulture plugins (key
	 * idc_tools), created here when no other plugin or navigation file has. Set
	 * menu = statisticsViewer_menu in the configuration to get a top-level menu instead.
	 */
	public function hookRenderMenuBar($pa_menu_bar) {
		if (!$this->opo_config->enabled() || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn() || !$o_request->user->canDoAction('can_use_statistics_viewer_plugin')) { return $pa_menu_bar; }
		$entry = [
			'displayName' => IdC::_t('Statistics'),
			'default' => ['module' => 'statisticsViewer', 'controller' => 'Statistics', 'action' => 'Index']
		];
		$menu = (string)($this->opo_config->get('menu') ?: 'idc_tools');
		if ($menu === 'statisticsViewer_menu') {
			// a top-level label is never a link: the entry is repeated one level down
			$pa_menu_bar[$menu] = ['displayName' => IdC::_t('Statistics'), 'navigation' => ['statisticsViewer' => $entry]];
			return $pa_menu_bar;
		}
		if (!isset($pa_menu_bar[$menu])) { $pa_menu_bar[$menu] = ['displayName' => (string)($this->opo_config->get('menu_label') ?: IdC::_t('Tools')), 'navigation' => []]; }
		if (!is_array($pa_menu_bar[$menu]['navigation'] ?? null)) { $pa_menu_bar[$menu]['navigation'] = []; }
		$pa_menu_bar[$menu]['navigation']['statisticsViewer'] = $entry;
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	/** Left column of the screens of the plugin */
	public function hookRenderWidgets($pa_widgets_config) {
		if (!$this->opo_config->enabled()) { return $pa_widgets_config; }
		foreach(['Statistics', 'Ensad'] as $controller) {
			$pa_widgets_config['statisticsViewer'.$controller.'Info'] = [
				'domain' => ['module' => 'statisticsViewer', 'controller' => $controller],
				'handler' => ['module' => 'statisticsViewer', 'controller' => 'Statistics', 'action' => 'Info', 'isplugin' => true],
				'requires' => [], 'parameters' => []
			];
		}
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_use_statistics_viewer_plugin' => [
				'label' => IdC::_t('Can use the statistics'),
				'description' => IdC::_t('User can open the statistics of the plugin and export them.')
			]
		];
	}
	# -------------------------------------------------------
}
