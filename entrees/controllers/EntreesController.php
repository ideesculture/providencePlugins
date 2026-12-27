<?php
/**
 * Index (GET)   the entries announced, then the entries received
 */
require_once(__CA_APP_DIR__.'/plugins/entrees/lib/Entrees.php');
require_once(__CA_APP_DIR__.'/plugins/entrees/lib/EntreesView.php');

class EntreesController extends ActionController {
	# -------------------------------------------------------
	const RECEIVED_SHOWN = 200;
	/** @var array */
	protected $settings;
	/** @var Entrees */
	protected $engine;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/entrees';
		$this->settings = entreesPlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('entrees is not enabled'), 404); }
		entreesPlugin::loadTranslations($plugin_path);
		$this->engine = new Entrees($this->settings);
	}
	# -------------------------------------------------------
	/** False when the user lacks the right: the usual "access denied" screen is shown, the action stops there */
	private function allowed(string $action) : bool {
		if ($this->request->isLoggedIn() && $this->request->user->canDoAction($action)) { return true; }
		$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
		return false;
	}
	# -------------------------------------------------------
	public function Index() {
		if (!$this->allowed('can_view_entrees')) { return; }
		$readable = []; $announced = []; $received = []; $location_ids = [];
		foreach ($this->engine->entries() as $entry) {
			// an entry of a record the user may not read is left out
			$key = $entry['table'].':'.$entry['id'];
			if (!isset($readable[$key])) {
				$t_record = Datamodel::getInstance($entry['table'], false);
				$readable[$key] = $t_record && $t_record->load($entry['id']) && $t_record->isReadable($this->request);
			}
			if (!$readable[$key]) { continue; }
			if ($entry['location_id']) { $location_ids[$entry['location_id']] = true; }
			if ($entry['state'] === 'announced') { $announced[] = $entry; } else { $received[] = $entry; }
		}
		// soonest first, entries without a planned date at the top: they are the ones to complete
		usort($announced, fn($a, $b) => ((int)$a['planned'] <=> (int)$b['planned']) ?: strnatcasecmp($a['idno'], $b['idno']));
		usort($received, fn($a, $b) => ((int)$b['received'] <=> (int)$a['received']) ?: strnatcasecmp($a['idno'], $b['idno']));
		$total_received = sizeof($received);
		$received = array_slice($received, 0, self::RECEIVED_SHOWN);
		// what arrived: per lot; for a block, for the record as a whole (the block does not say which container came with which line)
		$arrived = []; $block_totals = [];
		foreach ($received as $entry) {
			$key = $entry['table'].':'.$entry['id'];
			if (isset($arrived[$key])) { continue; }
			$summary = $this->engine->summary($entry['table'], $entry['id']);
			$arrived[$key] = $summary['arrived'];
			$block_totals[$key] = $summary['received'];
		}
		$locations = [];
		if (sizeof($location_ids)) {
			$qr = (new Db())->query("SELECT s.location_id, MIN(l.name) name FROM ca_storage_locations s LEFT JOIN ca_storage_location_labels l ON l.location_id = s.location_id AND l.is_preferred = 1 WHERE s.location_id IN (?) GROUP BY s.location_id", [array_keys($location_ids)]);
			while ($qr->nextRow()) { $locations[(int)$qr->get('location_id')] = (string)$qr->get('name'); }
		}
		$this->view->setVar('announced', $announced);
		$this->view->setVar('received', $received);
		$this->view->setVar('total_received', $total_received);
		$this->view->setVar('arrived', $arrived);
		$this->view->setVar('block_totals', $block_totals);
		$this->view->setVar('locations', $locations);
		$this->view->setVar('has_occupation', (bool)Entrees::occupation());
		$this->view->setVar('engine', $this->engine);
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	/** Left column of the screen: the picture of the plugin */
	public function Info($pa_parameters) {
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
}
