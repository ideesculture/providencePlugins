<?php
/**
 * ToCopies  (GET)  new set made of the copies of the records of a set
 * ToRecords (GET)  new set made of the records of the copies of a set
 * The set given is left as it is. The user is sent to the new set.
 * Batch     (GET, POST)  call number, availability, condition and location of the copies of a set
 */
class ListesController extends ActionController {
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
	public function ToCopies() { $this->_convert(true); }
	public function ToRecords() { $this->_convert(false); }
	# -------------------------------------------------------
	/** The set asked for when the user may use it, null (and a redirection) otherwise */
	private function _set() : ?ca_sets {
		$t_set = new ca_sets($this->request->getParameter('id', pInteger));
		if ($this->request->isLoggedIn() && $this->request->user->canDoAction('can_use_exemplaires_tools') && $t_set->getPrimaryKey()
			&& ((int)$t_set->get('table_num') === (int)Datamodel::getTableNum('ca_objects')) && $t_set->haveAccessToSet($this->request->getUserID(), __CA_SET_READ_ACCESS__)) { return $t_set; }
		$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
		return null;
	}
	# -------------------------------------------------------
	/** Ids of the copies of the set */
	private function _copiesOfSet(ca_sets $t_set) : array {
		$row_ids = array_keys($t_set->getItemRowIDs() ?: []);
		if (!sizeof($row_ids) || !($type_id = exemplairesPlugin::typeID($this->settings['copy_type']))) { return []; }
		$o_db = new Db(); $ids = [];
		$qr = $o_db->query("SELECT object_id FROM ca_objects WHERE object_id IN (?) AND type_id = ? AND deleted = 0 ORDER BY idno_sort, object_id", [$row_ids, $type_id]);
		while($qr->nextRow()) { $ids[] = (int)$qr->get('object_id'); }
		return $ids;
	}
	# -------------------------------------------------------
	/**
	 * Batch (GET)   form: call number, availability, condition, location for the copies of a set
	 * Batch (POST)  applies what was filled to every copy of the set the user may edit; an empty field changes nothing
	 */
	public function Batch() {
		if (!($t_set = $this->_set())) { return; }
		$copy_ids = $this->_copiesOfSet($t_set);
		$fields = ['call_number' => $this->settings['call_number_element'], 'availability' => $this->settings['availability_element'], 'condition' => $this->settings['condition_element']];
		$fields = array_filter($fields, fn($code) => ($code !== '') && ca_metadata_elements::getElementID($code));
		$report = null;
		if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
			if (!caValidateCSRFToken($this->request, null, ['notifications' => $this->notification])) { $this->response->setRedirect(caNavUrl($this->request, 'exemplaires', 'Listes', 'Batch', ['id' => (int)$t_set->getPrimaryKey()])); return; }
			$values = [];
			foreach($fields as $key => $code) {
				$value = trim((string)$this->request->getParameter($key, pString));
				if ($value !== '') { $values[$code] = $value; }
			}
			$location_id = (int)$this->request->getParameter('location_id', pInteger);
			$t_location = $location_id ? new ca_storage_locations($location_id) : null;
			if ($t_location && (!$t_location->getPrimaryKey() || !$t_location->isReadable($this->request))) { $t_location = null; $location_id = 0; }
			$report = ['changed' => 0, 'refused' => 0, 'errors' => [], 'nothing' => (!sizeof($values) && !$location_id)];
			if (!$report['nothing']) {
				foreach($copy_ids as $id) {
					$t_object = new ca_objects($id);
					if (!$t_object->getPrimaryKey() || !$t_object->isSaveable($this->request)) { $report['refused']++; continue; }
					// every value of the field is replaced, should a copy carry several
					foreach($values as $code => $value) { $t_object->removeAttributes($code); $t_object->addAttribute([$code => $value], $code); }
					if (sizeof($values)) { $t_object->update(); }
					if (!$t_object->numErrors() && $location_id) {
						// the copy moves: its other locations are left, then the new one is linked
						$t_object->removeRelationships('ca_storage_locations', $this->settings['location_relationship_type']);
						$t_object->addRelationship('ca_storage_locations', $location_id, $this->settings['location_relationship_type']);
					}
					if ($t_object->numErrors()) { $report['errors'][] = ($t_object->get('ca_objects.idno') ?: '#'.$id).' : '.join('; ', $t_object->getErrors()); } else { $report['changed']++; }
				}
			}
		}
		$t_element = new ca_metadata_elements();
		$lists = [];
		foreach($fields as $key => $code) {
			$t_element->load(['element_code' => $code]);
			if ((int)$t_element->get('datatype') !== __CA_ATTRIBUTE_VALUE_LIST__) { continue; }
			$t_list = new ca_lists();
			$lists[$key] = [];
			foreach(($t_list->getItemsForList((int)$t_element->get('list_id'), ['extractValuesByUserLocale' => true, 'enabledOnly' => true]) ?: []) as $item) { $lists[$key][(string)$item['idno']] = (string)$item['name_singular']; }
		}
		$this->view->setVar('t_set', $t_set);
		$this->view->setVar('copies', sizeof($copy_ids));
		$this->view->setVar('fields', $fields);
		$this->view->setVar('lists', $lists);
		$this->view->setVar('report', $report);
		MetaTagManager::addLink('stylesheet', __CA_URL_ROOT__.'/app/plugins/exemplaires/assets/css/exemplaires.css', 'text/css');
		return $this->render('listes_batch_html.php');
	}
	# -------------------------------------------------------
	private function _convert(bool $to_copies) : void {
		$t_set = new ca_sets($this->request->getParameter('id', pInteger));
		$back = fn() => $this->response->setRedirect(caEditorUrl($this->request, 'ca_sets', (int)$t_set->getPrimaryKey()));
		if (!$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_use_exemplaires_tools') || !$t_set->getPrimaryKey()
			|| ((int)$t_set->get('table_num') !== (int)Datamodel::getTableNum('ca_objects')) || !$t_set->haveAccessToSet($this->request->getUserID(), __CA_SET_READ_ACCESS__)) {
			$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
			return;
		}
		$row_ids = array_keys($t_set->getItemRowIDs() ?: []);
		$copy_type_id = exemplairesPlugin::typeID($this->settings['copy_type']);
		$target_ids = [];
		if ($to_copies) {
			foreach(exemplairesPlugin::copiesOf($row_ids, $this->settings) as $copies) { foreach($copies as $id) { $target_ids[$id] = true; } }
		} elseif (sizeof($row_ids) && $copy_type_id) {
			$o_db = new Db();
			$qr = $o_db->query("SELECT DISTINCT p.object_id FROM ca_objects c INNER JOIN ca_objects p ON p.object_id = c.parent_id WHERE c.object_id IN (?) AND c.type_id = ? AND c.deleted = 0 AND p.deleted = 0 ORDER BY p.idno_sort, p.object_id", [$row_ids, $copy_type_id]);
			while($qr->nextRow()) { $target_ids[(int)$qr->get('object_id')] = true; }
		}
		if (!sizeof($target_ids)) {
			$this->notification->addNotification(IdC::_t('The set has no record of the expected types.'), __NOTIFICATION_TYPE_WARNING__);
			$back(); return;
		}
		$name = IdC::_t($to_copies ? 'Copies of: %1' : 'Records of: %1', (string)$t_set->get('ca_sets.preferred_labels.name'));
		$t_new = new ca_sets();
		$t_new->set(['table_num' => Datamodel::getTableNum('ca_objects'), 'type_id' => $t_set->get('type_id'), 'user_id' => $this->request->getUserID(), 'access' => 0, 'status' => 0,
			'set_code' => substr('ex_'.($to_copies ? 'c' : 'n').'_'.(int)$t_set->getPrimaryKey().'_'.date('Ymd_His'), 0, 100)]);
		$t_new->insert();
		if (!$t_new->numErrors()) { $t_new->addLabel(['name' => mb_substr($name, 0, 255)], ca_locales::getDefaultCataloguingLocaleID(), null, true); }
		if (!$t_new->numErrors()) { $t_new->addItems(array_keys($target_ids), ['user_id' => $this->request->getUserID()]); }
		if ($t_new->numErrors()) {
			$this->notification->addNotification(IdC::_t('The set could not be created: %1', join('; ', $t_new->getErrors())), __NOTIFICATION_TYPE_ERROR__);
			$back(); return;
		}
		$this->notification->addNotification(IdC::_t('Set created: %1 record(s).', sizeof($target_ids)), __NOTIFICATION_TYPE_INFO__);
		$this->response->setRedirect(caEditorUrl($this->request, 'ca_sets', (int)$t_new->getPrimaryKey()));
	}
	# -------------------------------------------------------
}
