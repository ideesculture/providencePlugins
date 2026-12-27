<?php
/**
 * Dashboard widget "Exploration visuelle": the plan of the rooms of the exploration plugin, coloured by their
 * occupation. Shown only when the plugin is installed and enabled, to the users who may use it.
 */
require_once(__CA_LIB_DIR__.'/BaseWidget.php');
require_once(__CA_LIB_DIR__.'/IWidget.php');

class explorationWidget extends BaseWidget implements IWidget {
	# -------------------------------------------------------
	private $opo_config;
	static $s_widget_settings = [];
	# -------------------------------------------------------
	public function __construct($ps_widget_path, $pa_settings) {
		$this->title = self::text('Visual exploration');
		$this->description = self::text('The rooms drawn on the plans, coloured by their occupation. Click a room to see its objects and those to watch.');
		parent::__construct($ps_widget_path, $pa_settings);
		$this->opo_config = Configuration::load($ps_widget_path.'/conf/explorationWidget.conf');
	}
	# -------------------------------------------------------
	/** A text of the widget, translated with the texts of the exploration plugin when it is there */
	public static function text(string $text, ...$args) : string {
		$path = __CA_APP_DIR__.'/plugins/exploration';
		if (!class_exists('IdC', false) && file_exists($path.'/lib/IdC.php')) { require_once($path.'/lib/IdC.php'); }
		if (!class_exists('IdC', false)) { foreach ($args as $i => $arg) { $text = str_replace('%'.($i + 1), (string)$arg, $text); } return $text; }
		if (!IdC::registered('exploration') && file_exists($path.'/conf/exploration_translations.conf')) { IdC::registerFile('exploration', $path.'/conf/exploration_translations.conf'); }
		return IdC::_t($text, ...$args);
	}
	# -------------------------------------------------------
	/** Settings of the exploration plugin when it is installed and enabled, null otherwise */
	private function pluginSettings() : ?array {
		$path = __CA_APP_DIR__.'/plugins/exploration';
		if (!file_exists($path.'/explorationPlugin.php') || !file_exists($path.'/lib/Exploration.php')) { return null; }
		require_once($path.'/explorationPlugin.php');
		$settings = explorationPlugin::settings($path);
		if (!$settings['enabled']) { return null; }
		require_once($path.'/lib/Exploration.php');
		require_once($path.'/lib/ExplorationView.php');
		return $settings;
	}
	# -------------------------------------------------------
	public function checkStatus() {
		$available = (bool)$this->opo_config->get('enabled') && (bool)$this->pluginSettings();
		if (!$this->getRequest() || !$this->getRequest()->user->canDoAction('can_use_exploration')) { $available = false; }
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => $available];
	}
	# -------------------------------------------------------
	public function renderWidget($ps_widget_id, &$pa_settings) {
		parent::renderWidget($ps_widget_id, $pa_settings);
		$html = '';
		if (($settings = $this->pluginSettings()) && ($o_request = $this->getRequest()) && $o_request->user->canDoAction('can_use_exploration')) {
			try {
				$html = ExplorationView::map($o_request, new Exploration($settings), $settings, ['id' => 'exWidget_'.preg_replace('![^A-Za-z0-9]+!', '', (string)$ps_widget_id), 'compact' => true,
					'height' => preg_match('!^\d+(px|vh|em|rem)$!', (string)$this->opo_config->get('height')) ? (string)$this->opo_config->get('height') : '320px']);
			} catch (Throwable $e) {
				caLogEvent('ERR', 'exploration: '.$e->getMessage(), 'explorationWidget::renderWidget');
			}
		}
		$this->opo_view->setVar('html', $html);
		return $this->opo_view->render('main_html.php');
	}
	# -------------------------------------------------------
	/** The widget uses the right of the plugin and adds none */
	static public function getRoleActionList() {
		return [];
	}
	# -------------------------------------------------------
}

BaseWidget::$s_widget_settings['explorationWidget'] = [];
