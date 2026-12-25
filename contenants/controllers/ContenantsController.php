<?php
/**
 * Index (GET)    creation of containers in series, and the series already asked for
 * Create (POST)  creates a series
 * Ranger (GET)   an object, or the objects of a set, to put into a container
 * Attach (POST)  puts them into the chosen container
 * Contenu (GET)  what a container holds
 * Detach (POST)  takes a record out of a container
 * Info           left column
 */
require_once(__CA_APP_DIR__.'/plugins/contenants/lib/Contenants.php');

class ContenantsController extends ActionController {
	# -------------------------------------------------------
	// State-changing actions: POST with the session security token only (idc_hosting CA-19)
	const POST_ONLY_ACTIONS = ['Create', 'Attach', 'Detach'];
	/** @var array */
	protected $settings;
	/** @var Contenants */
	protected $engine;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/contenants';
		$this->settings = contenantsPlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('contenants is not enabled'), 404); }
		if (!$this->request->isLoggedIn() || (!$this->can('create') && !$this->can('fill'))) { throw new ApplicationException(_t('Access denied'), 403); }
		contenantsPlugin::loadTranslations($plugin_path);
		if (!Contenants::installed()) { Contenants::install(); }
		$this->engine = new Contenants($this->settings);
	}
	# -------------------------------------------------------
	private function can(string $what) : bool {
		return (bool)$this->request->user->canDoAction($what === 'create' ? 'can_create_contenants' : 'can_fill_contenants');
	}
	# -------------------------------------------------------
	/** Message shown at the top of the next screen */
	private function notify(string $message, bool $error=false) : void {
		(new NotificationManager($this->request))->addNotification($message, $error ? __NOTIFICATION_TYPE_ERROR__ : __NOTIFICATION_TYPE_INFO__);
	}
	# -------------------------------------------------------
	/** Works through the queue once the response has been sent: the content follows within seconds */
	private function later() : void {
		$engine = $this->engine; $limit = max(1, (int)$this->settings['queue_after_save']);
		register_shutdown_function(static function() use ($engine, $limit) {
			try {
				if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
				ignore_user_abort(true);
				$engine->runQueue($limit);
			} catch (Throwable $e) {
				caLogEvent('ERR', 'contenants: '.$e->getMessage(), 'ContenantsController::later');
			}
		});
	}
	# -------------------------------------------------------
	private function need(string $what) : void {
		if (!$this->can($what)) { throw new ApplicationException(_t('Access denied'), 403); }
	}
	# -------------------------------------------------------
	/** A writing action runs on POST, with the security token of the session; checked here too, so that the plugin does not depend on the dispatcher of the fork */
	private function requirePost() : void {
		if ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !caValidateCSRFToken($this->request)) {
			throw new ApplicationException(_t('Access denied'), 403);
		}
	}
	# -------------------------------------------------------
	/** Object the user may read, or null */
	private function object(int $id, bool $for_write=false) : ?ca_objects {
		$t_object = new ca_objects($id);
		if (!$id || !$t_object->getPrimaryKey() || $t_object->get('deleted')) { return null; }
		if (!$t_object->isReadable($this->request) || ($for_write && !$t_object->isSaveable($this->request))) { return null; }
		return $t_object;
	}
	# -------------------------------------------------------
	/** The record a series is created from, read from the request: [table, id, label, url] or null */
	private function context() : ?array {
		$table = (string)$this->request->getParameter('context_table', pString);
		$id = (int)$this->request->getParameter('context_id', pInteger);
		if (!$id || !in_array($table, ['ca_collections', 'ca_objects'], true)) { return null; }
		$t_record = Datamodel::getInstance($table, false);
		if (!$t_record || !$t_record->load($id) || $t_record->get('deleted') || !$t_record->isReadable($this->request) || !$this->engine->isContext($t_record)) { return null; }
		return ['table' => $table, 'id' => $id, 'label' => trim((string)$t_record->getLabelForDisplay().' ('.(string)$t_record->get("{$table}.idno").')'), 'url' => caEditorUrl($this->request, $table, $id)];
	}
	# -------------------------------------------------------
	private function typeNames() : array {
		$names = [];
		$t_item = new ca_list_items();
		foreach ($this->engine->containerTypeIds() as $code => $item_id) {
			$names[$code] = $t_item->load($item_id) ? (string)$t_item->getLabelForDisplay() : $code;
		}
		return $names;
	}
	# -------------------------------------------------------
	public function Index() {
		$this->need('create');
		$this->view->setVar('context', $this->context());
		$this->view->setVar('types', $this->typeNames());
		$this->view->setVar('spine_types', $this->settings['spine_types']);
		$this->view->setVar('locations', $this->engine->locations());
		$this->view->setVar('settings', $this->settings);
		$this->view->setVar('jobs', $this->engine->jobs(8));
		$this->view->setVar('engine', $this->engine);
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	public function Create() {
		$this->need('create');
		$this->requirePost();
		$in = [];
		foreach (['type', 'prefix', 'height', 'width', 'depth', 'spine', 'context_table'] as $key) { $in[$key] = (string)$this->request->getParameter($key, pString); }
		foreach (['start', 'quantity', 'location_id', 'context_id'] as $key) { $in[$key] = (int)$this->request->getParameter($key, pInteger); }
		$check = $this->engine->checkSeries($in);
		$back = ['context_table' => $in['context_table'], 'context_id' => $in['context_id']];
		if (isset($check['error'])) {
			$this->notify(IdC::_t('Nothing was created: %1', IdC::_t($check['error'], $check['arg'] ?? '')), true);
		} else {
			$params = $check['params'];
			$job_id = $this->engine->addJob($params, (int)$this->request->getUserID());
			// the first ones are created while the user waits, the rest by the background task
			$created = $this->engine->runJobs(max(1, (int)$this->settings['series_immediate']), $job_id);
			$left = (int)$params['quantity'] - $created;
			$this->notify(($left > 0) ? IdC::_t('%1 container(s) created, %2 more are being created in the background.', $created, $left) : IdC::_t('%1 container(s) created.', $created));
			$back = ['context_table' => $params['context_table'], 'context_id' => $params['context_id']];
		}
		$this->response->setRedirect(caNavUrl($this->request, 'contenants', 'Contenants', 'Index', array_filter($back)));
	}
	# -------------------------------------------------------
	/** Ids of the records to put away, read from the request: one object, or the objects of a set */
	private function recordsToPutAway() : array {
		$records = ['ids' => [], 'rows' => [], 'set' => null, 'back' => null, 'context' => null];
		if ($set_id = (int)$this->request->getParameter('set', pInteger)) {
			$t_set = new ca_sets($set_id);
			if ($t_set->getPrimaryKey() && !$t_set->get('deleted') && ((int)$t_set->get('table_num') === (int)Datamodel::getTableNum('ca_objects')) && $t_set->haveAccessToSet($this->request->getUserID(), __CA_SET_READ_ACCESS__)) {
				$records['set'] = ['id' => $set_id, 'label' => (string)$t_set->getLabelForDisplay()];
				$records['back'] = caEditorUrl($this->request, 'ca_sets', $set_id);
				foreach (array_keys($t_set->getItemRowIDs() ?: []) as $id) { if ($t_object = $this->object((int)$id, true)) { $records['ids'][] = (int)$id; $records['rows'][] = $t_object; } }
			}
		} elseif ($t_object = $this->object((int)$this->request->getParameter('id', pInteger), true)) {
			$records['ids'][] = (int)$t_object->getPrimaryKey(); $records['rows'][] = $t_object;
			$records['back'] = caEditorUrl($this->request, 'ca_objects', (int)$t_object->getPrimaryKey());
			// containers created for the operation of the object are offered first
			$collection_ids = $t_object->get('ca_collections.collection_id', ['returnAsArray' => true]);
			if (is_array($collection_ids) && sizeof($collection_ids)) { $records['context'] = ['ca_collections', (int)reset($collection_ids)]; }
			elseif ($parent_id = (int)$t_object->get('parent_id')) { $records['context'] = ['ca_objects', $parent_id]; }
		}
		return $records;
	}
	# -------------------------------------------------------
	public function Ranger() {
		$this->need('fill');
		$records = $this->recordsToPutAway();
		if (!sizeof($records['ids'])) { throw new ApplicationException(IdC::_t('Unknown record.'), 404); }
		$search = trim((string)$this->request->getParameter('q', pString));
		$this->view->setVar('records', $records);
		$this->view->setVar('search', $search);
		$this->view->setVar('containers', $this->engine->findContainers($search, 30, $records['context'][0] ?? null, (int)($records['context'][1] ?? 0)));
		$this->view->setVar('types', $this->typeNames());
		$this->view->setVar('type_ids', $this->engine->containerTypeIds());
		$this->view->setVar('engine', $this->engine);
		$this->view->setVar('can_create', $this->can('create'));
		$this->render('ranger_html.php');
	}
	# -------------------------------------------------------
	public function Attach() {
		$this->need('fill');
		$this->requirePost();
		$records = $this->recordsToPutAway();
		if (!sizeof($records['ids'])) { throw new ApplicationException(IdC::_t('Unknown record.'), 404); }
		$back = $records['set'] ? ['set' => $records['set']['id']] : ['id' => $records['ids'][0]];
		$t_container = $this->object((int)$this->request->getParameter('container_id', pInteger), true);
		if (!$t_container || !$this->engine->isContainerType((int)$t_container->get('type_id'))) {
			$this->notify(IdC::_t('Choose a container.'), true);
		} else {
			$result = $this->engine->attach($records['ids'], (int)$t_container->getPrimaryKey());
			if ($result['added']) { $this->later(); }
			$parts = [IdC::_t('%1 record(s) put into %2.', $result['added'], (string)$t_container->get('ca_objects.idno'))];
			if ($result['already']) { $parts[] = IdC::_t('%1 was already there.', $result['already']); }
			if ($result['refused']) { $parts[] = IdC::_t('A container cannot be put into itself or into what it holds.'); }
			if (sizeof($result['errors'])) { $parts[] = join(' ; ', array_unique($result['errors'])); }
			$this->notify(join(' ', $parts));
		}
		$this->response->setRedirect(caNavUrl($this->request, 'contenants', 'Contenants', 'Ranger', $back));
	}
	# -------------------------------------------------------
	public function Contenu() {
		$t_container = $this->object((int)$this->request->getParameter('id', pInteger));
		if (!$t_container || !$this->engine->isContainerType((int)$t_container->get('type_id'))) { throw new ApplicationException(IdC::_t('Unknown record.'), 404); }
		$id = (int)$t_container->getPrimaryKey();
		$rows = [];
		foreach ($this->engine->contents($id) as $row) {
			$location = $this->engine->currentLocation((int)$row['object_id']);
			$row['location'] = $location ? $this->engine->locationPath($location['location_id']) : '';
			$row['inherited'] = $location && ($location['source_info'] === 'contenants:'.$id);
			$rows[] = $row;
		}
		$location = $this->engine->currentLocation($id);
		$this->view->setVar('container', $t_container);
		$this->view->setVar('container_location', $location ? $this->engine->locationPath($location['location_id']) : '');
		$this->view->setVar('queued', $this->engine->isQueued($id));
		$this->view->setVar('rows', $rows);
		$this->view->setVar('can_fill', $this->can('fill') && $t_container->isSaveable($this->request));
		$this->render('contenu_html.php');
	}
	# -------------------------------------------------------
	public function Detach() {
		$this->need('fill');
		$this->requirePost();
		$t_container = $this->object((int)$this->request->getParameter('id', pInteger), true);
		$t_object = $this->object((int)$this->request->getParameter('object_id', pInteger), true);
		if (!$t_container || !$t_object) { throw new ApplicationException(IdC::_t('Unknown record.'), 404); }
		if ($this->engine->detach((int)$t_object->getPrimaryKey(), (int)$t_container->getPrimaryKey())) {
			$this->notify(IdC::_t('Taken out of the container.'));
		}
		$this->response->setRedirect(caNavUrl($this->request, 'contenants', 'Contenants', 'Contenu', ['id' => (int)$t_container->getPrimaryKey()]));
	}
	# -------------------------------------------------------
	public function Info($pa_parameters) {
		$this->view->setVar('count', $this->engine->countContainers());
		$this->view->setVar('can_create', $this->can('create'));
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
}
