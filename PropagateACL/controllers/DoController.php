<?php
require_once(__CA_MODELS_DIR__.'/ca_objects.php');

class DoController extends ActionController {
	# -------------------------------------------------------
	// CollectiveAccess 2.0 (idc_hosting) : ces actions modifient l'état, elles ne s'exécutent qu'en POST avec jeton CSRF
	const POST_ONLY_ACTIONS = ['Object', 'RemoveExceptionObject'];
	protected $config;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		if (!is_array($pa_view_paths)) { $pa_view_paths = array(); }
		$pa_view_paths[] = __CA_APP_DIR__."/plugins/PropagateACL/themes/".__CA_THEME__."/views";
		$conf = __CA_APP_DIR__.'/plugins/PropagateACL/conf/local/propagateACL.conf';
		if (!file_exists($conf)) { $conf = __CA_APP_DIR__.'/plugins/PropagateACL/conf/propagateACL.conf'; }
		$this->config = Configuration::load($conf);
		if (!$this->config->get('enabled')) { throw new ApplicationException(_t('PropagateACL is not enabled')); }
		parent::__construct($po_request, $po_response, $pa_view_paths);
		MetaTagManager::addLink('stylesheet', __CA_URL_ROOT__."/app/plugins/PropagateACL/themes/".__CA_THEME__."/css/PropagateACL.css",'text/css');
	}
	# -------------------------------------------------------
	/**
	 * L'objet doit exister et l'utilisateur doit pouvoir l'enregistrer et modifier son ACL.
	 */
	private function _checkAccess(int $item_id) : bool {
		$t_object = new ca_objects($item_id);
		if (!$t_object->isLoaded()) { return false; }
		if (!$this->request->user->canDoAction('can_change_acl_ca_objects')) { return false; }
		if (!$t_object->isSaveable($this->request)) { return false; }
		return true;
	}
	# -------------------------------------------------------
	/** Identifiants de tous les descendants (non supprimés) d'un objet */
	private function _descendants(Db $o_db, int $item_id) : array {
		$ids = []; $stack = [$item_id];
		while (sizeof($stack)) {
			$batch = array_splice($stack, 0, 500);
			$qr = $o_db->query("SELECT object_id FROM ca_objects WHERE parent_id IN (?) AND deleted = 0", [$batch]);
			while ($qr && $qr->nextRow()) { $id = (int)$qr->get('object_id'); if (!isset($ids[$id])) { $ids[$id] = true; $stack[] = $id; } }
		}
		return array_keys($ids);
	}
	# -------------------------------------------------------
	/** Propage l'exception (utilisateur ou groupe) à toute la descendance */
	public function Object() {
		$item_id = (int)$this->request->getParameter('item_id', pInteger);
		$user = (int)$this->request->getParameter('user', pInteger);
		$group = (int)$this->request->getParameter('group', pInteger);
		$access = (int)$this->request->getParameter('access', pInteger);
		$this->view->setVar("item_id", $item_id);
		if ((!$user && !$group) || !$this->_checkAccess($item_id)) { return $this->render("propagate_object_error_html.php"); }

		$o_db = new Db();
		$table_num = (int)Datamodel::getTableNum('ca_objects');
		$field = $user ? 'user_id' : 'group_id'; $who = $user ?: $group;
		foreach ($this->_descendants($o_db, $item_id) as $id) {
			$o_db->query("DELETE FROM ca_acl WHERE table_num = ? AND row_id = ? AND {$field} = ?", [$table_num, $id, $who]);
			$o_db->query("INSERT INTO ca_acl (table_num, row_id, {$field}, access, notes, inherited_from_table_num, inherited_from_row_id) VALUES (?, ?, ?, ?, 'propagated', ?, ?)",
				[$table_num, $id, $who, $access, $table_num, $item_id]);
		}
		return $this->render($user ? "propagate_object_user_html.php" : "propagate_object_group_html.php");
	}
	# -------------------------------------------------------
	/** Retire l'exception (utilisateur ou groupe) de l'objet et de toute sa descendance */
	public function RemoveExceptionObject() {
		$item_id = (int)$this->request->getParameter('item_id', pInteger);
		$user = (int)$this->request->getParameter('user', pInteger);
		$group = (int)$this->request->getParameter('group', pInteger);
		$this->view->setVar("item_id", $item_id);
		if ((!$user && !$group) || !$this->_checkAccess($item_id)) { return $this->render("propagate_object_error_html.php"); }

		$o_db = new Db();
		$table_num = (int)Datamodel::getTableNum('ca_objects');
		$field = $user ? 'user_id' : 'group_id'; $who = $user ?: $group;
		foreach (array_merge([$item_id], $this->_descendants($o_db, $item_id)) as $id) {
			$o_db->query("DELETE FROM ca_acl WHERE table_num = ? AND row_id = ? AND {$field} = ?", [$table_num, $id, $who]);
		}
		return $this->render($user ? "propagate_removeaccessobject_user_html.php" : "propagate_removeaccessobject_group_html.php");
	}
	# -------------------------------------------------------
}
