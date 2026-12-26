<?php
/**
 * Index (GET)        every storage location with its rate, and the saturated ones first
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
}
