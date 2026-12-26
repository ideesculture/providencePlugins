<?php
/**
 * Dashboard widget "Réserves saturées": the storage locations at or above the saturation threshold
 * of the occupation plugin, fullest first. Shown only when the plugin is installed and enabled.
 */
require_once(__CA_LIB_DIR__.'/BaseWidget.php');
require_once(__CA_LIB_DIR__.'/IWidget.php');

class occupationWidget extends BaseWidget implements IWidget {
	# -------------------------------------------------------
	private $opo_config;
	static $s_widget_settings = [];
	# -------------------------------------------------------
	public function __construct($ps_widget_path, $pa_settings) {
		$this->title = self::text('Saturated stores');
		$this->description = self::text('Storage locations at or above the saturation threshold.');
		parent::__construct($ps_widget_path, $pa_settings);
		$this->opo_config = Configuration::load($ps_widget_path.'/conf/occupationWidget.conf');
	}
	# -------------------------------------------------------
	/** A text of the widget, translated with the texts of the occupation plugin when it is there */
	public static function text(string $text, ...$args) : string {
		$path = __CA_APP_DIR__.'/plugins/occupation';
		if (!class_exists('IdC', false) && file_exists($path.'/lib/IdC.php')) { require_once($path.'/lib/IdC.php'); }
		if (!class_exists('IdC', false)) { foreach ($args as $i => $arg) { $text = str_replace('%'.($i + 1), (string)$arg, $text); } return $text; }
		if (!IdC::registered('occupation') && file_exists($path.'/conf/occupation_translations.conf')) { IdC::registerFile('occupation', $path.'/conf/occupation_translations.conf'); }
		return IdC::_t($text, ...$args);
	}
	# -------------------------------------------------------
	/** Engine of the occupation plugin when it is installed and enabled, null otherwise */
	private function engine() : ?Occupation {
		$path = __CA_APP_DIR__.'/plugins/occupation';
		if (!file_exists($path.'/lib/Occupation.php') || !file_exists($path.'/occupationPlugin.php')) { return null; }
		require_once($path.'/occupationPlugin.php');
		$settings = occupationPlugin::settings($path);
		if (!$settings['enabled']) { return null; }
		require_once($path.'/lib/Occupation.php');
		require_once($path.'/lib/OccupationView.php');
		return Occupation::installed() ? new Occupation($settings) : null;
	}
	# -------------------------------------------------------
	public function checkStatus() {
		$available = (bool)$this->opo_config->get('enabled') && (bool)$this->engine();
		if (!$this->getRequest() || !$this->getRequest()->user->canDoAction('can_view_occupation')) { $available = false; }
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => $available];
	}
	# -------------------------------------------------------
	public function renderWidget($ps_widget_id, &$pa_settings) {
		parent::renderWidget($ps_widget_id, $pa_settings);
		$rows = []; $nodes = [];
		if ($engine = $this->engine()) {
			$nodes = $engine->tree();
			$rows = array_slice($engine->saturated($nodes), 0, max(1, (int)($this->opo_config->get('rows') ?: 10)));
		}
		$this->opo_view->setVar('rows', $rows);
		$this->opo_view->setVar('nodes', $nodes);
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

BaseWidget::$s_widget_settings['occupationWidget'] = [];
