<?php
/**
 * deleteGuard: records that must not be deleted while something depends on them (a loan that has left,
 * an object on such a loan or entered in the inventory register, a record whose copy is out).
 *
 * CollectiveAccess asks plugins nothing before a deletion: its DeleteItem hook is called once the record is
 * gone. The guard therefore stands in front of the "Delete" action of the editors: a guarded record sends
 * the user back to it with the reason, and nothing is deleted. The rules are read from the configuration.
 */
require_once(__CA_LIB_DIR__.'/Controller/AppController/AppControllerPlugin.php');

class deleteGuardPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Records that must not be deleted while something depends on them.');
		parent::__construct();
	}
	# -------------------------------------------------------
	/** Registered once the application controller exists, before the request is dispatched (see batchGuard) */
	public function hookAddDomainSecurityPolicy($pa_params=null) {
		static $registered = false;
		if (!$registered && (php_sapi_name() !== 'cli') && self::settings($this->ops_plugin_path)['enabled'] && class_exists('AppController', false) && AppController::instanceExists()) {
			$registered = true;
			AppController::getInstance()->registerPlugin(new deleteGuardDispatchPlugin());
		}
		// a hook that returns an empty value stops the chain: the plugins loaded after this one would never be called
		return is_array($pa_params) ? $pa_params : true;
	}
	# -------------------------------------------------------
	/** conf/local/deleteGuard.conf overrides, key by key, conf/deleteGuard.conf */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = null;
		if ($settings !== null) { return $settings; }
		$path = rtrim($plugin_path ?: __DIR__, '/');
		$base = Configuration::load($path.'/conf/deleteGuard.conf');
		$local = file_exists($path.'/conf/local/deleteGuard.conf') ? Configuration::load($path.'/conf/local/deleteGuard.conf') : null;
		$scalar = fn($key) => trim((string)(($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key)));
		$rules = null;
		try { if ($local && is_array($r = $local->getAssoc('rules'))) { $rules = $r; } } catch (Throwable $e) { $rules = null; }
		if (!is_array($rules)) { $rules = $base->getAssoc('rules'); }
		return $settings = [
			'enabled' => (bool)$scalar('enabled'), 'bypass_action' => $scalar('bypass_action'), 'announce_children' => (bool)$scalar('announce_children'),
			'rules' => is_array($rules) ? array_filter($rules, 'is_array') : []
		];
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('deleteGuard')) { IdC::registerFile('deleteGuard', $plugin_path.'/conf/deleteGuard_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Called while plugins load: no model may be used here */
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_delete_guarded_records' => [
				'label' => IdC::_t('Can delete guarded records'),
				'description' => IdC::_t('User can delete a record the deletion guard protects: a loan that has left, an object on such a loan or entered in the inventory register, a record whose copy is out.')
			]
		];
	}
	# -------------------------------------------------------
	/**
	 * Message of the first rule a record matches, null when it may be deleted.
	 * Public and static: other code (a batch deletion, a script) may ask the same question.
	 */
	public static function reason(BaseModel $t_record) : ?string {
		$table = $t_record->tableName(); $id = (int)$t_record->getPrimaryKey();
		if (!$id) { return null; }
		foreach(self::settings()['rules'] as $rule) {
			if ((string)($rule['table'] ?? '') !== $table) { continue; }
			try { if (self::matches($t_record, $rule)) { self::loadTranslations(__DIR__); return IdC::_t((string)($rule['message'] ?? '')); } }
			catch (Throwable $e) { continue; }	// a rule that cannot be evaluated never blocks
		}
		return null;
	}
	# -------------------------------------------------------
	/** Ids of the record and, on request, of every record filed under it */
	private static function ids(BaseModel $t_record, bool $with_children) : array {
		$ids = [(int)$t_record->getPrimaryKey()];
		if ($with_children && $t_record->isHierarchical() && is_array($children = $t_record->getHierarchyIDs($ids[0]))) { $ids = array_values(array_unique(array_merge($ids, array_map('intval', $children)))); }
		return $ids;
	}
	# -------------------------------------------------------
	private static function matches(BaseModel $t_record, array $rule) : bool {
		$table = $t_record->tableName(); $o_db = new Db();
		$values = array_values(array_filter(array_map('strval', (array)($rule['values'] ?? [])), 'strlen'));
		$ids = self::ids($t_record, !empty($rule['with_children']));
		if (!empty($rule['open_checkout'])) {
			$qr = $o_db->query("SELECT 1 FROM ca_object_checkouts WHERE object_id IN (?) AND checkout_date IS NOT NULL AND return_date IS NULL AND deleted = 0 LIMIT 1", [$ids]);
			return (bool)$qr->nextRow();
		}
		if (is_array($rows = ($rule['rows'] ?? null))) {
			$other = (string)($rows['table'] ?? ''); $key = (string)($rows['key'] ?? ''); $where = trim((string)($rows['where'] ?? ''));
			if (!preg_match('/^[a-z][a-z0-9_]*$/', $other) || !preg_match('/^[a-z][a-z0-9_]*$/', $key)) { return false; }
			if (($where !== '') && !preg_match("/^[a-z][a-z0-9_]* = '[A-Za-z0-9_]*'$/", $where)) { return false; }
			if (!in_array($other, $o_db->getTables(), true)) { return false; }
			$qr = $o_db->query("SELECT 1 FROM {$other} WHERE {$key} IN (?)".(($where !== '') ? " AND {$where}" : '')." LIMIT 1", [$ids]);
			return (bool)$qr->nextRow();
		}
		$element = (string)($rule['element'] ?? '');
		if (($element === '') || !sizeof($values) || !ca_metadata_elements::getElementID($element)) { return false; }
		if (($related = (string)($rule['related'] ?? '')) !== '') {
			if (!Datamodel::getInstance($related, true)) { return false; }
			$related_ids = $t_record->getRelatedItems($related, ['returnAs' => 'ids']);
			if (!is_array($related_ids) || !sizeof($related_ids)) { return false; }
			$qr = caMakeSearchResult($related, array_values(array_map('intval', $related_ids)));
			while($qr && $qr->nextHit()) {
				if (sizeof(array_intersect((array)$qr->get("{$related}.{$element}", ['returnAsArray' => true, 'convertCodesToIdno' => true]), $values))) { return true; }
			}
			return false;
		}
		return sizeof(array_intersect((array)$t_record->get("{$table}.{$element}", ['returnAsArray' => true, 'convertCodesToIdno' => true]), $values)) > 0;
	}
	# -------------------------------------------------------
}

/**
 * Stands in front of the "Delete" action of the record editors
 */
class deleteGuardDispatchPlugin extends AppControllerPlugin {
	# -------------------------------------------------------
	public function preDispatch() {
		$o_request = $this->getRequest();
		if (!$o_request || (strtolower((string)$o_request->getAction()) !== 'delete')) { return; }
		$path = explode('/', strtolower(trim((string)$o_request->getModulePath(), '/')));
		if (($path[0] ?? '') !== 'editor') { return; }
		$settings = deleteGuardPlugin::settings();
		$tables = array_values(array_unique(array_filter(array_map(fn($rule) => (string)($rule['table'] ?? ''), $settings['rules']))));
		// editor/objects, editor/loans...: the module names the table, the request carries the key of the record
		$table = 'ca_'.preg_replace('/[^a-z_]/', '', (string)($path[1] ?? ''));
		if (!($t_record = Datamodel::getInstance($table, true))) { return; }
		if (!($id = (int)$o_request->getParameter($t_record->primaryKey(), pInteger))) { return; }
		{
			if (!$t_record->load($id)) { return; }
			deleteGuardPlugin::loadTranslations(__DIR__);
			$o_notification = new NotificationManager($o_request);
			$may_bypass = ($settings['bypass_action'] !== '') && $o_request->isLoggedIn() && $o_request->user->canDoAction($settings['bypass_action']);
			if (in_array($table, $tables, true) && !$may_bypass && (($reason = deleteGuardPlugin::reason($t_record)) !== null)) {
				$o_notification->addNotification($reason, __NOTIFICATION_TYPE_ERROR__);
				$this->getResponse()->setRedirect(caEditorUrl($o_request, $table, $id));
				return ['dont_dispatch' => true];
			}
			// first step of a deletion (the confirmation is not given yet): how many records go with this one
			if ($settings['announce_children'] && !$o_request->getParameter('confirm', pInteger) && $t_record->isHierarchical()) {
				$children = $t_record->getHierarchyIDs($id);
				$count = is_array($children) ? sizeof(array_diff(array_map('intval', $children), [$id])) : 0;
				if ($count > 0) { $o_notification->addNotification(($count === 1) ? IdC::_t('Deleting this record also deletes the record filed under it.') : IdC::_t('Deleting this record also deletes the %1 records filed under it.', $count), __NOTIFICATION_TYPE_WARNING__); }
			}
		}
	}
	# -------------------------------------------------------
}
