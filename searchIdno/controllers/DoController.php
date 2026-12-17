<?php

require_once(__CA_MODELS_DIR__.'/ca_objects.php');
require_once(__CA_MODELS_DIR__.'/ca_metadata_elements.php');
require_once(__CA_APP_DIR__.'/helpers/navigationHelpers.php');

class DoController extends ActionController
{
	# -------------------------------------------------------
	protected $config;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths = null)
	{
		$conf_file = __CA_APP_DIR__ . '/plugins/searchIdno/conf/local/searchIdno.conf';
		if (!file_exists($conf_file)) {
			$conf_file = __CA_APP_DIR__ . '/plugins/searchIdno/conf/searchIdno.conf';
		}
		$this->config = Configuration::load($conf_file);

		parent::__construct($po_request, $po_response, $pa_view_paths);
	}
	# -------------------------------------------------------
	public function Search() {
		if (!(bool) $this->config->get('enabled')) {
			$this->view->setVar('message', _t("searchIdno plugin is disabled."));
			$this->render('error_html.php');
			return;
		}

		$vs_search = trim((string) $this->request->getParameter("search2", pString));
		$this->view->setVar("search2", $vs_search);
		if ($vs_search === "") {
			$this->view->setVar("results", []);
			$this->render("results_html.php");
			return;
		}

		$o_data = new Db();
		$ids = $this->findObjectIDs($o_data, $vs_search);

		// Optional prefix: when nothing matches, try again with the configured prefix (e.g. "(9)")
		$prefix = (string) $this->config->get('idno_prefix');
		if (!sizeof($ids) && strlen($prefix) && (strpos($vs_search, $prefix) !== 0)) {
			$ids = $this->findObjectIDs($o_data, $prefix.$vs_search);
		}

		if (!sizeof($ids)) {
			$this->view->setVar("results", []);
			$this->render("results_html.php");
			return;
		}

		// Optional: extend the result to all hierarchical descendants of the matching records
		if ((bool) $this->config->get('include_children')) {
			$ids = $this->addDescendants($o_data, $ids);
		}

		if (sizeof($ids) === 1) {
			$this->redirect(caEditorUrl($this->request, 'ca_objects', $ids[0]));
			return;
		}

		$this->view->setVar("results", array_map(function($id) { return ['object_id' => $id]; }, $ids));
		$this->render("results_html.php");
	}
	# -------------------------------------------------------
	/**
	 * Object ids whose identifier matches the search ("*" is a wildcard).
	 * idno_element_code = idno searches the intrinsic ca_objects.idno field; any other code searches that metadata element.
	 * normalize_separators = 1 treats "." and " " as equivalent in the identifier.
	 */
	private function findObjectIDs($o_data, string $search) : array {
		// LIKE: escape its own wildcards, then "*" typed by the user becomes "%"
		$value = str_replace("*", "%", addcslashes($search, "\\%_"));
		$norm = (bool) $this->config->get('normalize_separators');
		$code = (string) $this->config->get('idno_element_code');

		if ($code === 'idno') {
			$field = $norm ? "REPLACE(co.idno, '.', ' ')" : "co.idno";
			if ($norm) { $value = str_replace('.', ' ', $value); }
			$qr = $o_data->query("SELECT co.object_id FROM ca_objects co WHERE co.deleted = 0 AND {$field} LIKE ?", [$value]);
		} else {
			$element_id = ca_metadata_elements::getElementID($code);
			if (!$element_id) { return []; }
			$field = $norm ? "REPLACE(cav.value_longtext1, '.', ' ')" : "cav.value_longtext1";
			if ($norm) { $value = str_replace('.', ' ', $value); }
			$qr = $o_data->query("
				SELECT co.object_id
				FROM ca_attribute_values cav
				INNER JOIN ca_attributes ca ON ca.attribute_id = cav.attribute_id
				INNER JOIN ca_objects co ON ca.row_id = co.object_id
				WHERE cav.element_id = ? AND co.deleted = 0 AND ca.table_num = ? AND {$field} LIKE ?
			", [$element_id, (int) Datamodel::getTableNum('ca_objects'), $value]);
		}
		$ids = [];
		while ($qr && $qr->nextRow()) { $ids[] = (int) $qr->get('object_id'); }
		return array_values(array_unique($ids));
	}
	# -------------------------------------------------------
	private function addDescendants($o_data, array $ids) : array {
		$seen = array_fill_keys($ids, true);
		$stack = $ids;
		while (sizeof($stack)) {
			$batch = array_splice($stack, 0, 500);
			$qr = $o_data->query("SELECT object_id FROM ca_objects WHERE deleted = 0 AND parent_id IN (?)", [$batch]);
			while ($qr && $qr->nextRow()) {
				$id = (int) $qr->get('object_id');
				if (!isset($seen[$id])) { $seen[$id] = true; $stack[] = $id; }
			}
		}
		return array_keys($seen);
	}
	# -------------------------------------------------------
}
