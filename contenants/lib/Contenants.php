<?php
/**
 * Engine of the contenants plugin.
 *
 * A container is an object record of one of the configured types. What it holds is related to it by
 * one relationship type (content on the left, container on the right), so that a record may sit in
 * several containers. The container carries the storage location; the engine copies it to what the
 * container holds, in the background, as a new entry of their location history.
 *
 * Two tables of its own: the queue of containers whose content must be brought to their location,
 * and the series of containers still being created.
 */
class Contenants {
	# -------------------------------------------------------
	const QUEUE = 'plugin_contenants_queue';
	const JOBS = 'plugin_contenants_jobs';
	/** Deepest nesting of containers followed when a location is copied */
	const MAX_DEPTH = 6;
	/** @var array */
	private $settings;
	/** @var Db */
	private $db;
	/** @var bool true while the engine itself writes: its own saves are not queued again */
	private static $writing = false;
	/** True when a record was left for the background task during the last pass */
	private $deferred = false;
	/** @var bool|null */
	private static $installed = null;
	/** @var array caches for the life of the request */
	private $cache = [];
	# -------------------------------------------------------
	public function __construct(array $settings) {
		$this->settings = $settings;
		$this->db = new Db();
	}
	# -------------------------------------------------------
	public static function isWriting() : bool { return self::$writing; }
	# -------------------------------------------------------
	# Tables
	# -------------------------------------------------------
	public static function installed() : bool {
		if (!is_null(self::$installed)) { return self::$installed; }
		try {
			$o_db = new Db();
			$qr = $o_db->query("SHOW TABLES LIKE '".self::QUEUE."'");
			$queue = (bool)$qr->nextRow();
			$qr = $o_db->query("SHOW TABLES LIKE '".self::JOBS."'");
			return self::$installed = ($queue && (bool)$qr->nextRow());
		} catch (Throwable $e) {
			return self::$installed = false;
		}
	}
	# -------------------------------------------------------
	/** Creates the tables when missing. Never called from a save hook: it would commit the transaction of the record being saved. */
	public static function install() : bool {
		$o_db = new Db();
		$o_db->query("
			CREATE TABLE IF NOT EXISTS ".self::QUEUE." (
				object_id int unsigned NOT NULL,
				queued_at int unsigned NOT NULL,
				PRIMARY KEY (object_id),
				KEY i_queued_at (queued_at)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
		");
		$o_db->query("
			CREATE TABLE IF NOT EXISTS ".self::JOBS." (
				job_id int unsigned NOT NULL AUTO_INCREMENT,
				params longtext NOT NULL,
				total int unsigned NOT NULL,
				done int unsigned NOT NULL DEFAULT 0,
				user_id int unsigned NULL,
				created_at int unsigned NOT NULL,
				finished_at int unsigned NULL,
				error text NULL,
				PRIMARY KEY (job_id),
				KEY i_finished (finished_at)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
		");
		self::$installed = null;
		return self::installed();
	}
	# -------------------------------------------------------
	# Types and relationship types, by code
	# -------------------------------------------------------
	/** @return int[] item ids of the container types */
	public function containerTypeIds() : array {
		if (isset($this->cache['types'])) { return $this->cache['types']; }
		$ids = [];
		$t_list = new ca_lists();
		foreach ((array)$this->settings['container_types'] as $code) {
			if ($id = (int)$t_list->getItemIDFromList('object_types', (string)$code)) { $ids[(string)$code] = $id; }
		}
		return $this->cache['types'] = $ids;
	}
	# -------------------------------------------------------
	private function relationshipTypeId(string $table, string $code) : int {
		$key = "rel:$table:$code";
		if (isset($this->cache[$key])) { return $this->cache[$key]; }
		$qr = $this->db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND type_code = ?", [(int)Datamodel::getTableNum($table), $code]);
		return $this->cache[$key] = ($qr->nextRow() ? (int)$qr->get('type_id') : 0);
	}
	# -------------------------------------------------------
	public function contentTypeId() : int { return $this->relationshipTypeId('ca_objects_x_objects', (string)$this->settings['content_relationship']); }
	public function locationTypeId() : int { return $this->relationshipTypeId('ca_objects_x_storage_locations', (string)$this->settings['location_relationship']); }
	# -------------------------------------------------------
	public function isContainerType(int $type_id) : bool {
		return $type_id && in_array($type_id, $this->containerTypeIds(), true);
	}
	# -------------------------------------------------------
	public function isContainer(int $object_id) : bool {
		if (!$object_id || !sizeof($types = $this->containerTypeIds())) { return false; }
		$qr = $this->db->query("SELECT type_id FROM ca_objects WHERE object_id = ? AND deleted = 0", [$object_id]);
		return $qr->nextRow() && in_array((int)$qr->get('type_id'), $types, true);
	}
	# -------------------------------------------------------
	# Reading
	# -------------------------------------------------------
	/** @return array[] containers a record sits in: [object_id, idno, name] */
	public function containersOf(int $object_id) : array {
		if (!($type_id = $this->contentTypeId())) { return []; }
		$qr = $this->db->query("
			SELECT o.object_id, o.idno, l.name FROM ca_objects_x_objects x
			INNER JOIN ca_objects o ON o.object_id = x.object_right_id AND o.deleted = 0
			LEFT JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
			WHERE x.object_left_id = ? AND x.type_id = ? GROUP BY o.object_id ORDER BY o.idno
		", [$object_id, $type_id]);
		return $qr->getAllRows();
	}
	# -------------------------------------------------------
	/** @return int[] ids of what a container holds directly */
	public function contentIds(int $container_id) : array {
		if (!($type_id = $this->contentTypeId())) { return []; }
		$qr = $this->db->query("
			SELECT DISTINCT x.object_left_id FROM ca_objects_x_objects x
			INNER JOIN ca_objects o ON o.object_id = x.object_left_id AND o.deleted = 0
			WHERE x.object_right_id = ? AND x.type_id = ?
		", [$container_id, $type_id]);
		return array_map('intval', $qr->getAllFieldValues('object_left_id') ?: []);
	}
	# -------------------------------------------------------
	/** @return array[] what a container holds directly: [object_id, idno, name, type_id, relation_id] */
	public function contents(int $container_id) : array {
		if (!($type_id = $this->contentTypeId())) { return []; }
		$qr = $this->db->query("
			SELECT o.object_id, o.idno, o.type_id, l.name, MIN(x.relation_id) relation_id FROM ca_objects_x_objects x
			INNER JOIN ca_objects o ON o.object_id = x.object_left_id AND o.deleted = 0
			LEFT JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
			WHERE x.object_right_id = ? AND x.type_id = ? GROUP BY o.object_id ORDER BY o.idno
		", [$container_id, $type_id]);
		return $qr->getAllRows();
	}
	# -------------------------------------------------------
	/** Latest entry of the location history of an object, or null: [location_id, relation_id, sdatetime, source_info] */
	public function currentLocation(int $object_id) : ?array {
		if (!($type_id = $this->locationTypeId())) { return null; }
		$qr = $this->db->query("
			SELECT x.location_id, x.relation_id, x.sdatetime, x.source_info FROM ca_objects_x_storage_locations x
			INNER JOIN ca_storage_locations s ON s.location_id = x.location_id AND s.deleted = 0
			WHERE x.object_id = ? AND x.type_id = ?
			ORDER BY (x.sdatetime IS NULL), x.sdatetime DESC, x.relation_id DESC LIMIT 1
		", [$object_id, $type_id]);
		if (!$qr->nextRow()) { return null; }
		// source_info is stored serialized by the application
		$source = $qr->get('source_info');
		if (is_string($source) && ($source !== '') && function_exists('caUnserializeForDatabase')) { $decoded = caUnserializeForDatabase($source); $source = is_string($decoded) ? $decoded : ''; }
		return ['location_id' => (int)$qr->get('location_id'), 'relation_id' => (int)$qr->get('relation_id'), 'sdatetime' => $qr->get('sdatetime'), 'source_info' => (string)$source];
	}
	# -------------------------------------------------------
	/** "Building ➜ Room ➜ Shelf" */
	public function locationPath(int $location_id) : string {
		$names = []; $id = $location_id; $guard = 0;
		while ($id && ($guard++ < 20)) {
			$qr = $this->db->query("
				SELECT s.parent_id, l.name FROM ca_storage_locations s
				LEFT JOIN ca_storage_location_labels l ON l.location_id = s.location_id AND l.is_preferred = 1
				WHERE s.location_id = ? LIMIT 1
			", [$id]);
			if (!$qr->nextRow()) { break; }
			if ($qr->get('parent_id')) { array_unshift($names, (string)$qr->get('name')); }		// the root of the hierarchy is left out
			$id = (int)$qr->get('parent_id');
		}
		return join(' ➜ ', $names);
	}
	# -------------------------------------------------------
	/** Storage locations as id => path, for a list */
	public function locations() : array {
		$qr = $this->db->query("
			SELECT s.location_id, s.parent_id, l.name FROM ca_storage_locations s
			LEFT JOIN ca_storage_location_labels l ON l.location_id = s.location_id AND l.is_preferred = 1
			WHERE s.deleted = 0 GROUP BY s.location_id LIMIT ".max(1, (int)$this->settings['max_locations'])
		);
		$rows = [];
		while ($qr->nextRow()) { $rows[(int)$qr->get('location_id')] = [(int)$qr->get('parent_id'), (string)$qr->get('name')]; }
		$paths = [];
		foreach ($rows as $id => $row) {
			if (!$row[0]) { continue; }
			$names = [$row[1]]; $parent = $row[0]; $guard = 0;
			while ($parent && isset($rows[$parent]) && $rows[$parent][0] && ($guard++ < 20)) { array_unshift($names, $rows[$parent][1]); $parent = $rows[$parent][0]; }
			$paths[$id] = join(' ➜ ', $names);
		}
		asort($paths, SORT_NATURAL | SORT_FLAG_CASE);
		return $paths;
	}
	# -------------------------------------------------------
	/** True when the content of a container is waiting for its location */
	public function isQueued(int $container_id) : bool {
		if (!self::installed()) { return false; }
		$qr = $this->db->query("SELECT object_id FROM ".self::QUEUE." WHERE object_id = ?", [$container_id]);
		return (bool)$qr->nextRow();
	}
	# -------------------------------------------------------
	public function countContainers() : int {
		if (!sizeof($types = $this->containerTypeIds())) { return 0; }
		$qr = $this->db->query("SELECT count(*) c FROM ca_objects WHERE deleted = 0 AND type_id IN (?)", [array_values($types)]);
		return $qr->nextRow() ? (int)$qr->get('c') : 0;
	}
	# -------------------------------------------------------
	/**
	 * Containers matching a number or a name. Those created for the given record come first.
	 * @return array[] [object_id, idno, name, type_id, held]
	 */
	public function findContainers(string $search, int $limit=30, ?string $context_table=null, int $context_id=0) : array {
		if (!sizeof($types = $this->containerTypeIds())) { return []; }
		$params = [array_values($types)]; $where = '';
		if (($search = trim($search)) !== '') { $where = " AND (o.idno LIKE ? OR l.name LIKE ?)"; $params[] = "%{$search}%"; $params[] = "%{$search}%"; }
		$first = [];
		if ($context_id && ($context_table === 'ca_object_lots') && $this->contextRelationship($context_table)) {
			$qr = $this->db->query("SELECT object_id FROM ca_objects WHERE lot_id = ? AND deleted = 0", [$context_id]);
			$first = array_map('intval', $qr->getAllFieldValues('object_id') ?: []);
		} elseif ($context_id && ($relationship = $this->contextRelationship((string)$context_table)) && $relationship['type_id']) {
			if ($context_table === 'ca_collections') {
				$qr = $this->db->query("SELECT object_id FROM ca_objects_x_collections WHERE collection_id = ? AND type_id = ?", [$context_id, $relationship['type_id']]);
				$first = array_map('intval', $qr->getAllFieldValues('object_id') ?: []);
			} elseif ($context_table === 'ca_objects') {
				$qr = $this->db->query("SELECT object_left_id, object_right_id FROM ca_objects_x_objects WHERE type_id = ? AND (object_left_id = ? OR object_right_id = ?)", [$relationship['type_id'], $context_id, $context_id]);
				while ($qr->nextRow()) { $first[] = ((int)$qr->get('object_left_id') === $context_id) ? (int)$qr->get('object_right_id') : (int)$qr->get('object_left_id'); }
			}
		}
		$qr = $this->db->query("
			SELECT o.object_id, o.idno, o.type_id, l.name FROM ca_objects o
			LEFT JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
			WHERE o.deleted = 0 AND o.type_id IN (?){$where} GROUP BY o.object_id ORDER BY o.idno LIMIT 2000
		", $params);
		$rows = $qr->getAllRows();
		if (sizeof($first)) {
			$flip = array_flip($first);
			usort($rows, fn($a, $b) => (isset($flip[(int)$b['object_id']]) <=> isset($flip[(int)$a['object_id']])) ?: strnatcasecmp((string)$a['idno'], (string)$b['idno']));
		}
		$rows = array_slice($rows, 0, max(1, $limit));
		foreach ($rows as $i => $row) { $rows[$i]['held'] = sizeof($this->contentIds((int)$row['object_id'])); }
		return $rows;
	}
	# -------------------------------------------------------
	# Context: the record a series is created from
	# -------------------------------------------------------
	/** Settings of a context table with its relationship type resolved, or null */
	public function contextRelationship(string $table) : ?array {
		$context = $this->settings['context'][$table] ?? null;
		if (!is_array($context)) { return null; }
		// a container belongs to an object lot through its own "lot" field: no relationship type there
		if ($table === 'ca_object_lots') { return ['relationship' => '', 'types' => array_values(array_filter((array)($context['types'] ?? []), 'strlen')), 'type_id' => 0, 'lot' => true]; }
		if (empty($context['relationship'])) { return null; }
		$rel_table = ($table === 'ca_collections') ? 'ca_objects_x_collections' : (($table === 'ca_objects') ? 'ca_objects_x_objects' : null);
		if (!$rel_table) { return null; }
		return ['relationship' => (string)$context['relationship'], 'types' => array_values(array_filter((array)($context['types'] ?? []), 'strlen')), 'type_id' => $this->relationshipTypeId($rel_table, (string)$context['relationship'])];
	}
	# -------------------------------------------------------
	/** True when a series of containers may be created from this record */
	public function isContext(BaseModel $t_record) : bool {
		if (!($context = $this->contextRelationship($t_record->tableName())) || !$t_record->getPrimaryKey()) { return false; }
		if ($t_record->tableName() === 'ca_objects' && $this->isContainerType((int)$t_record->get('type_id'))) { return false; }
		return !sizeof($context['types']) || in_array((string)$t_record->getTypeCode(), $context['types'], true);
	}
	# -------------------------------------------------------
	# Writing
	# -------------------------------------------------------
	/**
	 * Puts records into a container.
	 * @return array ['added' => int, 'already' => int, 'refused' => int, 'errors' => string[]]
	 */
	public function attach(array $object_ids, int $container_id, bool $move=false) : array {
		$result = ['added' => 0, 'already' => 0, 'refused' => 0, 'left' => 0, 'errors' => []];
		if (!$this->isContainer($container_id) || !$this->contentTypeId()) { $result['errors'][] = 'container'; return $result; }
		$inside = array_flip($this->contentIds($container_id));
		// a container never goes into itself, nor into something it holds
		$above = $this->ancestors($container_id);
		foreach (array_unique(array_map('intval', $object_ids)) as $object_id) {
			if (!$object_id) { continue; }
			if (($object_id === $container_id) || isset($above[$object_id])) { $result['refused']++; continue; }
			if ($move) {
				// a record moved to another container leaves the one(s) it was in
				foreach ($this->containersOf($object_id) as $other) {
					if (((int)$other['object_id'] !== $container_id) && $this->detach($object_id, (int)$other['object_id'])) { $result['left']++; }
				}
			}
			if (isset($inside[$object_id])) { $result['already']++; continue; }
			$t_object = new ca_objects($object_id);
			if (!$t_object->getPrimaryKey() || $t_object->get('deleted')) { continue; }
			self::$writing = true;
			try {
				$t_object->addRelationship('ca_objects', $container_id, (string)$this->settings['content_relationship'], null, null, 'ltor');
			} finally { self::$writing = false; }
			if ($t_object->numErrors()) { $result['errors'][] = join('; ', $t_object->getErrors()); continue; }
			$result['added']++;
		}
		if ($result['added']) { self::push($container_id); }
		return $result;
	}
	# -------------------------------------------------------
	/** Containers a container sits in, at any depth: id => true */
	private function ancestors(int $object_id) : array {
		$seen = []; $todo = [$object_id]; $depth = 0;
		while (sizeof($todo) && ($depth++ < self::MAX_DEPTH)) {
			$next = [];
			foreach ($todo as $id) { foreach ($this->containersOf($id) as $row) { if (!isset($seen[(int)$row['object_id']])) { $seen[(int)$row['object_id']] = true; $next[] = (int)$row['object_id']; } } }
			$todo = $next;
		}
		return $seen;
	}
	# -------------------------------------------------------
	/** Takes a record out of a container. The record keeps the last location it was given. */
	public function detach(int $object_id, int $container_id) : bool {
		if (!($type_id = $this->contentTypeId())) { return false; }
		$qr = $this->db->query("SELECT relation_id FROM ca_objects_x_objects WHERE object_left_id = ? AND object_right_id = ? AND type_id = ?", [$object_id, $container_id, $type_id]);
		$done = false;
		while ($qr->nextRow()) {
			$t_object = new ca_objects($object_id);
			if (!$t_object->getPrimaryKey()) { break; }
			self::$writing = true;
			try { $done = (bool)$t_object->removeRelationship('ca_objects', (int)$qr->get('relation_id')) || $done; } finally { self::$writing = false; }
		}
		return $done;
	}
	# -------------------------------------------------------
	# Queue: bringing what a container holds to its location
	# -------------------------------------------------------
	/** Flags a container: its content must take its location. Silent on failure: a missing table never prevents a save. */
	public static function push(int $container_id) : void {
		if (!$container_id || !self::installed()) { return; }
		try {
			(new Db())->query("INSERT IGNORE INTO ".self::QUEUE." (object_id, queued_at) VALUES (?, ?)", [$container_id, time()]);
		} catch (Throwable $e) {}
	}
	# -------------------------------------------------------
	/**
	 * Works through the queue.
	 * @return array ['containers' => int, 'moved' => int]
	 */
	public function runQueue(int $limit) : array {
		$result = ['containers' => 0, 'moved' => 0];
		if (!self::installed()) { return $result; }
		$qr = $this->db->query("SELECT object_id FROM ".self::QUEUE." ORDER BY queued_at, object_id LIMIT ".max(1, $limit));
		foreach (array_map('intval', $qr->getAllFieldValues('object_id') ?: []) as $container_id) {
			$this->db->query("DELETE FROM ".self::QUEUE." WHERE object_id = ?", [$container_id]);
			$seen = []; $this->deferred = false;
			$result['moved'] += $this->propagate($container_id, 0, $seen);
			$result['containers']++;
			// something was left for the background task: the container stays flagged
			if ($this->deferred) { self::push($container_id); }
		}
		return $result;
	}
	# -------------------------------------------------------
	/**
	 * Gives what a container holds the location of the container, as a new entry of the location
	 * history of each record. A record already there is left alone. Containers held are followed.
	 * @return int records moved
	 */
	public function propagate(int $container_id, int $depth, array &$seen) : int {
		global $g_request;
		if (($depth > self::MAX_DEPTH) || isset($seen[$container_id])) { return 0; }
		$seen[$container_id] = true;
		if (!$this->isContainer($container_id) || !($location = $this->currentLocation($container_id))) { return 0; }
		$moved = 0;
		foreach ($this->contentIds($container_id) as $object_id) {
			$current = $this->currentLocation($object_id);
			if (!$current || ($current['location_id'] !== $location['location_id'])) {
				$t_object = new ca_objects($object_id);
				if (!$t_object->getPrimaryKey()) { continue; }
				// In a web request the application computes the current location of a record with the rights of
				// the user: a record this user may not modify is left to the background task, which has no user.
				if ($g_request && $g_request->isLoggedIn() && !$t_object->isSaveable($g_request)) { $this->deferred = true; continue; }
				self::$writing = true;
				try {
					// the entry is dated now, and says which container it comes from
					$t_object->addRelationship('ca_storage_locations', $location['location_id'], (string)$this->settings['location_relationship'], date('Y-m-d H:i:s'), 'contenants:'.$container_id);
				} finally { self::$writing = false; }
				if ($t_object->numErrors()) {
					caLogEvent('ERR', 'contenants: '.join('; ', $t_object->getErrors()), 'Contenants::propagate');
				} else {
					$moved++;
				}
			}
			if ($this->isContainer($object_id)) { $moved += $this->propagate($object_id, $depth + 1, $seen); }
		}
		return $moved;
	}
	# -------------------------------------------------------
	# Series
	# -------------------------------------------------------
	/** "12" => "12 cm"; "0,35 m" is left as typed; anything else gives '' */
	public function length(string $value) : string {
		$value = trim($value);
		if ($value === '') { return ''; }
		if (preg_match('/^[0-9]+([.,][0-9]+)?$/', $value)) { return $value.' '.$this->settings['default_unit']; }
		return preg_match('/^[0-9]+([.,][0-9]+)?\s*[a-zA-Z"\']{1,4}$/', $value) ? $value : '';
	}
	# -------------------------------------------------------
	public function number(string $prefix, int $n) : string {
		return $prefix.str_pad((string)$n, max(1, (int)$this->settings['series_digits']), '0', STR_PAD_LEFT);
	}
	# -------------------------------------------------------
	/**
	 * Checks the parameters of a series. Returns the cleaned parameters, or an error text key and its argument.
	 * @return array ['params' => array]|['error' => string, 'arg' => mixed]
	 */
	public function checkSeries(array $in) : array {
		$types = $this->containerTypeIds();
		$type = (string)($in['type'] ?? '');
		if (!isset($types[$type])) { return ['error' => 'choose a type of container']; }
		$prefix = trim((string)($in['prefix'] ?? ''));
		if ($prefix === '') { return ['error' => 'the prefix is required']; }
		if (!preg_match('/^[\p{L}\p{N} ._\/-]{1,40}$/u', $prefix)) { return ['error' => 'the prefix takes letters, digits, spaces and . _ / - only (40 characters at most)']; }
		$quantity = (int)($in['quantity'] ?? 0); $max = max(1, (int)$this->settings['series_max']);
		if (($quantity < 1) || ($quantity > $max)) { return ['error' => 'the quantity must be between 1 and %1', 'arg' => $max]; }
		$start = max(0, (int)($in['start'] ?? 1));
		$numbers = [];
		for ($i = 0; $i < $quantity; $i++) { $numbers[] = $this->number($prefix, $start + $i); }
		foreach (array_chunk($numbers, 200) as $chunk) {
			$qr = $this->db->query("SELECT idno FROM ca_objects WHERE deleted = 0 AND idno IN (?) LIMIT 1", [$chunk]);
			if ($qr->nextRow()) { return ['error' => 'the number %1 is already used', 'arg' => (string)$qr->get('idno')]; }
		}
		$params = ['type' => $type, 'prefix' => $prefix, 'start' => $start, 'quantity' => $quantity, 'location_id' => 0, 'context_table' => '', 'context_id' => 0];
		foreach (['height', 'width', 'depth', 'spine'] as $dimension) {
			$params[$dimension] = $this->length((string)($in[$dimension] ?? ''));
			// a dimension that cannot be read is said, not dropped
			if (($params[$dimension] === '') && (trim((string)($in[$dimension] ?? '')) !== '')) { return ['error' => 'the dimension %1 cannot be read (examples: 26, 33,5 cm, 0.1 m)', 'arg' => trim((string)$in[$dimension])]; }
		}
		if (!in_array($type, (array)$this->settings['spine_types'], true)) { $params['spine'] = ''; }
		if ($location_id = (int)($in['location_id'] ?? 0)) {
			$qr = $this->db->query("SELECT location_id FROM ca_storage_locations WHERE location_id = ? AND deleted = 0", [$location_id]);
			if ($qr->nextRow()) { $params['location_id'] = $location_id; }
		}
		$table = (string)($in['context_table'] ?? ''); $id = (int)($in['context_id'] ?? 0);
		if ($id && $this->contextRelationship($table) && ($t_context = Datamodel::getInstance($table, false)) && $t_context->load($id) && !$t_context->get('deleted') && $this->isContext($t_context)) {
			$params['context_table'] = $table; $params['context_id'] = $id;
		}
		return ['params' => $params];
	}
	# -------------------------------------------------------
	/** Records a series to create. @return int job id */
	public function addJob(array $params, int $user_id) : int {
		if (!self::installed()) { self::install(); }
		$this->db->query("INSERT INTO ".self::JOBS." (params, total, done, user_id, created_at) VALUES (?, ?, 0, ?, ?)", [json_encode($params), (int)$params['quantity'], $user_id ?: null, time()]);
		return (int)$this->db->getLastInsertID();
	}
	# -------------------------------------------------------
	/**
	 * Creates up to $limit containers of the series still open, oldest first.
	 * @return int containers created
	 */
	public function runJobs(int $limit, ?int $only_job_id=null) : int {
		if (!self::installed()) { return 0; }
		$created = 0;
		$qr = $this->db->query("SELECT * FROM ".self::JOBS." WHERE finished_at IS NULL".($only_job_id ? " AND job_id = ".(int)$only_job_id : "")." ORDER BY job_id");
		foreach ($qr->getAllRows() as $job) {
			$params = json_decode((string)$job['params'], true);
			$done = (int)$job['done']; $total = (int)$job['total']; $error = null;
			while (($done < $total) && ($created < $limit)) {
				// the counter moves first: a series interrupted half-way never creates the same number twice
				$this->db->query("UPDATE ".self::JOBS." SET done = ? WHERE job_id = ? AND done = ?", [$done + 1, (int)$job['job_id'], $done]);
				if (!is_array($params) || ($error = $this->createOne($params, (int)$params['start'] + $done, (int)$job['user_id']))) { $error = $error ?: 'unreadable parameters'; break; }
				$done++; $created++;
			}
			if ($error || ($done >= $total)) {
				$this->db->query("UPDATE ".self::JOBS." SET finished_at = ?, error = ? WHERE job_id = ?", [time(), $error, (int)$job['job_id']]);
			}
			if ($created >= $limit) { break; }
		}
		return $created;
	}
	# -------------------------------------------------------
	/** Creates one container of a series. @return string|null error */
	private function createOne(array $params, int $n, int $user_id) : ?string {
		$types = $this->containerTypeIds();
		if (!isset($types[$params['type']])) { return 'unknown type'; }
		$number = $this->number((string)$params['prefix'], $n);
		$locale_id = (int)ca_locales::getDefaultCataloguingLocaleID();
		// created by the background task, the record is still logged under the name of who asked for the series
		$previous_user = $GLOBALS['AUTH_CURRENT_USER_ID'] ?? null;
		if (!$previous_user && $user_id) { $GLOBALS['AUTH_CURRENT_USER_ID'] = $user_id; }
		self::$writing = true;
		try {
			// a fresh instance each time: a reused one loses values every other record
			$t_object = Datamodel::getInstance('ca_objects', false);
			$t_object->set(['type_id' => $types[$params['type']], 'idno' => $number, 'locale_id' => $locale_id, 'access' => 0, 'status' => 0]);
			$t_object->insert();
			if ($t_object->numErrors()) { return $number.': '.join('; ', $t_object->getErrors()); }
			$t_object->addLabel(['name' => $number], $locale_id, null, true);
			$dimensions = [];
			foreach ((array)$this->settings['dimension_elements'] as $key => $element) { if (!empty($params[$key])) { $dimensions[(string)$element] = $params[$key]; } }
			if (sizeof($dimensions) && $this->settings['dimension_container']) {
				$t_object->addAttribute($dimensions + ['locale_id' => $locale_id], (string)$this->settings['dimension_container']);
			}
			if (!empty($params['spine']) && $this->settings['spine_element']) {
				$t_object->addAttribute([(string)$this->settings['spine_element'] => $params['spine'], 'locale_id' => $locale_id], (string)$this->settings['spine_element']);
			}
			$t_object->update();
			$t_object->clearErrors();		// a refused dimension never loses the container
			if (!empty($params['location_id'])) {
				$t_object->addRelationship('ca_storage_locations', (int)$params['location_id'], (string)$this->settings['location_relationship'], date('Y-m-d H:i:s'));
			}
			if (!empty($params['context_id']) && ($context = $this->contextRelationship((string)$params['context_table']))) {
				if (!empty($context['lot'])) { $t_object->set('lot_id', (int)$params['context_id']); $t_object->update(); }
				else { $t_object->addRelationship((string)$params['context_table'], (int)$params['context_id'], $context['relationship']); }
			}
			$t_object->clearErrors();
		} catch (Throwable $e) {
			return $number.': '.$e->getMessage();
		} finally {
			self::$writing = false;
			$GLOBALS['AUTH_CURRENT_USER_ID'] = $previous_user;
		}
		return null;
	}
	# -------------------------------------------------------
	/** Series, newest first */
	public function jobs(int $limit=10) : array {
		if (!self::installed()) { return []; }
		$qr = $this->db->query("SELECT * FROM ".self::JOBS." ORDER BY job_id DESC LIMIT ".max(1, $limit));
		$rows = [];
		foreach ($qr->getAllRows() as $row) { $row['params'] = json_decode((string)$row['params'], true) ?: []; $rows[] = $row; }
		return $rows;
	}
	# -------------------------------------------------------
}
