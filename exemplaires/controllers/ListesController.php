<?php
/**
 * ToCopies  (GET)  new set made of the copies of the records of a set
 * ToRecords (GET)  new set made of the records of the copies of a set
 * The set given is left as it is. The user is sent to the new set.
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
