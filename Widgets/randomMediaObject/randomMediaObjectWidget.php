<?php
/**
 * Dashboard widget "Un objet au hasard": shows one object that has a media, drawn evenly among the objects
 * that have one and that the user may read.
 *
 * It replaces the stock widget randomObject, which draws a number between 1 and the highest identifier and
 * takes the first object with a media above it: on a base where the objects with media have low identifiers
 * (archives or library records added later) that draw is nearly always empty. The stock widget is withdrawn
 * by a local configuration file: app/conf/local/randomObjectWidget.conf with "enabled = 0".
 */
require_once(__CA_LIB_DIR__.'/BaseWidget.php');
require_once(__CA_LIB_DIR__.'/IWidget.php');

class randomMediaObjectWidget extends BaseWidget implements IWidget {
	# -------------------------------------------------------
	private $opo_config;
	static $s_widget_settings = [];
	# -------------------------------------------------------
	public function __construct($ps_widget_path, $pa_settings) {
		// same texts as the stock widget, already translated by the application
		$this->title = _t('Random Object');
		$this->description = _t('Displays a random object from the collection');
		parent::__construct($ps_widget_path, $pa_settings);
		$this->opo_config = Configuration::load($ps_widget_path.'/conf/randomMediaObjectWidget.conf');
	}
	# -------------------------------------------------------
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => (bool)$this->opo_config->get('enabled')];
	}
	# -------------------------------------------------------
	/** One object with a media that the user may read; null when there is none. A few draws at most. */
	private function draw() : ?ca_objects {
		$o_db = new Db();
		$qr = $o_db->query("SELECT COUNT(DISTINCT o.object_id) AS n FROM ca_objects o INNER JOIN ca_objects_x_object_representations x ON x.object_id = o.object_id INNER JOIN ca_object_representations r ON r.representation_id = x.representation_id WHERE o.deleted = 0 AND r.deleted = 0");
		$total = $qr->nextRow() ? (int)$qr->get('n') : 0;
		$o_request = $this->getRequest();
		for($try = 0; ($try < 8) && ($total > 0); $try++) {
			$qr = $o_db->query("SELECT DISTINCT o.object_id FROM ca_objects o INNER JOIN ca_objects_x_object_representations x ON x.object_id = o.object_id INNER JOIN ca_object_representations r ON r.representation_id = x.representation_id WHERE o.deleted = 0 AND r.deleted = 0 ORDER BY o.object_id LIMIT 1 OFFSET ".random_int(0, $total - 1));
			if (!$qr->nextRow()) { continue; }
			$t_object = new ca_objects((int)$qr->get('object_id'));
			if ($t_object->getPrimaryKey() && (!$o_request || $t_object->isReadable($o_request))) { return $t_object; }
		}
		return null;
	}
	# -------------------------------------------------------
	public function renderWidget($ps_widget_id, &$pa_settings) {
		parent::renderWidget($ps_widget_id, $pa_settings);
		$version = (string)($this->opo_config->get('version') ?: 'medium');
		$t_object = $this->draw();
		$representation = $t_object ? $t_object->getPrimaryRepresentation([$version]) : null;
		$this->opo_view->setVar('request', $this->getRequest());
		$this->opo_view->setVar('object_id', $t_object ? (int)$t_object->getPrimaryKey() : null);
		$this->opo_view->setVar('image', is_array($representation) ? ($representation['tags'][$version] ?? null) : null);
		$this->opo_view->setVar('label', $t_object ? (string)$t_object->getLabelForDisplay() : '');
		$this->opo_view->setVar('idno', $t_object ? (string)$t_object->get('ca_objects.idno') : '');
		return $this->opo_view->render('main_html.php');
	}
	# -------------------------------------------------------
	/** The widget adds no right: it shows what the user may read */
	static public function getRoleActionList() {
		return [];
	}
	# -------------------------------------------------------
}

BaseWidget::$s_widget_settings['randomMediaObjectWidget'] = [];
