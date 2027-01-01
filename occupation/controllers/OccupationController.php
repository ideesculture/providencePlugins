<?php
/**
 * Index (GET)        every storage location with its rate, and the saturated ones first
 * Forecast (GET)     taken today + entries announced - exits planned, at a chosen date
 * NoUnit (GET)       branches of locations where no unit is filled in
 * Unmeasured (GET)   containers without measure in a location and below
 * Recompute (POST)   full computation on demand
 */
require_once(__CA_APP_DIR__.'/plugins/occupation/lib/Occupation.php');
require_once(__CA_APP_DIR__.'/plugins/occupation/lib/OccupationView.php');

class OccupationController extends ActionController {
	# -------------------------------------------------------
	// State-changing action: POST with the session security token only
	const POST_ONLY_ACTIONS = ['Recompute'];
	/** @var array */
	protected $settings;
	/** @var Occupation */
	protected $engine;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/occupation';
		$this->settings = occupationPlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('occupation is not enabled'), 404); }
		occupationPlugin::loadTranslations($plugin_path);
		if (!Occupation::installed()) { Occupation::install(); }
		$this->engine = new Occupation($this->settings);
	}
	# -------------------------------------------------------
	/** False when the user lacks the right: the usual "access denied" screen is shown, the action stops there */
	private function allowed(string $action) : bool {
		if ($this->request->isLoggedIn() && $this->request->user->canDoAction($action)) { return true; }
		$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
		return false;
	}
	# -------------------------------------------------------
	private function notify(string $message, bool $error=false) : void {
		(new NotificationManager($this->request))->addNotification($message, $error ? __NOTIFICATION_TYPE_ERROR__ : __NOTIFICATION_TYPE_INFO__);
	}
	# -------------------------------------------------------
	public function Index() {
		if (!$this->allowed('can_view_occupation')) { return; }
		$nodes = $this->engine->tree();
		$this->view->setVar('engine', $this->engine);
		$this->view->setVar('nodes', $nodes);
		$this->view->setVar('saturated', $this->engine->saturated($nodes));
		$this->view->setVar('last_full_run', $this->engine->lastFullRun());
		$this->view->setVar('waiting', $this->engine->dirtyCount());
		$this->view->setVar('can_recompute', (bool)$this->request->user->canDoAction('can_recompute_occupation'));
		$this->view->setVar('settings', $this->settings);
		// linear metres typed on a record that has no storage location: they are counted nowhere
		$nowhere = [];
		foreach ($this->engine->looseWithoutLocation() as $row) {
			$t_object = new ca_objects($row['object_id']);
			if ($t_object->getPrimaryKey() && $t_object->isReadable($this->request)) { $nowhere[] = $row; }
		}
		$this->view->setVar('nowhere', $nowhere);
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	public function NoUnit() {
		if (!$this->allowed('can_view_occupation')) { return; }
		$nodes = $this->engine->tree();
		$rows = [];
		foreach (Occupation::withoutUnit($nodes) as $id => $size) { $rows[] = ['id' => $id, 'path' => Occupation::path($nodes, $id), 'size' => $size]; }
		$this->view->setVar('rows', $rows);
		$this->view->setVar('can_edit', (bool)$this->request->user->canDoAction('can_edit_ca_storage_locations'));
		$this->render('no_unit_html.php');
	}
	# -------------------------------------------------------
	/** Entries not received yet, from the entrees plugin; null when it is absent or disabled */
	private function announcedEntries() : ?array {
		$path = __CA_APP_DIR__.'/plugins/entrees';
		if (!file_exists($path.'/lib/Entrees.php') || !file_exists($path.'/entreesPlugin.php')) { return null; }
		require_once($path.'/entreesPlugin.php');
		require_once($path.'/lib/Entrees.php');
		$settings = entreesPlugin::settings($path);
		if (empty($settings['enabled']) || !method_exists('Entrees', 'announced')) { return null; }
		return (new Entrees($settings))->announced();
	}
	# -------------------------------------------------------
	/** Day "Ymd" from "31/12/2027" or "2027-12-31"; 0 when it is not a date */
	private static function parseDay(string $text) : int {
		$text = trim($text);
		if (preg_match('!^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$!', $text, $m)) { [$d, $mo, $y] = [(int)$m[1], (int)$m[2], (int)$m[3]]; }
		elseif (preg_match('!^(\d{4})-(\d{1,2})-(\d{1,2})$!', $text, $m)) { [$y, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]]; }
		else { return 0; }
		return checkdate($mo, $d, $y) ? ($y * 10000 + $mo * 100 + $d) : 0;
	}
	# -------------------------------------------------------
	public function Forecast() {
		if (!$this->allowed('can_view_occupation')) { return; }
		$typed = (string)$this->request->getParameter('date', pString);
		$today = (int)date('Ymd');
		$day = self::parseDay($typed);
		$refused = ($typed !== '') && (!$day || ($day < $today));
		$entries = $this->announcedEntries();
		// latest planned date among the entries announced: the date at which everything announced is counted
		$horizon = 0;
		foreach (($entries ?? []) as $entry) { $horizon = max($horizon, (int)$entry['planned']); }
		if ($horizon < $today) { $horizon = 0; }
		// without a date asked for, the screen opens at the last entry announced, or forecast_days ahead when nothing is announced
		if (!$day || ($day < $today)) { $day = $horizon ?: (int)date('Ymd', time() + ((int)$this->settings['forecast_days'] * 86400)); }
		$forecast = $this->engine->forecast($day, $entries ?? []);
		$this->view->setVar('horizon', $horizon);
		// the totals count every entry; a list only names the records the user may read
		$readable = function(array $rows) : array {
			$out = [];
			foreach ($rows as $row) {
				$t_record = Datamodel::getInstance($row['table'], false);
				if ($t_record && $t_record->load($row['id']) && $t_record->isReadable($this->request)) { $out[] = $row; }
			}
			return $out;
		};
		foreach (['counted', 'unplaced', 'unquantified', 'other_unit', 'later', 'exits'] as $key) { $forecast[$key.'_total'] = sizeof($forecast[$key]); $forecast[$key] = $readable($forecast[$key]); }
		$this->view->setVar('engine', $this->engine);
		$this->view->setVar('forecast', $forecast);
		$this->view->setVar('day', $day);
		$this->view->setVar('refused', $refused);
		$this->view->setVar('has_entries', $entries !== null);
		$this->view->setVar('last_full_run', $this->engine->lastFullRun());
		$this->render('forecast_html.php');
	}
	# -------------------------------------------------------
	public function Unmeasured() {
		if (!$this->allowed('can_view_occupation')) { return; }
		$id = (int)$this->request->getParameter('id', pInteger);
		$nodes = $this->engine->tree();
		if (!isset($nodes[$id])) {
			$this->notify(IdC::_t('Unknown storage location.'), true);
			$this->response->setRedirect(caNavUrl($this->request, 'occupation', 'Occupation', 'Index'));
			return;
		}
		$rows = [];
		foreach ($this->engine->unmeasured($nodes, $id) as $row) {
			// a record the user may not read is counted, not shown
			$t_object = new ca_objects($row['object_id']);
			if (!$t_object->getPrimaryKey() || !$t_object->isReadable($this->request)) { continue; }
			$row['location'] = Occupation::path($nodes, $row['location_id']);
			$rows[] = $row;
		}
		$this->view->setVar('node', $nodes[$id]);
		$this->view->setVar('path', Occupation::path($nodes, $id));
		$this->view->setVar('rows', $rows);
		$this->render('unmeasured_html.php');
	}
	# -------------------------------------------------------
	public function Recompute() {
		if (!$this->allowed('can_recompute_occupation')) { return; }
		if ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !caValidateCSRFToken($this->request)) { throw new ApplicationException(_t('Access denied'), 403); }
		$count = $this->engine->runAll();
		$this->notify(IdC::_t('Occupation computed for %1 storage location(s).', $count));
		$this->response->setRedirect(caNavUrl($this->request, 'occupation', 'Occupation', 'Index'));
	}
	# -------------------------------------------------------
	/** Left column of the screen: the picture of the plugin */
	public function Info($pa_parameters) {
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
}
