<?php
/**
 * Reading room register: one row per document asked for by a reader.
 * States: requested > granted > out > returned, or requested > refused.
 */
class Consultation {
	# -------------------------------------------------------
	const TABLE = 'idc_consultations';
	const STATES = ['requested', 'granted', 'refused', 'out', 'returned'];
	/** @var bool|null */
	private static $installed = null;
	/** @var array */
	private $settings;
	/** @var Db */
	private $db;
	# -------------------------------------------------------
	public function __construct(array $settings) {
		$this->settings = $settings;
		$this->db = new Db();
	}
	# -------------------------------------------------------
	public static function installed() : bool {
		if (self::$installed === null) {
			$qr = (new Db())->query("SHOW TABLES LIKE '".self::TABLE."'");
			self::$installed = (bool)$qr->nextRow();
		}
		return self::$installed;
	}
	# -------------------------------------------------------
	public static function install() : bool {
		(new Db())->query("CREATE TABLE IF NOT EXISTS ".self::TABLE." (
			consultation_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			group_uuid CHAR(36) NOT NULL,
			object_id INT UNSIGNED NOT NULL,
			user_id INT UNSIGNED NOT NULL,
			state VARCHAR(12) NOT NULL DEFAULT 'requested',
			requested_on INT UNSIGNED NOT NULL, requested_by INT UNSIGNED NULL,
			planned_on INT UNSIGNED NULL,
			decided_on INT UNSIGNED NULL, decided_by INT UNSIGNED NULL,
			out_on INT UNSIGNED NULL, out_by INT UNSIGNED NULL,
			returned_on INT UNSIGNED NULL, returned_by INT UNSIGNED NULL,
			notes TEXT NULL, refusal_reason TEXT NULL,
			native_checkout_id INT UNSIGNED NULL,
			anonymised TINYINT UNSIGNED NOT NULL DEFAULT 0,
			KEY i_object (object_id, state), KEY i_user (user_id), KEY i_state (state, requested_on), KEY i_group (group_uuid)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		return self::$installed = true;
	}
	# -------------------------------------------------------
	public function setting(string $key) { return $this->settings[$key] ?? null; }
	# -------------------------------------------------------
	/** @return int[] ids of the object types that can be consulted */
	public function typeIds() : array {
		static $cache = [];
		$key = join(',', $this->settings['types']);
		if (!isset($cache[$key])) {
			$cache[$key] = [];
			$t_list = new ca_lists();
			foreach ($this->settings['types'] as $code) {
				if ($id = (int)$t_list->getItemIDFromList('object_types', $code)) { $cache[$key][] = $id; }
			}
		}
		return $cache[$key];
	}
	# -------------------------------------------------------
	/** id, idno, name and type of an object that can be consulted, or null */
	public function document(int $object_id) : ?array {
		if (!sizeof($type_ids = $this->typeIds())) { return null; }
		$qr = $this->db->query("
			SELECT o.object_id, o.idno, o.type_id, MIN(l.name) name FROM ca_objects o
			LEFT JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
			WHERE o.object_id = ? AND o.deleted = 0 AND o.type_id IN (?) GROUP BY o.object_id
		", [$object_id, $type_ids]);
		return $qr->nextRow() ? ['object_id' => (int)$qr->get('object_id'), 'idno' => (string)$qr->get('idno'), 'type_id' => (int)$qr->get('type_id'), 'name' => (string)$qr->get('name')] : null;
	}
	# -------------------------------------------------------
	/** Documents that can be consulted, found by number or by title, for the request form */
	public function findDocuments(string $search, int $limit=25) : array {
		$search = trim($search);
		if (($search === '') || !sizeof($type_ids = $this->typeIds())) { return []; }
		$like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
		$rows = []; $seen = [];
		// by number first, then by the start of the title: both use an index
		foreach ([
			"SELECT o.object_id FROM ca_objects o WHERE o.deleted = 0 AND o.type_id IN (?) AND o.idno LIKE ? ORDER BY o.idno LIMIT ".(int)$limit,
			"SELECT o.object_id FROM ca_object_labels l INNER JOIN ca_objects o ON o.object_id = l.object_id WHERE o.deleted = 0 AND o.type_id IN (?) AND l.is_preferred = 1 AND l.name LIKE ? ORDER BY l.name LIMIT ".(int)$limit
		] as $sql) {
			$qr = $this->db->query($sql, [$type_ids, $like]);
			while ($qr->nextRow()) {
				$id = (int)$qr->get('object_id');
				if (isset($seen[$id]) || (sizeof($rows) >= $limit)) { continue; }
				$seen[$id] = true;
				if ($doc = $this->document($id)) { $rows[] = $doc; }
			}
		}
		return $rows;
	}
	# -------------------------------------------------------
	/** idno of the list value of the communicability element on the record, or '' */
	public function communicability(int $object_id) : string {
		if (($code = (string)$this->settings['communicability_element']) === '') { return ''; }
		$qr = $this->db->query("
			SELECT li.idno FROM ca_attributes a
			INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
			INNER JOIN ca_metadata_elements e ON e.element_id = v.element_id AND e.element_code = ?
			INNER JOIN ca_list_items li ON li.item_id = v.item_id
			WHERE a.table_num = ? AND a.row_id = ? ORDER BY a.attribute_id DESC LIMIT 1
		", [$code, (int)Datamodel::getTableNum('ca_objects'), $object_id]);
		return $qr->nextRow() ? (string)$qr->get('idno') : '';
	}
	# -------------------------------------------------------
	/** Row of the native lending while the object is out there, or null */
	public function nativeLoan(int $object_id) : ?array {
		$qr = $this->db->query("SELECT checkout_id, user_id FROM ca_object_checkouts WHERE object_id = ? AND checkout_date IS NOT NULL AND return_date IS NULL AND deleted = 0 ORDER BY checkout_id DESC LIMIT 1", [$object_id]);
		return $qr->nextRow() ? ['checkout_id' => (int)$qr->get('checkout_id'), 'user_id' => (int)$qr->get('user_id')] : null;
	}
	# -------------------------------------------------------
	/** Consultation during which the document is in the reading room, or null */
	public function inRoom(int $object_id, int $except_id=0) : ?array {
		$qr = $this->db->query("SELECT consultation_id, user_id, native_checkout_id FROM ".self::TABLE." WHERE object_id = ? AND state = 'out' AND consultation_id <> ? LIMIT 1", [$object_id, $except_id]);
		return $qr->nextRow() ? ['consultation_id' => (int)$qr->get('consultation_id'), 'user_id' => (int)$qr->get('user_id'), 'native_checkout_id' => (int)$qr->get('native_checkout_id')] : null;
	}
	# -------------------------------------------------------
	/**
	 * What the agent must know before granting or taking out: [['code' => , 'text' => , 'blocking' => bool], …].
	 * A blocking alert forbids taking the document out; it never forbids recording or refusing the request.
	 */
	public function alerts(int $object_id, int $consultation_id=0) : array {
		$alerts = [];
		$state = $this->communicability($object_id);
		if (($state !== '') && in_array($state, $this->settings['not_communicable_values'], true)) {
			$alerts[] = ['code' => 'not_communicable', 'text' => IdC::_t('Not communicable'), 'blocking' => false];
		} elseif (($state !== '') && in_array($state, $this->settings['undetermined_values'], true)) {
			$alerts[] = ['code' => 'undetermined', 'text' => IdC::_t('Communicability to be determined'), 'blocking' => false];
		}
		if ($this->inRoom($object_id, $consultation_id)) {
			$alerts[] = ['code' => 'in_room', 'text' => IdC::_t('Already in the reading room'), 'blocking' => true];
		} elseif (($loan = $this->nativeLoan($object_id)) && !$this->isMirror($loan['checkout_id'])) {
			$alerts[] = ['code' => 'on_loan', 'text' => IdC::_t('On loan'), 'blocking' => true];
		}
		return $alerts;
	}
	# -------------------------------------------------------
	private function isMirror(int $checkout_id) : bool {
		$qr = $this->db->query("SELECT consultation_id FROM ".self::TABLE." WHERE native_checkout_id = ? AND state = 'out' LIMIT 1", [$checkout_id]);
		return (bool)$qr->nextRow();
	}
	# -------------------------------------------------------
	/** True when the native lending can take this object out (its type is lendable and the lending is switched on) */
	public function lendable(int $object_id) : bool {
		if (!$this->settings['mirror_in_native_lending']) { return false; }
		$o_config = Configuration::load();
		if (!$o_config->get('enable_library_services') || !$o_config->get('enable_object_checkout')) { return false; }
		$t_object = new ca_objects($object_id);
		return $t_object->getPrimaryKey() ? (bool)$t_object->canBeCheckedOut() : false;
	}
	# -------------------------------------------------------
	public function row(int $consultation_id) : ?array {
		$qr = $this->db->query("SELECT * FROM ".self::TABLE." WHERE consultation_id = ?", [$consultation_id]);
		return $qr->nextRow() ? $qr->getRow() : null;
	}
	# -------------------------------------------------------
	/** Records a request for several documents. @return int number of rows written */
	public function create(int $reader_id, array $object_ids, ?int $planned_on, string $notes, int $agent_id) : int {
		$t_user = new ca_users($reader_id);
		if (!$t_user->getPrimaryKey()) { throw new Exception(IdC::_t('Unknown reader.')); }
		// a reader whose account was closed or disabled is no longer served
		if (((int)$t_user->get('userclass') === 255) || !(int)$t_user->get('active')) { throw new Exception(IdC::_t('The account of this reader is closed or disabled: no document can be requested for it.')); }
		$uuid = caGenerateGUID(); $count = 0;
		foreach (array_unique(array_map('intval', $object_ids)) as $object_id) {
			if (!$this->document($object_id)) { continue; }
			$this->db->query("INSERT INTO ".self::TABLE." (group_uuid, object_id, user_id, state, requested_on, requested_by, planned_on, notes) VALUES (?, ?, ?, 'requested', ?, ?, ?, ?)",
				[$uuid, $object_id, $reader_id, time(), $agent_id ?: null, $planned_on, $notes]);
			$count++;
		}
		return $count;
	}
	# -------------------------------------------------------
	public function grant(int $consultation_id, int $agent_id) : bool {
		$this->db->query("UPDATE ".self::TABLE." SET state = 'granted', decided_on = ?, decided_by = ? WHERE consultation_id = ? AND state = 'requested'", [time(), $agent_id, $consultation_id]);
		return $this->db->affectedRows() > 0;
	}
	# -------------------------------------------------------
	/** A request can be refused until the document is taken out */
	public function refuse(int $consultation_id, int $agent_id, string $reason) : bool {
		$this->db->query("UPDATE ".self::TABLE." SET state = 'refused', decided_on = ?, decided_by = ?, refusal_reason = ? WHERE consultation_id = ? AND state IN ('requested', 'granted')", [time(), $agent_id, $reason, $consultation_id]);
		return $this->db->affectedRows() > 0;
	}
	# -------------------------------------------------------
	/**
	 * Takes the document out to the reader. Refused when it is already in the reading room or on loan.
	 * A lendable copy is also taken out in the native lending, so that the lending desk sees it as unavailable.
	 */
	public function takeOut(int $consultation_id, int $agent_id, $request=null) : bool {
		if (!($row = $this->row($consultation_id)) || ($row['state'] !== 'granted')) { throw new Exception(IdC::_t('This request is not granted.')); }
		$object_id = (int)$row['object_id'];
		foreach ($this->alerts($object_id, $consultation_id) as $alert) {
			if ($alert['blocking']) { throw new Exception($alert['text']); }
		}
		$native_id = null;
		if ($this->lendable($object_id)) {
			$t_checkout = ca_object_checkouts::newCheckoutTransaction();
			// the native lending raises an exception when it refuses
			// due the same day: a document is not kept overnight, and the lending desk shows it late if it is
			if (!$t_checkout->checkout($object_id, (int)$row['user_id'], IdC::_t('On-site consultation'), date('Y-m-d'), $request ? ['request' => $request] : [])) {
				throw new Exception(IdC::_t('The native lending refused to take the document out.'));
			}
			$native_id = (int)$t_checkout->getPrimaryKey();
		}
		$this->db->query("UPDATE ".self::TABLE." SET state = 'out', out_on = ?, out_by = ?, native_checkout_id = ? WHERE consultation_id = ? AND state = 'granted'", [time(), $agent_id, $native_id, $consultation_id]);
		return true;
	}
	# -------------------------------------------------------
	/** Takes the document back; closes the mirror of the native lending when there is one */
	public function giveBack(int $consultation_id, ?int $agent_id, $request=null) : bool {
		if (!($row = $this->row($consultation_id)) || ($row['state'] !== 'out')) { return false; }
		$this->db->query("UPDATE ".self::TABLE." SET state = 'returned', returned_on = ?, returned_by = ? WHERE consultation_id = ? AND state = 'out'", [time(), $agent_id, $consultation_id]);
		if ($native_id = (int)$row['native_checkout_id']) {
			// written directly: the native check-in parses a localized "now", which fails silently outside a web request
			$this->db->query("UPDATE ca_object_checkouts SET return_date = ?, return_notes = ? WHERE checkout_id = ? AND return_date IS NULL AND deleted = 0", [time(), IdC::_t('On-site consultation'), $native_id]);
		}
		return true;
	}
	# -------------------------------------------------------
	/** A mirror given back at the lending desk closes its consultation. @return int consultations closed */
	public function syncMirrors() : int {
		$qr = $this->db->query("
			SELECT c.consultation_id FROM ".self::TABLE." c
			INNER JOIN ca_object_checkouts k ON k.checkout_id = c.native_checkout_id
			WHERE c.state = 'out' AND (k.return_date IS NOT NULL OR k.deleted = 1)
		");
		$count = 0;
		while ($qr->nextRow()) { if ($this->giveBack((int)$qr->get('consultation_id'), null)) { $count++; } }
		return $count;
	}
	# -------------------------------------------------------
	/**
	 * Consultations given back or refused for more than the configured number of days are given to the
	 * anonymous account, with their notes emptied; so is their mirror in the native lending.
	 * Dates and documents stay for the statistics. @return int rows made anonymous
	 */
	public function anonymise() : int {
		$days = (int)$this->settings['anonymise_after_days']; $name = (string)$this->settings['anonymous_user_name'];
		if (($days <= 0) || ($name === '')) { return 0; }
		$t_user = new ca_users();
		if (!$t_user->load(['user_name' => $name])) {
			$t_user->set(['user_name' => $name, 'password' => bin2hex(random_bytes(24)), 'fname' => '', 'lname' => IdC::_t('Anonymous reader'), 'email' => $name.'@invalid.invalid', 'active' => 0, 'userclass' => 1]);
			$t_user->insert();
			if ($t_user->numErrors()) { caLogEvent('ERR', 'consultation: '.join('; ', $t_user->getErrors()), 'Consultation::anonymise'); return 0; }
		}
		$anonymous_id = (int)$t_user->getPrimaryKey(); $limit = time() - ($days * 86400);
		$where = "anonymised = 0 AND ((state = 'returned' AND returned_on < ?) OR (state = 'refused' AND decided_on < ?))";
		$qr = $this->db->query("SELECT native_checkout_id FROM ".self::TABLE." WHERE native_checkout_id IS NOT NULL AND ".$where, [$limit, $limit]);
		$native_ids = [];
		while ($qr->nextRow()) { $native_ids[] = (int)$qr->get('native_checkout_id'); }
		$this->db->query("UPDATE ".self::TABLE." SET user_id = ?, notes = '', refusal_reason = '', anonymised = 1 WHERE ".$where, [$anonymous_id, $limit, $limit]);
		$count = (int)$this->db->affectedRows();
		if (sizeof($native_ids)) {
			$this->db->query("UPDATE ca_object_checkouts SET user_id = ?, checkout_notes = '', return_notes = '' WHERE checkout_id IN (?) AND return_date IS NOT NULL", [$anonymous_id, $native_ids]);
		}
		if ($count) { caLogEvent('INFO', "consultation: $count consultation(s) made anonymous", 'Consultation::anonymise'); }
		return $count;
	}
	# -------------------------------------------------------
	/** @return array state => number of rows */
	public function counts() : array {
		$counts = array_fill_keys(self::STATES, 0);
		$qr = $this->db->query("SELECT state, COUNT(*) c FROM ".self::TABLE." GROUP BY state");
		while ($qr->nextRow()) { $counts[(string)$qr->get('state')] = (int)$qr->get('c'); }
		return $counts;
	}
	# -------------------------------------------------------
	/** Rows in the given states, with the document and the people. $order: SQL column of the table, newest first when $desc */
	public function rows(array $states, int $limit=200, int $offset=0, string $search='', string $order='requested_on', bool $desc=false, int $object_id=0) : array {
		$states = array_values(array_intersect($states, self::STATES));
		if (!sizeof($states) || !in_array($order, ['requested_on', 'out_on', 'decided_on', 'returned_on', 'consultation_id'], true)) { return []; }
		$params = [$states]; $where = '';
		if ($object_id) { $where .= " AND c.object_id = ?"; $params[] = $object_id; }
		if (($search = trim($search)) !== '') {
			$like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
			$where .= " AND (o.idno LIKE ? OR l.name LIKE ? OR u.lname LIKE ? OR u.fname LIKE ? OR u.user_name LIKE ?)";
			array_push($params, $like, $like, $like, $like, $like);
		}
		$qr = $this->db->query("
			SELECT c.*, o.idno, o.deleted object_deleted, MIN(l.name) name, u.fname, u.lname, u.user_name
			FROM ".self::TABLE." c
			LEFT JOIN ca_objects o ON o.object_id = c.object_id
			LEFT JOIN ca_object_labels l ON l.object_id = c.object_id AND l.is_preferred = 1
			LEFT JOIN ca_users u ON u.user_id = c.user_id
			WHERE c.state IN (?) ".$where."
			GROUP BY c.consultation_id ORDER BY c.".$order." ".($desc ? 'DESC' : 'ASC').", c.consultation_id ".($desc ? 'DESC' : 'ASC')."
			LIMIT ".(int)$offset.", ".(int)$limit, $params);
		$rows = [];
		while ($qr->nextRow()) { $rows[] = $qr->getRow(); }
		return $rows;
	}
	# -------------------------------------------------------
	public function countRows(array $states, string $search='') : int {
		$states = array_values(array_intersect($states, self::STATES));
		if (!sizeof($states)) { return 0; }
		if (($search = trim($search)) === '') {
			$qr = $this->db->query("SELECT COUNT(*) c FROM ".self::TABLE." WHERE state IN (?)", [$states]);
		} else {
			$like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
			$qr = $this->db->query("
				SELECT COUNT(DISTINCT c.consultation_id) c FROM ".self::TABLE." c
				LEFT JOIN ca_objects o ON o.object_id = c.object_id
				LEFT JOIN ca_object_labels l ON l.object_id = c.object_id AND l.is_preferred = 1
				LEFT JOIN ca_users u ON u.user_id = c.user_id
				WHERE c.state IN (?) AND (o.idno LIKE ? OR l.name LIKE ? OR u.lname LIKE ? OR u.fname LIKE ? OR u.user_name LIKE ?)", [$states, $like, $like, $like, $like, $like]);
		}
		return $qr->nextRow() ? (int)$qr->get('c') : 0;
	}
	# -------------------------------------------------------
	/**
	 * What the agent must fetch: the container that holds the document when there is one, and where it stands.
	 * Read through the contenants plugin; '' when it is absent or says nothing.
	 */
	public function whereToFetch(int $object_id) : string {
		static $o_containers = false;
		if ($o_containers === false) {
			$o_containers = null;
			$path = __CA_APP_DIR__.'/plugins/contenants';
			if (file_exists($path.'/contenantsPlugin.php') && file_exists($path.'/lib/Contenants.php')) {
				try {
					require_once($path.'/contenantsPlugin.php'); require_once($path.'/lib/Contenants.php');
					$settings = contenantsPlugin::settings($path);
					if (!empty($settings['enabled']) && Contenants::installed()) { $o_containers = new Contenants($settings); }
				} catch (Throwable $e) { $o_containers = null; }
			}
		}
		if (!$o_containers) { return ''; }
		try {
			$parts = []; $holder_id = $object_id;
			if (sizeof($containers = $o_containers->containersOf($object_id))) {
				$container = $containers[0]; $holder_id = (int)$container['object_id'];
				// the title is added only when it says more than the number
				$idno = trim((string)$container['idno']); $name = trim((string)$container['name']);
				$parts[] = IdC::_t('Container %1', (($name !== '') && ($name !== $idno)) ? trim($idno.' '.$name) : $idno);
			}
			if (($location = $o_containers->currentLocation($holder_id)) && (($text = $o_containers->locationPath((int)$location['location_id'])) !== '')) { $parts[] = $text; }
			return join(' · ', $parts);
		} catch (Throwable $e) { return ''; }
	}
	# -------------------------------------------------------
	public static function person(array $row) : string {
		$name = trim((string)($row['fname'] ?? '').' '.(string)($row['lname'] ?? ''));
		return ($name !== '') ? $name : (string)($row['user_name'] ?? '');
	}
	# -------------------------------------------------------
	public static function date($timestamp, bool $with_time=false) : string {
		return $timestamp ? date($with_time ? 'd/m/Y H:i' : 'd/m/Y', (int)$timestamp) : '';
	}
	# -------------------------------------------------------
}
