<?php
/**
 * Tells whether the user who asks for a document may read a field, so that a document never shows
 * what the screens hide from that user.
 *
 * A field is withheld when the bundle access level of the user for it is "no access", or when every
 * editor screen that carries it is closed to the user (a field no screen carries is not withheld by
 * this second rule). A sub-field of a container follows its container. The fields of a relationship
 * have no access level of their own: the field_access_follows setting ties one to a field that has.
 */
class DocumentTemplatesAccess {
	# -------------------------------------------------------
	/** @var ca_users|null */
	private $user;
	/** @var array [table.field => bool] */
	private $cache = [];
	/** @var array [table.field => label] fields withheld so far */
	private $withheld = [];
	/** @var array|null [table_num => [bundle code => [screen_id => readable]]] */
	private $screens = null;
	/** @var array [table.field => table.field whose access it follows] */
	private $follows = [];
	# -------------------------------------------------------
	public function __construct($t_user=null, array $follows=[]) {
		$this->user = ($t_user && $t_user->getPrimaryKey()) ? $t_user : null;
		$this->follows = $follows;
	}
	# -------------------------------------------------------
	/** Labels of the fields withheld since the object was created */
	public function withheld() : array {
		return array_values(array_unique($this->withheld));
	}
	# -------------------------------------------------------
	/** Code of the top element a field belongs to; the field itself when it is not a sub-field */
	private function root(string $field) : string {
		$qr = (new Db())->query("
			SELECT r.element_code FROM ca_metadata_elements e
			INNER JOIN ca_metadata_elements r ON r.element_id = e.hier_element_id
			WHERE e.element_code = ?", [$field]);
		return $qr->nextRow() ? (string)$qr->get('element_code') : $field;
	}
	# -------------------------------------------------------
	/** Screens the placements of every table are on, with what the user may do of each */
	private function loadScreens() : void {
		$this->screens = [];
		$o_db = new Db();
		$user_id = (int)$this->user->getPrimaryKey();
		$groups = array_map('intval', array_keys($this->user->getUserGroups() ?: []));
		$roles = array_map('intval', array_merge(array_keys($this->user->getUserRoles() ?: []), array_keys($this->user->getGroupRoles() ?: [])));

		// same rule as ca_editor_uis::getScreens(): open when granted to the user, to one of the groups or
		// roles of the user, or when nothing restricts the screen for that user
		$by_user = []; $any_user = [];
		$qr = $o_db->query("SELECT screen_id, user_id FROM ca_editor_ui_screens_x_users");
		while($qr->nextRow()) { $any_user[(int)$qr->get('screen_id')] = true; if ((int)$qr->get('user_id') === $user_id) { $by_user[(int)$qr->get('screen_id')] = true; } }
		$by_group = []; $any_group = [];
		$qr = $o_db->query("SELECT screen_id, group_id, access FROM ca_editor_ui_screens_x_user_groups");
		while($qr->nextRow()) { $any_group[(int)$qr->get('screen_id')] = true; if (in_array((int)$qr->get('group_id'), $groups, true) && ((int)$qr->get('access') > 0)) { $by_group[(int)$qr->get('screen_id')] = true; } }
		$by_role = []; $own_role = [];
		$qr = $o_db->query("SELECT screen_id, role_id, access FROM ca_editor_ui_screens_x_roles");
		while($qr->nextRow()) {
			if (!in_array((int)$qr->get('role_id'), $roles, true)) { continue; }
			$own_role[(int)$qr->get('screen_id')] = true;
			if ((int)$qr->get('access') > 0) { $by_role[(int)$qr->get('screen_id')] = true; }
		}

		$qr = $o_db->query("
			SELECT p.bundle_name, s.screen_id, u.editor_type
			FROM ca_editor_ui_bundle_placements p
			INNER JOIN ca_editor_ui_screens s ON s.screen_id = p.screen_id
			INNER JOIN ca_editor_uis u ON u.ui_id = s.ui_id");
		while($qr->nextRow()) {
			$screen_id = (int)$qr->get('screen_id');
			$code = preg_replace('!^ca_attribute_!', '', (string)preg_replace('!^ca_[a-z_]+\.!', '', (string)$qr->get('bundle_name')));
			$open = isset($by_user[$screen_id]) || isset($by_group[$screen_id]) || isset($by_role[$screen_id])
				|| (!isset($any_user[$screen_id]) && !isset($any_group[$screen_id]) && !isset($own_role[$screen_id]));
			$this->screens[(int)$qr->get('editor_type')][$code][$screen_id] = $open;
		}
	}
	# -------------------------------------------------------
	/**
	 * Names of the roles a field stays empty for, whoever the user is: roles whose access level to the field
	 * is "no access", or to whom every screen carrying the field is closed. For the test of a template.
	 */
	public static function rolesWithout(string $table, string $field) : array {
		static $roles = null, $placements = null;
		$t_instance = Datamodel::getInstance($table, true);
		if (!$t_instance || ($field === $t_instance->primaryKey())) { return []; }
		$o_db = new Db();
		$qr = $o_db->query("SELECT r.element_code FROM ca_metadata_elements e INNER JOIN ca_metadata_elements r ON r.element_id = e.hier_element_id WHERE e.element_code = ?", [$field]);
		$root = $qr->nextRow() ? (string)$qr->get('element_code') : $field;
		if (is_null($roles)) {
			$roles = [];
			$qr = $o_db->query("SELECT role_id, name, vars FROM ca_user_roles ORDER BY `rank`, role_id");
			while($qr->nextRow()) { $roles[(int)$qr->get('role_id')] = ['name' => (string)$qr->get('name'), 'vars' => caUnserializeForDatabase($qr->get('vars')), 'closed' => []]; }
			$qr = $o_db->query("SELECT screen_id, role_id, access FROM ca_editor_ui_screens_x_roles");
			while($qr->nextRow()) { if (isset($roles[(int)$qr->get('role_id')]) && ((int)$qr->get('access') < 1)) { $roles[(int)$qr->get('role_id')]['closed'][(int)$qr->get('screen_id')] = true; } }
			$placements = [];
			$qr = $o_db->query("SELECT p.bundle_name, s.screen_id, u.editor_type FROM ca_editor_ui_bundle_placements p INNER JOIN ca_editor_ui_screens s ON s.screen_id = p.screen_id INNER JOIN ca_editor_uis u ON u.ui_id = s.ui_id");
			while($qr->nextRow()) {
				$code = preg_replace('!^ca_attribute_!', '', (string)preg_replace('!^ca_[a-z_]+\.!', '', (string)$qr->get('bundle_name')));
				$placements[(int)$qr->get('editor_type')][$code][(int)$qr->get('screen_id')] = true;
			}
		}
		$screens = array_keys($placements[(int)$t_instance->tableNum()][$root] ?? []);
		$bundlable = in_array($table, ca_users::$s_bundlable_tables, true);
		$without = [];
		foreach($roles as $role) {
			$settings = is_array($role['vars']['bundle_access_settings'] ?? null) ? $role['vars']['bundle_access_settings'] : [];
			$level = $settings["{$table}.{$root}"] ?? ($settings["{$table}.ca_attribute_{$root}"] ?? null);
			if ($bundlable && !is_null($level) && ((int)$level < __CA_BUNDLE_ACCESS_READONLY__)) { $without[] = $role['name']; continue; }
			if (sizeof($screens) && !sizeof(array_diff($screens, array_keys($role['closed'])))) { $without[] = $role['name']; }
		}
		return $without;
	}
	# -------------------------------------------------------
	/** What a field follows for its access (field_access_follows), or the field itself */
	public function followed(string $table, string $field) : array {
		$target = (string)($this->follows["{$table}.{$field}"] ?? '');
		return (strpos($target, '.') !== false) ? explode('.', $target, 2) : [$table, $field];
	}
	# -------------------------------------------------------
	/** May the user read this field of this table? Without a user (command line), everything is readable. */
	public function canRead(string $table, string $field) : bool {
		if (!$this->user) { return true; }
		$key = $table.'.'.$field;
		if (isset($this->cache[$key])) { return $this->cache[$key]; }
		$t_instance = Datamodel::getInstance($table, true);
		if (!$t_instance || ($field === $t_instance->primaryKey())) { return $this->cache[$key] = true; }
		$root = $this->root($field);

		// a field declared as following another one is read when the other one is
		$followed = (string)($this->follows[$table.'.'.$root] ?? '');
		if ((strpos($followed, '.') !== false) && ($followed !== $key)) {
			list($other_table, $other_field) = explode('.', $followed, 2);
			$this->cache[$key] = true;	// guards against a loop in the settings
			$readable = $this->canRead($other_table, $other_field);
			unset($this->withheld[$followed]);
			if (!$readable) { $this->withheld[$key] = (string)$t_instance->getDisplayLabel($table.'.'.$root) ?: $root; }
			return $this->cache[$key] = $readable;
		}

		$readable = true;
		if ((int)$this->user->getBundleAccessLevel($table, $root) < __CA_BUNDLE_ACCESS_READONLY__) { $readable = false; }
		if ($readable) {
			if ($this->screens === null) { $this->loadScreens(); }
			$placed = $this->screens[(int)$t_instance->tableNum()][$root] ?? [];
			if (sizeof($placed) && !in_array(true, $placed, true)) { $readable = false; }
		}
		if (!$readable) {
			$label = (string)$t_instance->getDisplayLabel($table.'.'.$root);
			$this->withheld[$key] = strlen($label) ? $label : $root;
		}
		return $this->cache[$key] = $readable;
	}
	# -------------------------------------------------------
	/**
	 * May the user read everything a display template names? $tables are the tables a field written
	 * without its table (^idno) may belong to.
	 */
	public function canReadTemplate(string $template, array $tables) : bool {
		if (!$this->user) { return true; }
		$ok = true;
		preg_match_all('/(ca_[a-z_]+)\.([A-Za-z0-9_]+)(?:\.([A-Za-z0-9_]+))?/', $template, $matches, PREG_SET_ORDER);
		foreach($matches as $m) {
			if (!Datamodel::tableExists($m[1])) { continue; }
			if (!$this->canRead($m[1], $m[2])) { $ok = false; }
		}
		// fields written without their table
		preg_match_all('/\^([A-Za-z][A-Za-z0-9_]*)(?![A-Za-z0-9_]*\.)/', $template, $matches, PREG_SET_ORDER);
		foreach($matches as $m) {
			if (Datamodel::tableExists($m[1])) { continue; }
			foreach(array_unique(array_filter($tables)) as $table) {
				if (!$this->canRead($table, $m[1])) { $ok = false; }
			}
		}
		return $ok;
	}
	# -------------------------------------------------------
}
