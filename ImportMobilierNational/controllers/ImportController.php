<?php
/**
 * Index (GET)    search form
 * Search (GET)   notices found at the Mobilier national, with those already in the base
 * Details (GET)  one notice: what the import would write, nothing is written
 * Import (POST)  creates the record and shows the report
 */
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/ImportMobilierNationalSource.php');
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/ImportMobilierNationalEngine.php');

class ImportController extends ActionController {
	# -------------------------------------------------------
	// State-changing action: POST with the session security token only
	const POST_ONLY_ACTIONS = ['Import'];
	/** @var array */
	protected $settings;
	/** @var ImportMobilierNationalSource */
	protected $source;
	/** @var ImportMobilierNationalEngine */
	protected $engine;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/ImportMobilierNational';
		$this->settings = ImportMobilierNationalPlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('ImportMobilierNational is not enabled'), 404); }
		ImportMobilierNationalPlugin::loadTranslations($plugin_path);
		$this->source = new ImportMobilierNationalSource($this->settings);
		$this->engine = new ImportMobilierNationalEngine($this->settings);
	}
	# -------------------------------------------------------
	/** False when the user lacks the right: the usual "access denied" screen is shown, the action stops there */
	private function allowed() : bool {
		$action = $this->settings['controle_action'];
		if ($this->request->isLoggedIn() && ($action !== '') && $this->request->user->canDoAction($action)) { return true; }
		$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
		return false;
	}
	# -------------------------------------------------------
	public function Index() {
		if (!$this->allowed()) { return; }
		$this->view->setVar('search', '');
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	public function Search() {
		if (!$this->allowed()) { return; }
		$search = trim((string)$this->request->getParameter('search', pString));
		$page = max(1, (int)$this->request->getParameter('page', pInteger));
		$this->view->setVar('search', $search);
		$this->view->setVar('media_base', $this->settings['media_base']);
		$this->view->setVar('per_page', (int)$this->settings['results_per_page']);
		$this->view->setVar('error', null);
		$this->view->setVar('results', null);
		if ($search === '') {
			$this->view->setVar('error', IdC::_t('Type an inventory number or words to search for.'));
		} elseif (!($results = $this->source->search($search, $page, $error))) {
			$this->view->setVar('error', $error);
		} else {
			foreach ($results['notices'] as $i => $notice) {
				$number = ImportMobilierNationalSource::number((string)($notice['inventory_id'] ?? ''));
				$results['notices'][$i]['_number'] = $number;
				$results['notices'][$i]['_existing'] = $this->engine->existing($number);
			}
			$this->view->setVar('results', $results);
		}
		$this->render('search_results_html.php');
	}
	# -------------------------------------------------------
	public function Details() {
		if (!$this->allowed()) { return; }
		$id = (string)$this->request->getParameter('id', pString);
		$this->view->setVar('id', $id);
		$this->view->setVar('error', null);
		if (!($notice = $this->source->notice($id, $error))) {
			$this->view->setVar('error', $error);
		} else {
			$this->view->setVar('notice', $notice);
			$this->view->setVar('media_base', $this->settings['media_base']);
			$this->view->setVar('public_url', $this->source->publicUrl($id));
			$this->view->setVar('report', $this->engine->preview($this->source->normalise($notice)));
		}
		$this->render('details_html.php');
	}
	# -------------------------------------------------------
	public function Import() {
		if (!$this->allowed()) { return; }
		if ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !caValidateCSRFToken($this->request)) { throw new ApplicationException(_t('Access denied'), 403); }
		$id = (string)$this->request->getParameter('id', pString);
		$this->view->setVar('id', $id);
		$this->view->setVar('public_url', $this->source->publicUrl($id));
		$empty = ['ok' => false, 'object_id' => null, 'message' => '', 'duplicate' => [], 'siblings' => [], 'warnings' => [], 'taken' => [], 'not_taken' => [], 'created_entities' => []];
		if (!($notice = $this->source->notice($id, $error))) {
			$this->view->setVar('report', array_merge($empty, ['message' => $error]));
		} else {
			$this->view->setVar('report', $this->engine->import($this->source->normalise($notice)));
		}
		$this->render('import_result_html.php');
	}
	# -------------------------------------------------------
}
