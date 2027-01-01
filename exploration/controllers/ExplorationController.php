<?php
/**
 * exploration: page of the plans, detail of a room, list of the objects of a room opened in the search.
 */
require_once(__CA_APP_DIR__.'/plugins/exploration/explorationPlugin.php');
require_once(__CA_APP_DIR__.'/plugins/exploration/lib/Exploration.php');
require_once(__CA_APP_DIR__.'/plugins/exploration/lib/ExplorationView.php');

class ExplorationController extends ActionController {
	# -------------------------------------------------------
	/** @var array */
	protected $settings;
	/** @var Exploration */
	protected $engine;
	/** @var array */
	protected $layers = [];
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/exploration';
		$this->settings = explorationPlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('exploration is not enabled'), 404); }
		if (!$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_use_exploration')) { throw new ApplicationException(_t('Access denied'), 403); }
		explorationPlugin::loadTranslations($plugin_path);
		$this->engine = new Exploration($this->settings);
		$this->layers = $this->engine->layers($this->request->getBaseUrlPath());
	}
	# -------------------------------------------------------
	public function Index() {
		$this->view->setVar('settings', $this->settings);
		$this->view->setVar('engine', $this->engine);
		$this->view->setVar('room', (int)$this->request->getParameter('room', pInteger));
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	/** The room asked for, or null after a 404 */
	private function currentRoom() : ?array {
		$id = (int)$this->request->getParameter('id', pInteger);
		$rooms = $this->engine->rooms($this->layers);
		return $rooms[$id] ?? null;
	}
	# -------------------------------------------------------
	/** Detail of a room, as JSON: objects to watch, thumbnails, addresses */
	public function Room() {
		$this->response->setContentType('application/json');
		if (!($room = $this->currentRoom())) { $this->response->setHTTPResponseCode(404, 'Not found'); $this->response->addContent(json_encode(['error' => 'not found'])); return; }
		$ids = $this->engine->objectsByRoom($this->layers)[$room['id']] ?? [];
		$watched = $this->engine->watched($ids);
		$out = ['id' => $room['id'], 'count' => sizeof($ids), 'watched' => [], 'watched_more' => 0, 'thumbs' => [], 'without_image' => 0,
			'list_url' => caNavUrl($this->request, 'exploration', 'Exploration', 'Objects', ['id' => $room['id']]),
			'record_url' => caEditorUrl($this->request, 'ca_storage_locations', $room['id'])];

		// objects to watch: the first fifty the user may read
		$n = 0;
		foreach(array_keys($watched) as $object_id) {
			if ($n >= 50) { $out['watched_more']++; continue; }
			$t_object = new ca_objects($object_id);
			if (!$t_object->getPrimaryKey() || !$t_object->isReadable($this->request)) { continue; }
			$out['watched'][] = ['id' => $object_id, 'label' => trim((string)$t_object->get('ca_objects.idno').' '.(string)$t_object->get('ca_objects.preferred_labels.name')),
				'url' => caEditorUrl($this->request, 'ca_objects', $object_id), 'reasons' => array_values(array_unique($watched[$object_id]))];
			$n++;
		}
		// thumbnails: objects with a primary image, as many as the setting says
		if (sizeof($ids) && ($limit = (int)$this->settings['thumbnails'])) {
			$o_db = new Db(); $with = [];
			foreach(array_chunk($ids, 5000) as $chunk) {
				$qr = $o_db->query("SELECT DISTINCT x.object_id FROM ca_objects_x_object_representations x INNER JOIN ca_object_representations r ON r.representation_id = x.representation_id AND r.deleted = 0 WHERE x.is_primary = 1 AND x.object_id IN (?) ORDER BY x.object_id", [$chunk]);
				foreach($qr->getAllFieldValues('object_id') ?: [] as $object_id) { $with[] = (int)$object_id; }
			}
			$out['without_image'] = sizeof($ids) - sizeof($with);
			foreach($with as $object_id) {
				if (sizeof($out['thumbs']) >= $limit) { break; }
				$t_object = new ca_objects($object_id);
				if (!$t_object->getPrimaryKey() || !$t_object->isReadable($this->request)) { continue; }
				$src = (string)$t_object->get('ca_object_representations.media.icon.url', ['filterNonPrimaryRepresentations' => true]);
				if (!strlen($src)) { continue; }
				$out['thumbs'][] = ['id' => $object_id, 'src' => $src, 'url' => caEditorUrl($this->request, 'ca_objects', $object_id),
					'label' => trim((string)$t_object->get('ca_objects.idno').' '.(string)$t_object->get('ca_objects.preferred_labels.name'))];
			}
		} else {
			$out['without_image'] = sizeof($ids);
		}
		$this->response->addContent(json_encode($out, JSON_UNESCAPED_UNICODE));
	}
	# -------------------------------------------------------
	/**
	 * The objects of a room, opened in the search of objects. The list goes through a set of the user, one per
	 * room, brought up to date at each call: the search then shows exactly the objects counted on the plan.
	 */
	public function Objects() {
		$back = fn() => $this->response->setRedirect(caNavUrl($this->request, 'exploration', 'Exploration', 'Index'));
		if (!($room = $this->currentRoom())) { $back(); return; }
		$ids = $this->engine->objectsByRoom($this->layers)[$room['id']] ?? [];
		if (!sizeof($ids)) { $this->notification->addNotification(IdC::_t('No object in this room.'), __NOTIFICATION_TYPE_INFO__); $back(); return; }
		$user_id = (int)$this->request->getUserID();
		$code = 'exploration_'.$user_id.'_'.(int)$room['id'];
		$t_set = new ca_sets();
		if ($t_set->load(['set_code' => $code])) {
			if ((int)$t_set->get('user_id') !== $user_id) { $back(); return; }
			if (sizeof($old = array_keys($t_set->getItemRowIDs() ?: []))) { $t_set->removeItems($old, $user_id); }
		} else {
			$t_set = new ca_sets();
			$t_list = new ca_lists();
			$types = $t_list->getItemsForList('set_types', ['idsOnly' => true]);
			$t_set->set(['table_num' => Datamodel::getTableNum('ca_objects'), 'type_id' => is_array($types) ? reset($types) : null, 'user_id' => $user_id, 'access' => 0, 'status' => 0, 'set_code' => $code]);
			$t_set->insert();
			if (!$t_set->numErrors()) { $t_set->addLabel(['name' => mb_substr(IdC::_t('Room: %1', $room['name']), 0, 255)], ca_locales::getDefaultCataloguingLocaleID(), null, true); }
		}
		if (!$t_set->numErrors()) { $t_set->addItems($ids, ['user_id' => $user_id]); }
		if ($t_set->numErrors()) {
			$this->notification->addNotification(IdC::_t('The list could not be prepared: %1', join('; ', $t_set->getErrors())), __NOTIFICATION_TYPE_ERROR__);
			$back(); return;
		}
		$this->response->setRedirect(caNavUrl($this->request, 'find', 'SearchObjects', 'Index', ['search' => 'set:"'.$code.'"']));
	}
	# -------------------------------------------------------
}
