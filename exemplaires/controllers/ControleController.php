<?php
/**
 * Index (GET)   library records of the types that take copies and that have none
 */
class ControleController extends ActionController {
	# -------------------------------------------------------
	protected $settings;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/exemplaires';
		$this->settings = exemplairesPlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('exemplaires is not enabled'), 404); }
		exemplairesPlugin::loadTranslations($plugin_path);
	}
	# -------------------------------------------------------
	public function Index() {
		if (!$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_use_exemplaires_tools')) {
			$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
			return;
		}
		$type_ids = array_values(array_filter(array_map(fn($code) => exemplairesPlugin::typeID($code), $this->settings['types_with_copies'])));
		$copy_type_id = exemplairesPlugin::typeID($this->settings['copy_type']);
		$ids = [];
		if (sizeof($type_ids) && $copy_type_id) {
			$o_db = new Db();
			$qr = $o_db->query("
				SELECT o.object_id FROM ca_objects o
				WHERE o.deleted = 0 AND o.type_id IN (?)
					AND NOT EXISTS (SELECT 1 FROM ca_objects c WHERE c.parent_id = o.object_id AND c.type_id = ? AND c.deleted = 0)
				ORDER BY o.idno_sort, o.object_id", [$type_ids, $copy_type_id]);
			while($qr->nextRow()) { $ids[] = (int)$qr->get('object_id'); }
		}
		// records the user may not read are left out of the list and of the count
		$rows = []; $total = 0;
		$qr = sizeof($ids) ? caMakeSearchResult('ca_objects', $ids, ['checkAccess' => null]) : null;
		while($qr && $qr->nextHit()) {
			$t_object = $qr->getInstance();
			if (!$t_object || !$t_object->isReadable($this->request)) { continue; }
			$total++;
			if (sizeof($rows) >= $this->settings['control_limit']) { continue; }
			$rows[] = ['id' => (int)$qr->get('ca_objects.object_id'), 'idno' => (string)$qr->get('ca_objects.idno'), 'title' => (string)$qr->get('ca_objects.preferred_labels.name'), 'type' => (string)$qr->get('ca_objects.type_id', ['convertCodesToDisplayText' => true])];
		}
		$this->view->setVar('rows', $rows);
		$this->view->setVar('total', $total);
		$this->view->setVar('limit', $this->settings['control_limit']);
		MetaTagManager::addLink('stylesheet', __CA_URL_ROOT__.'/app/plugins/exemplaires/assets/css/exemplaires.css', 'text/css');
		return $this->render('controle_index_html.php');
	}
	# -------------------------------------------------------
	/** Left column of the screen: the picture of the plugin */
	public function Info($pa_parameters) {
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
}
