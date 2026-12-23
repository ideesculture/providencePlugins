<?php
/**
 * Choose (GET)     the records a set can be poured into
 * Rooms (GET)      the records of the set, each with the part it goes to
 * Apply (POST)     creates the relationships
 */
class DispatchController extends ActionController {
	# -------------------------------------------------------
	// State-changing actions: POST with the session security token only (idc_hosting CA-19)
	const POST_ONLY_ACTIONS = ['Apply'];
	/** @var array definition of the target named by the request */
	protected $target;
	/** @var string */
	protected $target_code;
	/** @var ca_sets */
	protected $set;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/setDispatch';
		$settings = setDispatchPlugin::settings($plugin_path);
		if (!$settings['enabled']) { throw new ApplicationException(_t('setDispatch is not enabled'), 404); }
		if (!$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_dispatch_sets')) { throw new ApplicationException(_t('Access denied'), 403); }
		setDispatchPlugin::loadTranslations($plugin_path);
		$this->target_code = (string)$this->request->getParameter('target', pString);
		$this->target = $settings['targets'][$this->target_code] ?? null;
		$this->set = new ca_sets((int)$this->request->getParameter('set_id', pInteger));
		if (!$this->target || !$this->set->getPrimaryKey() || !$this->set->haveAccessToSet((int)$this->request->getUserID(), __CA_SET_READ_ACCESS__)
			|| (Datamodel::getTableName((int)$this->set->get('table_num')) !== (string)($this->target['set_table'] ?? ''))) {
			throw new ApplicationException(_t('Access denied'), 403);
		}
	}
	# -------------------------------------------------------
	private function codes(string $key) : array {
		return array_values(array_filter((array)($this->target[$key] ?? []), 'strlen'));
	}
	# -------------------------------------------------------
	private function typeIDs(BaseModel $t_instance, array $codes) : array {
		return array_values(array_filter(array_map(fn($code) => (int)$t_instance->getTypeIDForCode($code), $codes)));
	}
	# -------------------------------------------------------
	/** The record the set is poured into, when the user may edit it */
	private function record() : ?BaseModel {
		$t_record = Datamodel::getInstance((string)$this->target['table'], false);
		if (!$t_record || !$t_record->load((int)$this->request->getParameter('record_id', pInteger)) || $t_record->get('deleted')) { return null; }
		// types are named and none exists any more (withdrawn from this installation): nothing to pour into
		if (sizeof($this->codes('types')) && !in_array((int)$t_record->get('type_id'), $this->typeIDs($t_record, $this->codes('types')), true)) { return null; }
		if (method_exists($t_record, 'isSaveable') && !$t_record->isSaveable($this->request)) { return null; }
		return $t_record;
	}
	# -------------------------------------------------------
	/** Parts of a record: [id => name], the record itself first */
	private function parts(BaseModel $t_record) : array {
		$table = $t_record->tableName(); $pk = $t_record->primaryKey();
		$parts = [(int)$t_record->getPrimaryKey() => (string)$t_record->get($table.'.preferred_labels')];
		if (!sizeof($types = $this->typeIDs($t_record, $this->codes('part_types')))) { return $parts; }
		$qr = call_user_func([$table, 'find'], ['parent_id' => (int)$t_record->getPrimaryKey(), 'deleted' => 0, 'type_id' => ['IN', $types]], ['returnAs' => 'searchResult', 'sort' => $table.'.idno']);
		while($qr && $qr->nextHit()) { $parts[(int)$qr->get($table.'.'.$pk)] = (string)$qr->get($table.'.preferred_labels'); }
		return $parts;
	}
	# -------------------------------------------------------
	/**
	 * A writing action runs on POST, with the security token of the session. The dispatcher of the
	 * IdéesCulture fork already refuses anything else (POST_ONLY_ACTIONS); checked here too, so that the
	 * plugin does not depend on it.
	 */
	private function requirePost() : void {
		if ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !caValidateCSRFToken($this->request)) {
			throw new ApplicationException(_t('Access denied'), 403);
		}
	}
	# -------------------------------------------------------
	/** Left column: what the dispatch does and does not do */
	public function Info($pa_parameters) {
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
	public function Choose() {
		$t_instance = Datamodel::getInstance((string)$this->target['table'], true);
		$table = $t_instance->tableName(); $pk = $t_instance->primaryKey();
		$criteria = ['deleted' => 0];
		if (sizeof($this->codes('types'))) { $criteria['type_id'] = ['IN', sizeof($types = $this->typeIDs($t_instance, $this->codes('types'))) ? $types : [0]]; }
		$qr = call_user_func([$table, 'find'], $criteria, ['returnAs' => 'searchResult', 'sort' => $table.'.'.$pk, 'sortDirection' => 'desc', 'limit' => 200]);
		$records = [];
		// only what the user may read: type access, and item access when the installation checks it
		$item_level = (bool)$this->request->config->get('perform_item_level_access_checking') && method_exists($t_instance, 'checkACLAccessForUser');
		while($qr && $qr->nextHit() && (sizeof($records) < 200)) {
			if (method_exists($this->request->user, 'getTypeAccessLevel') && ((int)$this->request->user->getTypeAccessLevel($table, (int)$qr->get($table.'.type_id')) < __CA_BUNDLE_ACCESS_READONLY__)) { continue; }
			if ($item_level) {
				$t_one = Datamodel::getInstance($table, false);
				if (!$t_one->load((int)$qr->get($table.'.'.$pk)) || ((int)$t_one->checkACLAccessForUser($this->request->user) < __CA_ACL_READONLY_ACCESS__)) { continue; }
			}
			$records[(int)$qr->get($table.'.'.$pk)] = ['idno' => (string)$qr->get($table.'.idno'), 'label' => (string)$qr->get($table.'.preferred_labels')];
		}
		$this->view->setVar('records', $records);
		$this->view->setVar('set', $this->set);
		$this->view->setVar('target', $this->target);
		$this->view->setVar('target_code', $this->target_code);
		$this->view->setVar('count', sizeof($this->set->getItemRowIDs() ?: []));
		$this->render('choose_html.php');
	}
	# -------------------------------------------------------
	public function Rooms() {
		if (!($t_record = $this->record())) { throw new ApplicationException(_t('Access denied'), 403); }
		$parts = $this->parts($t_record);
		$set_table = (string)$this->target['set_table'];
		$t_item = Datamodel::getInstance($set_table, true);
		$ids = array_keys($this->set->getItemRowIDs() ?: []);
		// where each record of the set already stands in this record or its parts
		$already = [];
		$relation = (string)$t_item->getRelationshipTableName($t_record->tableName());
		if ($relation && sizeof($ids)) {
			$o_db = new Db();
			$qr = $o_db->query("SELECT ".$t_item->primaryKey()." AS item_id, ".$t_record->primaryKey()." AS part_id FROM $relation WHERE ".$t_item->primaryKey()." IN (?) AND ".$t_record->primaryKey()." IN (?)", [$ids, array_keys($parts)]);
			while($qr->nextRow()) { $already[(int)$qr->get('item_id')][] = (int)$qr->get('part_id'); }
		}
		$items = [];
		if (sizeof($ids)) {
			$qr = caMakeSearchResult($set_table, $ids);
			while($qr && $qr->nextHit()) {
				$id = (int)$qr->get($set_table.'.'.$t_item->primaryKey());
				$items[$id] = ['idno' => (string)$qr->get($set_table.'.idno'), 'label' => (string)$qr->get($set_table.'.preferred_labels'), 'already' => $already[$id] ?? []];
			}
		}
		$this->view->setVar('items', $items);
		$this->view->setVar('parts', $parts);
		$this->view->setVar('record', $t_record);
		$this->view->setVar('set', $this->set);
		$this->view->setVar('target', $this->target);
		$this->view->setVar('target_code', $this->target_code);
		$this->render('rooms_html.php');
	}
	# -------------------------------------------------------
	public function Apply() {
		$this->requirePost();
		if (!($t_record = $this->record())) { throw new ApplicationException(_t('Access denied'), 403); }
		$parts = $this->parts($t_record);
		$set_table = (string)$this->target['set_table'];
		$allowed = array_flip(array_keys($this->set->getItemRowIDs() ?: []));
		$chosen = $this->request->getParameter('part', pArray) ?: [];
		$created = 0; $kept = 0; $skipped = 0; $errors = [];
		foreach($chosen as $item_id => $part_id) {
			$item_id = (int)$item_id; $part_id = (int)$part_id;
			if (!$part_id) { $skipped++; continue; }
			if (!isset($allowed[$item_id]) || !isset($parts[$part_id])) { continue; }
			$t_item = Datamodel::getInstance($set_table, false);
			if (!$t_item->load($item_id) || (method_exists($t_item, 'isSaveable') && !$t_item->isSaveable($this->request))) { $errors[] = (string)$item_id; continue; }
			if ($t_item->relationshipExists($t_record->tableName(), $part_id, (string)$this->target['relation'])) { $kept++; continue; }
			$t_item->addRelationship($t_record->tableName(), $part_id, (string)$this->target['relation']);
			if ($t_item->numErrors()) { $errors[] = (string)$t_item->get($set_table.'.idno').' : '.join('; ', $t_item->getErrors()); continue; }
			$created++;
		}
		$message = IdC::_t('%1 record(s) linked, %2 already in place, %3 left out.', $created, $kept, $skipped);
		if (sizeof($errors)) { $message .= ' '.IdC::_t('Not linked: %1', join(', ', array_slice($errors, 0, 10))); }
		$this->notification->addNotification($message, sizeof($errors) ? __NOTIFICATION_TYPE_WARNING__ : __NOTIFICATION_TYPE_INFO__);
		$this->response->setRedirect(caEditorUrl($this->request, $t_record->tableName(), $t_record->getPrimaryKey()));
	}
	# -------------------------------------------------------
}
