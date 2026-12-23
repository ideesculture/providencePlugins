<?php
/**
 * Dashboard widget "Suivi de régie": the counts of the follow-up views of the trackingViews plugin,
 * each one leading to its list. The views themselves are declared in the configuration of the plugin.
 */
require_once(__CA_LIB_DIR__.'/BaseWidget.php');
require_once(__CA_LIB_DIR__.'/IWidget.php');

class trackingViewsWidget extends BaseWidget implements IWidget {
	# -------------------------------------------------------
	private $opo_config;
	static $s_widget_settings = [];
	# -------------------------------------------------------
	public function __construct($ps_widget_path, $pa_settings) {
		$this->title = self::text('Registrar follow-up');
		$this->description = self::text('Works not returned, late returns, condition reports to do: the counts of the follow-up views.');
		parent::__construct($ps_widget_path, $pa_settings);
		$this->opo_config = Configuration::load($ps_widget_path.'/conf/trackingViewsWidget.conf');
	}
	# -------------------------------------------------------
	/** A text of the widget, translated with the texts of the trackingViews plugin when it is there */
	public static function text(string $text, ...$args) : string {
		$path = __CA_APP_DIR__.'/plugins/trackingViews';
		if (!class_exists('IdC', false) && file_exists($path.'/lib/IdC.php')) { require_once($path.'/lib/IdC.php'); }
		if (!class_exists('IdC', false)) { foreach($args as $i => $arg) { $text = str_replace('%'.($i + 1), (string)$arg, $text); } return $text; }
		if (!IdC::registered('trackingViews') && file_exists($path.'/conf/trackingViews_translations.conf')) { IdC::registerFile('trackingViews', $path.'/conf/trackingViews_translations.conf'); }
		return IdC::_t($text, ...$args);
	}
	# -------------------------------------------------------
	/** Path of the trackingViews plugin when it is installed and enabled, null otherwise */
	private function plugin() : ?string {
		$path = __CA_APP_DIR__.'/plugins/trackingViews';
		if (!file_exists($path.'/lib/TrackingViewsEngine.php')) { return null; }
		require_once($path.'/lib/TrackingViewsConfig.php');
		require_once($path.'/lib/TrackingViewsEngine.php');
		return TrackingViewsConfig::instance($path)->enabled() ? $path : null;
	}
	# -------------------------------------------------------
	public function checkStatus() {
		$available = (bool)$this->opo_config->get('enabled') && (bool)$this->plugin();
		if (!$this->getRequest() || !$this->getRequest()->user->canDoAction('can_use_tracking_views')) { $available = false; }
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => $available];
	}
	# -------------------------------------------------------
	public function renderWidget($ps_widget_id, &$pa_settings) {
		parent::renderWidget($ps_widget_id, $pa_settings);
		$views = [];
		if ($path = $this->plugin()) {
			$engine = new TrackingViewsEngine(TrackingViewsConfig::instance($path)->views(), $this->getRequest()->user);
			foreach($engine->views() as $code => $view) {
				if (!is_array($view)) { continue; }
				$views[$code] = ['label' => (string)($view['label'] ?? $code)] + $engine->count((string)$code);
			}
		}
		$this->opo_view->setVar('views', $views);
		$this->opo_view->setVar('request', $this->getRequest());
		return $this->opo_view->render('main_html.php');
	}
	# -------------------------------------------------------
	/** The widget uses the right of the plugin and adds none */
	static public function getRoleActionList() {
		return [];
	}
	# -------------------------------------------------------
}

BaseWidget::$s_widget_settings['trackingViewsWidget'] = [];
