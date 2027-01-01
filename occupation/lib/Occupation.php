<?php
/**
 * Occupation of the storage locations.
 *
 * What is stored (one row per location, written by plain SQL, never by saving the location record):
 * the sum of the measures of the containers kept directly in the location, in linear metres and
 * in cubic metres, and the containers that could not be measured. Capacity, unit and the totals
 * of the levels above are read and added up at display time.
 *
 * Measure of a container:
 *   linear metres  thickness of its spine;
 *   cubic metres   height x width x depth.
 * A container that has its measure counts for it and what it holds is ignored. A container
 * without its measure counts for the containers directly inside it, by the same rule. A container
 * without measure and without container inside is reported apart, except a bare pallet (width and
 * depth, no height, nothing on it), which counts for nothing.
 */
class Occupation {
	# -------------------------------------------------------
	const VALUES = 'plugin_occupation_values';
	const DIRTY = 'plugin_occupation_dirty';
	const UNMEASURED = 'plugin_occupation_unmeasured';
	const MAX_DEPTH = 6;
	/** @var array */
	private $settings;
	/** @var Db */
	private $db;
	/** @var bool|null */
	private static $installed = null;
	# -------------------------------------------------------
	public function __construct(array $settings) {
		$this->settings = $settings;
		$this->db = new Db();
	}
	# -------------------------------------------------------
	public static function installed() : bool {
		if (self::$installed === null) {
			$o_db = new Db();
			$qr = $o_db->query("SHOW TABLES LIKE '".self::VALUES."'");
			self::$installed = (bool)$qr->nextRow();
			// columns added after the first version
			if (self::$installed) {
				$qr = $o_db->query("SHOW COLUMNS FROM ".self::VALUES." LIKE 'loose_ml'");
				if (!$qr->nextRow()) { $o_db->query("ALTER TABLE ".self::VALUES." ADD COLUMN loose_ml DOUBLE NOT NULL DEFAULT 0, ADD COLUMN loose_records INT UNSIGNED NOT NULL DEFAULT 0"); }
			}
		}
		return self::$installed;
	}
	# -------------------------------------------------------
	public static function install() : bool {
		$o_db = new Db();
		// location_id 0 of the values table keeps the time of the last full pass
		$o_db->query("CREATE TABLE IF NOT EXISTS ".self::VALUES." (
			location_id INT UNSIGNED NOT NULL PRIMARY KEY, direct_ml DOUBLE NOT NULL DEFAULT 0, direct_m3 DOUBLE NOT NULL DEFAULT 0,
			containers INT UNSIGNED NOT NULL DEFAULT 0, computed_at INT UNSIGNED NOT NULL DEFAULT 0,
			loose_ml DOUBLE NOT NULL DEFAULT 0, loose_records INT UNSIGNED NOT NULL DEFAULT 0
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$o_db->query("CREATE TABLE IF NOT EXISTS ".self::DIRTY." (location_id INT UNSIGNED NOT NULL PRIMARY KEY, queued_at INT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$o_db->query("CREATE TABLE IF NOT EXISTS ".self::UNMEASURED." (
			location_id INT UNSIGNED NOT NULL, object_id INT UNSIGNED NOT NULL, unit CHAR(2) NOT NULL, PRIMARY KEY (location_id, object_id, unit)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		return self::$installed = true;
	}
	# -------------------------------------------------------
	# Codes of the configuration
	# -------------------------------------------------------
	/** @return int[] ids of the object types that are containers */
	public function containerTypeIds() : array {
		static $cache = [];
		$key = join(',', $this->settings['container_types']);
		if (!isset($cache[$key])) {
			$cache[$key] = [];
			foreach ($this->settings['container_types'] as $code) { if ($id = (int)caGetListItemID('object_types', $code)) { $cache[$key][] = $id; } }
		}
		return $cache[$key];
	}
	# -------------------------------------------------------
	public function isContainerType(int $type_id) : bool { return in_array($type_id, $this->containerTypeIds(), true); }
	# -------------------------------------------------------
	private function relationshipTypeId(string $table, string $code) : int {
		static $cache = [];
		if (!isset($cache[$table.'/'.$code])) {
			$qr = $this->db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND type_code = ?", [(int)Datamodel::getTableNum($table), $code]);
			$cache[$table.'/'.$code] = $qr->nextRow() ? (int)$qr->get('type_id') : 0;
		}
		return $cache[$table.'/'.$code];
	}
	public function contentTypeId() : int { return $this->relationshipTypeId('ca_objects_x_objects', $this->settings['content_relationship']); }
	public function locationTypeId() : int { return $this->relationshipTypeId('ca_objects_x_storage_locations', $this->settings['location_relationship']); }
	# -------------------------------------------------------
	private function elementId(string $code) : int {
		return ($code !== '') ? (int)ca_metadata_elements::getElementID($code) : 0;
	}
	# -------------------------------------------------------
	# Containers
	# -------------------------------------------------------
	/** SQL condition: the row x is the latest entry of the location history of its object */
	private function latestEntry() : string {
		return "x.relation_id = (
			SELECT x2.relation_id FROM ca_objects_x_storage_locations x2
			INNER JOIN ca_storage_locations s2 ON s2.location_id = x2.location_id AND s2.deleted = 0
			WHERE x2.object_id = x.object_id AND x2.type_id = x.type_id
			ORDER BY (x2.sdatetime IS NULL), x2.sdatetime DESC, x2.relation_id DESC LIMIT 1)";
	}
	# -------------------------------------------------------
	/** @return int[] containers whose current location is this one */
	public function containersAt(int $location_id) : array {
		if (!sizeof($types = $this->containerTypeIds()) || !($rel = $this->locationTypeId())) { return []; }
		$qr = $this->db->query("
			SELECT DISTINCT o.object_id FROM ca_objects_x_storage_locations x
			INNER JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0 AND o.type_id IN (?)
			WHERE x.location_id = ? AND x.type_id = ? AND ".$this->latestEntry()
		, [$types, $location_id, $rel]);
		return array_map('intval', $qr->getAllFieldValues('object_id') ?: []);
	}
	# -------------------------------------------------------
	/** @return array location_id => number of containers whose current location it is */
	public function containerCounts() : array {
		if (!sizeof($types = $this->containerTypeIds()) || !($rel = $this->locationTypeId())) { return []; }
		$qr = $this->db->query("
			SELECT x.location_id, COUNT(DISTINCT o.object_id) c FROM ca_objects_x_storage_locations x
			INNER JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0 AND o.type_id IN (?)
			WHERE x.type_id = ? AND ".$this->latestEntry()." GROUP BY x.location_id"
		, [$types, $rel]);
		$out = [];
		while ($qr->nextRow()) { $out[(int)$qr->get('location_id')] = (int)$qr->get('c'); }
		return $out;
	}
	# -------------------------------------------------------
	/** Current and previous locations of an object: [location_id, ...] (two at most) */
	public function lastLocations(int $object_id) : array {
		if (!($rel = $this->locationTypeId())) { return []; }
		$qr = $this->db->query("
			SELECT x.location_id FROM ca_objects_x_storage_locations x WHERE x.object_id = ? AND x.type_id = ?
			ORDER BY (x.sdatetime IS NULL), x.sdatetime DESC, x.relation_id DESC LIMIT 2
		", [$object_id, $rel]);
		return array_values(array_unique(array_map('intval', $qr->getAllFieldValues('location_id') ?: [])));
	}
	# -------------------------------------------------------
	# Linear metres kept out of boxes (archives)
	# -------------------------------------------------------
	/** @return int[] ids of the object types that may carry linear metres kept out of boxes */
	public function looseTypeIds() : array {
		static $cache = [];
		$key = join(',', $this->settings['loose_types']);
		if (!isset($cache[$key])) {
			$cache[$key] = [];
			foreach ($this->settings['loose_types'] as $code) { if ($id = (int)caGetListItemID('object_types', $code)) { $cache[$key][] = $id; } }
		}
		return ($this->elementId($this->settings['loose_element']) > 0) ? $cache[$key] : [];
	}
	# -------------------------------------------------------
	public function isLooseType(int $type_id) : bool { return in_array($type_id, $this->looseTypeIds(), true); }
	# -------------------------------------------------------
	/**
	 * Records that count for their linear metres kept out of boxes: object_id => metres.
	 * The figure of a level includes the levels below it: a record whose fonds, or any level above,
	 * carries a figure is left out, so that the same metres are never counted twice.
	 */
	public function looseRecords() : array {
		if (!sizeof($types = $this->looseTypeIds())) { return []; }
		$qr = $this->db->query("
			SELECT o.object_id, o.parent_id, MAX(COALESCE(v.value_decimal1, 0)) metres FROM ca_objects o
			INNER JOIN ca_attributes a ON a.row_id = o.object_id AND a.table_num = 57
			INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ?
			WHERE o.deleted = 0 AND o.type_id IN (?) GROUP BY o.object_id HAVING metres > 0
		", [$this->elementId($this->settings['loose_element']), $types]);
		$with = [];
		while ($qr->nextRow()) { $with[(int)$qr->get('object_id')] = ['parent_id' => (int)$qr->get('parent_id'), 'metres' => (float)$qr->get('metres')]; }
		if (!sizeof($with)) { return []; }
		// parents of the records, level by level, to find a figure above
		$parents = array_map(fn($r) => $r['parent_id'], $with);
		$todo = array_values(array_unique(array_filter($parents))); $guard = 0;
		while (sizeof($todo) && ($guard++ < 30)) {
			$qr = $this->db->query("SELECT object_id, parent_id FROM ca_objects WHERE object_id IN (?)", [$todo]);
			$todo = [];
			while ($qr->nextRow()) { $id = (int)$qr->get('object_id'); if (!isset($parents[$id])) { $parents[$id] = (int)$qr->get('parent_id'); if ($parents[$id] && !isset($parents[$parents[$id]])) { $todo[] = $parents[$id]; } } }
			$todo = array_values(array_unique($todo));
		}
		$out = [];
		foreach ($with as $id => $row) {
			$above = $row['parent_id']; $covered = false; $guard = 0;
			while ($above && ($guard++ < 30)) { if (isset($with[$above])) { $covered = true; break; } $above = $parents[$above] ?? 0; }
			if (!$covered) { $out[$id] = $row['metres']; }
		}
		return $out;
	}
	# -------------------------------------------------------
	/** Where the records counted for their linear metres are: ['at' => location_id => [object_id => metres], 'nowhere' => [object_id => metres]] */
	public function looseByLocation() : array {
		$out = ['at' => [], 'nowhere' => []];
		if (!sizeof($records = $this->looseRecords())) { return $out; }
		$where = [];
		if ($rel = $this->locationTypeId()) {
			$qr = $this->db->query("SELECT x.object_id, x.location_id FROM ca_objects_x_storage_locations x WHERE x.object_id IN (?) AND x.type_id = ? AND ".$this->latestEntry(), [array_keys($records), $rel]);
			while ($qr->nextRow()) { $where[(int)$qr->get('object_id')] = (int)$qr->get('location_id'); }
		}
		foreach ($records as $id => $metres) { if (isset($where[$id])) { $out['at'][$where[$id]][$id] = $metres; } else { $out['nowhere'][$id] = $metres; } }
		return $out;
	}
	# -------------------------------------------------------
	/** Records with linear metres out of boxes and no storage location: [[object_id, idno, name, metres], ...] */
	public function looseWithoutLocation(int $limit=200) : array {
		if (!sizeof($nowhere = $this->looseByLocation()['nowhere'])) { return []; }
		$qr = $this->db->query("
			SELECT o.object_id, o.idno, l.name FROM ca_objects o LEFT JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
			WHERE o.object_id IN (?) GROUP BY o.object_id ORDER BY o.idno LIMIT ".max(1, $limit)
		, [array_keys($nowhere)]);
		$out = [];
		while ($qr->nextRow()) { $id = (int)$qr->get('object_id'); $out[] = ['object_id' => $id, 'idno' => (string)$qr->get('idno'), 'name' => (string)$qr->get('name'), 'metres' => $nowhere[$id]]; }
		return $out;
	}
	# -------------------------------------------------------
	/** Among these objects, those that sit in a container: id => true */
	private function held(array $ids) : array {
		if (!sizeof($ids) || !($rel = $this->contentTypeId()) || !sizeof($types = $this->containerTypeIds())) { return []; }
		$qr = $this->db->query("
			SELECT DISTINCT x.object_left_id FROM ca_objects_x_objects x
			INNER JOIN ca_objects p ON p.object_id = x.object_right_id AND p.deleted = 0 AND p.type_id IN (?)
			WHERE x.type_id = ? AND x.object_left_id IN (?)
		", [$types, $rel, $ids]);
		return array_fill_keys(array_map('intval', $qr->getAllFieldValues('object_left_id') ?: []), true);
	}
	# -------------------------------------------------------
	/** Containers directly inside these containers: parent id => [child ids] */
	private function children(array $ids) : array {
		if (!sizeof($ids) || !($rel = $this->contentTypeId()) || !sizeof($types = $this->containerTypeIds())) { return []; }
		$qr = $this->db->query("
			SELECT x.object_right_id parent_id, x.object_left_id child_id FROM ca_objects_x_objects x
			INNER JOIN ca_objects c ON c.object_id = x.object_left_id AND c.deleted = 0 AND c.type_id IN (?)
			WHERE x.type_id = ? AND x.object_right_id IN (?)
		", [$types, $rel, $ids]);
		$out = [];
		while ($qr->nextRow()) { $out[(int)$qr->get('parent_id')][(int)$qr->get('child_id')] = (int)$qr->get('child_id'); }
		return array_map('array_values', $out);
	}
	# -------------------------------------------------------
	/** Dimensions in metres: id => [height, width, depth, spine], 0 when missing; excluded containers are left out of the result */
	private function dimensions(array $ids) : array {
		$out = array_fill_keys($ids, ['height' => 0.0, 'width' => 0.0, 'depth' => 0.0, 'spine' => 0.0]);
		if (!sizeof($ids)) { return $out; }
		$elements = [];
		foreach ((array)$this->settings['dimension_elements'] as $key => $code) { if (isset($out[$ids[0]][$key]) && ($id = $this->elementId((string)$code))) { $elements[$id] = $key; } }
		if ($id = $this->elementId($this->settings['spine_element'])) { $elements[$id] = 'spine'; }
		if (sizeof($elements)) {
			$qr = $this->db->query("
				SELECT a.row_id, v.element_id, v.value_decimal1 FROM ca_attributes a
				INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
				WHERE a.table_num = 57 AND a.row_id IN (?) AND v.element_id IN (?) AND v.value_decimal1 > 0
			", [$ids, array_keys($elements)]);
			// several values of a dimension on one container: the largest is kept
			while ($qr->nextRow()) { $key = $elements[(int)$qr->get('element_id')]; $row = (int)$qr->get('row_id'); $out[$row][$key] = max($out[$row][$key], (float)$qr->get('value_decimal1')); }
		}
		if (($exclusion = $this->elementId($this->settings['exclusion_element'])) && sizeof($values = $this->settings['exclusion_values'])) {
			$qr = $this->db->query("
				SELECT DISTINCT a.row_id FROM ca_attributes a
				INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ?
				INNER JOIN ca_list_items i ON i.item_id = v.item_id AND i.idno IN (?)
				WHERE a.table_num = 57 AND a.row_id IN (?)
			", [$exclusion, $values, $ids]);
			foreach ($qr->getAllFieldValues('row_id') ?: [] as $row) { unset($out[(int)$row]); }
		}
		return $out;
	}
	# -------------------------------------------------------
	/**
	 * Measures of a set of containers, level by level.
	 * @return array ['ml' => float, 'm3' => float, 'unmeasured' => ['ml' => [ids], 'm3' => [ids]]]
	 */
	private function measure(array $ids, int $depth=0, ?array $units=null) : array {
		$result = ['ml' => 0.0, 'm3' => 0.0, 'unmeasured' => ['ml' => [], 'm3' => []]];
		$units = $units ?? ['ml' => true, 'm3' => true];
		if (!sizeof($ids) || ($depth > self::MAX_DEPTH)) { return $result; }
		$dimensions = $this->dimensions($ids);
		$children = $this->children(array_keys($dimensions));
		foreach ($dimensions as $id => $d) {
			$wanted = [];	// units for which this container has no measure of its own
			if (!empty($units['ml'])) { if ($d['spine'] > 0) { $result['ml'] += $d['spine']; } else { $wanted['ml'] = true; } }
			if (!empty($units['m3'])) { if (($d['height'] > 0) && ($d['width'] > 0) && ($d['depth'] > 0)) { $result['m3'] += $d['height'] * $d['width'] * $d['depth']; } else { $wanted['m3'] = true; } }
			if (!sizeof($wanted)) { continue; }
			if (sizeof($kids = $children[$id] ?? [])) {
				// no measure of its own: the containers directly inside count, by the same rule
				$inner = $this->measure($kids, $depth + 1, $wanted);
				foreach (array_keys($wanted) as $unit) { $result[$unit] += $inner[$unit]; $result['unmeasured'][$unit] = array_merge($result['unmeasured'][$unit], $inner['unmeasured'][$unit]); }
				continue;
			}
			if (isset($wanted['ml'])) { $result['unmeasured']['ml'][] = $id; }
			// a bare pallet (no height, nothing on it) takes no room and is not reported
			if (isset($wanted['m3']) && !(($d['height'] <= 0) && ($d['width'] > 0) && ($d['depth'] > 0))) { $result['unmeasured']['m3'][] = $id; }
		}
		return $result;
	}
	# -------------------------------------------------------
	/**
	 * Measures of a set of containers by the rules above, for another plugin (volume of an operation...).
	 * A container of the set that sits in another container of the set is counted through it, or not at all.
	 * @return array ['ml' => float, 'm3' => float, 'unmeasured' => ['ml' => [ids], 'm3' => [ids]]]
	 */
	public function measureSet(array $ids) : array {
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		if (!sizeof($ids) || !($rel = $this->contentTypeId())) { return $this->measure($ids); }
		$qr = $this->db->query("SELECT DISTINCT x.object_left_id FROM ca_objects_x_objects x WHERE x.type_id = ? AND x.object_left_id IN (?) AND x.object_right_id IN (?)", [$rel, $ids, $ids]);
		$inside = array_fill_keys(array_map('intval', $qr->getAllFieldValues('object_left_id') ?: []), true);
		return $this->measure(array_values(array_filter($ids, fn($id) => !isset($inside[$id]))));
	}
	# -------------------------------------------------------
	# Computation
	# -------------------------------------------------------
	/** Recomputes what is kept directly in one location */
	public function compute(int $location_id, ?array $loose=null) : void {
		if ($location_id <= 0) { return; }
		$loose = ($loose ?? $this->looseByLocation())['at'][$location_id] ?? [];
		$containers = $this->containersAt($location_id);
		// a container that sits in another one is counted through it, or not at all
		$held = $this->held($containers);
		$top = array_values(array_filter($containers, fn($id) => !isset($held[$id])));
		$measure = $this->measure($top);
		// linear metres kept out of boxes add to the spines; they are also kept apart, to be shown
		$this->db->query("REPLACE INTO ".self::VALUES." (location_id, direct_ml, direct_m3, containers, computed_at, loose_ml, loose_records) VALUES (?, ?, ?, ?, ?, ?, ?)",
			[$location_id, $measure['ml'] + array_sum($loose), $measure['m3'], sizeof($containers), time(), array_sum($loose), sizeof($loose)]);
		$this->db->query("DELETE FROM ".self::UNMEASURED." WHERE location_id = ?", [$location_id]);
		foreach ($measure['unmeasured'] as $unit => $ids) {
			foreach (array_unique($ids) as $id) { $this->db->query("INSERT IGNORE INTO ".self::UNMEASURED." (location_id, object_id, unit) VALUES (?, ?, ?)", [$location_id, $id, $unit]); }
		}
	}
	# -------------------------------------------------------
	/** Flags locations to recompute. Silent on failure: a missing table never prevents a save. */
	public static function flag(array $location_ids) : void {
		if (!self::installed()) { return; }
		try {
			$o_db = new Db();
			foreach (array_unique(array_filter(array_map('intval', $location_ids))) as $id) { $o_db->query("INSERT IGNORE INTO ".self::DIRTY." (location_id, queued_at) VALUES (?, ?)", [$id, time()]); }
		} catch (Throwable $e) {}
	}
	# -------------------------------------------------------
	/** Recomputes the flagged locations, oldest first. @return int locations recomputed */
	public function runDirty(int $limit) : int {
		if (!self::installed()) { return 0; }
		$qr = $this->db->query("SELECT location_id FROM ".self::DIRTY." ORDER BY queued_at, location_id LIMIT ".max(1, $limit));
		$done = 0; $loose = null;
		foreach (array_map('intval', $qr->getAllFieldValues('location_id') ?: []) as $location_id) {
			$loose = $loose ?? $this->looseByLocation();
			$this->db->query("DELETE FROM ".self::DIRTY." WHERE location_id = ?", [$location_id]);
			$this->compute($location_id, $loose);
			$done++;
		}
		return $done;
	}
	# -------------------------------------------------------
	public function dirtyCount() : int {
		$qr = $this->db->query("SELECT COUNT(*) c FROM ".self::DIRTY);
		return $qr->nextRow() ? (int)$qr->get('c') : 0;
	}
	# -------------------------------------------------------
	/** Flags the locations whose number of containers is not the one computed (a deletion sends no signal). @return int locations flagged */
	public function check() : int {
		$live = $this->containerCounts();
		$stored = [];
		$qr = $this->db->query("SELECT location_id, containers FROM ".self::VALUES." WHERE location_id > 0");
		while ($qr->nextRow()) { $stored[(int)$qr->get('location_id')] = (int)$qr->get('containers'); }
		$differ = [];
		foreach ($live as $id => $count) { if (($stored[$id] ?? 0) !== $count) { $differ[] = $id; } }
		foreach ($stored as $id => $count) { if ($count && !isset($live[$id])) { $differ[] = $id; } }
		// same check for the linear metres kept out of boxes: a figure typed on a fonds changes what its files count for
		$loose = $this->looseByLocation()['at'];
		$qr = $this->db->query("SELECT location_id, loose_ml, loose_records FROM ".self::VALUES." WHERE location_id > 0");
		while ($qr->nextRow()) {
			$id = (int)$qr->get('location_id'); $now = $loose[$id] ?? [];
			if ((sizeof($now) !== (int)$qr->get('loose_records')) || (abs(array_sum($now) - (float)$qr->get('loose_ml')) > 0.0005)) { $differ[] = $id; }
			unset($loose[$id]);
		}
		foreach (array_keys($loose) as $id) { $differ[] = $id; }
		self::flag($differ);
		return sizeof($differ);
	}
	# -------------------------------------------------------
	/** Full pass: every location. @return int locations computed */
	public function runAll() : int {
		$qr = $this->db->query("SELECT location_id FROM ca_storage_locations WHERE deleted = 0");
		$ids = array_map('intval', $qr->getAllFieldValues('location_id') ?: []);
		$loose = $this->looseByLocation();
		foreach ($ids as $id) { $this->compute($id, $loose); }
		// rows of locations that no longer exist
		$this->db->query("DELETE v FROM ".self::VALUES." v LEFT JOIN ca_storage_locations s ON s.location_id = v.location_id AND s.deleted = 0 WHERE v.location_id > 0 AND s.location_id IS NULL");
		$this->db->query("DELETE u FROM ".self::UNMEASURED." u LEFT JOIN ca_storage_locations s ON s.location_id = u.location_id AND s.deleted = 0 WHERE s.location_id IS NULL");
		$this->db->query("DELETE FROM ".self::DIRTY);
		$this->db->query("REPLACE INTO ".self::VALUES." (location_id, computed_at) VALUES (0, ?)", [time()]);
		return sizeof($ids);
	}
	# -------------------------------------------------------
	/** Time of the last full pass, 0 when none */
	public function lastFullRun() : int {
		$qr = $this->db->query("SELECT computed_at FROM ".self::VALUES." WHERE location_id = 0");
		return $qr->nextRow() ? (int)$qr->get('computed_at') : 0;
	}
	# -------------------------------------------------------
	# Reading
	# -------------------------------------------------------
	/**
	 * The whole tree with its totals: location_id => [
	 *   id, parent_id, name, children[], unit ('ml'|'m3'|''), own_unit, mixed (bool: units differ below),
	 *   occupied, capacity (float|null), capacity_state ('own'|'sum'|'partial'|'none'), with_capacity, of (children counted for a partial total),
	 *   unmeasured, containers, computed_at, percent (float|null)]
	 * Roots of the hierarchy are left out of the result as rows, their children are the top level: see roots().
	 */
	public function tree() : array {
		$nodes = [];
		$qr = $this->db->query("
			SELECT s.location_id, s.parent_id, s.`rank`, l.name FROM ca_storage_locations s
			LEFT JOIN ca_storage_location_labels l ON l.location_id = s.location_id AND l.is_preferred = 1
			WHERE s.deleted = 0 GROUP BY s.location_id ORDER BY s.parent_id, s.`rank`, l.name
		");
		while ($qr->nextRow()) {
			$nodes[(int)$qr->get('location_id')] = ['id' => (int)$qr->get('location_id'), 'parent_id' => (int)$qr->get('parent_id'), 'name' => (string)$qr->get('name'), 'children' => [],
				'own_unit' => '', 'own_capacity' => null, 'direct_ml' => 0.0, 'direct_m3' => 0.0, 'direct_unmeasured' => ['ml' => 0, 'm3' => 0], 'containers' => 0, 'computed_at' => 0, 'loose_ml' => 0.0];
		}
		foreach ($nodes as $id => $node) { if (isset($nodes[$node['parent_id']])) { $nodes[$node['parent_id']]['children'][] = $id; } }
		// unit and capacity typed on the locations
		$codes = array_flip(array_map('strval', (array)$this->settings['unit_codes']));	// code in the list => ml|m3
		if ($unit_element = $this->elementId($this->settings['unit_element'])) {
			$qr = $this->db->query("
				SELECT a.row_id, i.idno FROM ca_attributes a INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ?
				INNER JOIN ca_list_items i ON i.item_id = v.item_id WHERE a.table_num = 89
			", [$unit_element]);
			while ($qr->nextRow()) { $id = (int)$qr->get('row_id'); if (isset($nodes[$id], $codes[(string)$qr->get('idno')])) { $nodes[$id]['own_unit'] = $codes[(string)$qr->get('idno')]; } }
		}
		if ($capacity_element = $this->elementId($this->settings['capacity_element'])) {
			$qr = $this->db->query("
				SELECT a.row_id, v.value_decimal1, v.value_longtext1 FROM ca_attributes a
				INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ? WHERE a.table_num = 89
			", [$capacity_element]);
			while ($qr->nextRow()) {
				$id = (int)$qr->get('row_id'); $value = ($qr->get('value_decimal1') !== null) ? (float)$qr->get('value_decimal1') : (float)str_replace(',', '.', (string)$qr->get('value_longtext1'));
				if (isset($nodes[$id]) && ($value > 0)) { $nodes[$id]['own_capacity'] = $value; }
			}
		}
		if (self::installed()) {
			$qr = $this->db->query("SELECT * FROM ".self::VALUES." WHERE location_id > 0");
			while ($qr->nextRow()) {
				$id = (int)$qr->get('location_id'); if (!isset($nodes[$id])) { continue; }
				$nodes[$id]['direct_ml'] = (float)$qr->get('direct_ml'); $nodes[$id]['direct_m3'] = (float)$qr->get('direct_m3');
				$nodes[$id]['containers'] = (int)$qr->get('containers'); $nodes[$id]['computed_at'] = (int)$qr->get('computed_at');
				$nodes[$id]['loose_ml'] = (float)$qr->get('loose_ml');
			}
			$qr = $this->db->query("SELECT location_id, unit, COUNT(*) c FROM ".self::UNMEASURED." GROUP BY location_id, unit");
			while ($qr->nextRow()) { $id = (int)$qr->get('location_id'); if (isset($nodes[$id])) { $nodes[$id]['direct_unmeasured'][(string)$qr->get('unit')] = (int)$qr->get('c'); } }
		}
		// totals, from the top down for the unit, from the bottom up for the sums
		$roots = array_keys(array_filter($nodes, fn($n) => !isset($nodes[$n['parent_id']])));
		$walk = function(int $id, string $unit, int $depth) use (&$walk, &$nodes) {
			$node = &$nodes[$id];
			$node['unit'] = ($node['own_unit'] !== '') ? $node['own_unit'] : $unit;
			$unit = $node['unit'];
			$node['mixed'] = false;
			$node['occupied'] = ($unit !== '') ? $node['direct_'.$unit] : 0.0;
			$node['unmeasured'] = ($unit !== '') ? $node['direct_unmeasured'][$unit] : 0;
			$node['loose'] = ($unit === 'ml') ? $node['loose_ml'] : 0.0;
			$with = 0; $partial = 0; $sum = 0.0; $counted = 0;
			if ($depth < 30) {
				foreach ($node['children'] as $child_id) {
					$walk($child_id, $unit, $depth + 1);
					$child = $nodes[$child_id];
					$node['containers'] += $child['containers'];
					$node['computed_at'] = max($node['computed_at'], $child['computed_at']);
					// a level that gathers linear and cubic metres has no total of its own
					if (($child['unit'] !== $unit) || $child['mixed']) { if (($child['unit'] !== '') || $child['mixed']) { $node['mixed'] = true; } continue; }
					$node['occupied'] += $child['occupied']; $node['unmeasured'] += $child['unmeasured']; $node['loose'] += $child['loose'];
					$counted++;
					if (in_array($child['capacity_state'], ['own', 'sum'], true)) { $with++; $sum += $child['capacity']; }
					elseif ($child['capacity_state'] === 'partial') { $partial++; }	// "some capacity below", never a complete one
				}
			}
			// a capacity typed on a level wins over the sum of the levels below
			if ($node['own_capacity'] !== null) { $node['capacity'] = $node['own_capacity']; $node['capacity_state'] = 'own'; }
			elseif ($counted && ($with === $counted)) { $node['capacity'] = $sum; $node['capacity_state'] = 'sum'; }
			elseif (($with + $partial) > 0) { $node['capacity'] = null; $node['capacity_state'] = 'partial'; }
			else { $node['capacity'] = null; $node['capacity_state'] = 'none'; }
			$node['with_capacity'] = $with; $node['of'] = $counted;
			$node['percent'] = (($unit !== '') && !$node['mixed'] && ($node['capacity'] !== null) && ($node['capacity'] > 0)) ? ($node['occupied'] / $node['capacity'] * 100) : null;
			unset($node);
		};
		foreach ($roots as $root) { $walk($root, '', 0); }
		return $nodes;
	}
	# -------------------------------------------------------
	# Forecast
	# -------------------------------------------------------
	/** Start of a date value (historic timestamp year.MMDDhhmmss) as a day "Ymd" */
	private static function day(float $historic) : int {
		[$year, $rest] = explode('.', sprintf('%.10F', $historic));
		return ((int)$year * 10000) + (max(1, (int)substr($rest, 0, 2)) * 100) + max(1, (int)substr($rest, 2, 2));
	}
	# -------------------------------------------------------
	/**
	 * Exits planned up to a day (Ymd): what the containers of the records concerned take where they are now.
	 * @return array ['locations' => [location_id => ['ml' => float, 'm3' => float]], 'records' => [[table, id, idno, name, day, ml, m3, containers], ...]]
	 */
	public function plannedExits(int $until) : array {
		$out = ['locations' => [], 'records' => []];
		if (!sizeof($container_types = $this->containerTypeIds()) || !($location_rel = $this->locationTypeId())) { return $out; }
		foreach ((array)$this->settings['planned_exits'] as $source) {
			if (is_array($source) && (($source['table'] ?? '') === 'ca_objects')) { $this->objectExits($source, $until, $container_types, $location_rel, $out); continue; }
			if (!is_array($source) || (($source['table'] ?? '') !== 'ca_collections') || !($element_id = $this->elementId(trim((string)($source['date_element'] ?? ''))))) { continue; }
			$params = [$element_id]; $where = '';
			$codes = array_values(array_filter(array_map('strval', (array)($source['types'] ?? [])), 'strlen'));
			if (sizeof($codes)) {
				$type_ids = array_values(array_filter(array_map(fn($code) => (int)caGetListItemID('collection_types', $code), $codes)));
				if (!sizeof($type_ids)) { continue; }
				$where = ' AND c.type_id IN (?)'; $params[] = $type_ids;
			}
			$qr = $this->db->query("
				SELECT c.collection_id, c.idno, MIN(l.name) name, MIN(v.value_decimal1) starts FROM ca_attributes a
				INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ? AND v.value_decimal1 IS NOT NULL
				INNER JOIN ca_collections c ON c.collection_id = a.row_id AND c.deleted = 0
				LEFT JOIN ca_collection_labels l ON l.collection_id = c.collection_id AND l.is_preferred = 1
				WHERE a.table_num = 13{$where} GROUP BY c.collection_id ORDER BY starts, c.idno
			", $params);
			$rel_sql = ''; $rel_params = [];
			if (($rel_code = trim((string)($source['relationship'] ?? ''))) !== '') {
				if (!($rel_id = $this->relationshipTypeId('ca_objects_x_collections', $rel_code))) { continue; }
				$rel_sql = ' AND x.type_id = ?'; $rel_params[] = $rel_id;
			}
			while ($qr->nextRow()) {
				$day = self::day((float)$qr->get('starts'));
				if ($day > $until) { continue; }
				$qc = $this->db->query("
					SELECT DISTINCT o.object_id FROM ca_objects_x_collections x INNER JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0 AND o.type_id IN (?)
					WHERE x.collection_id = ?{$rel_sql}
				", array_merge([$container_types, (int)$qr->get('collection_id')], $rel_params));
				$ids = array_map('intval', $qc->getAllFieldValues('object_id') ?: []);
				$record = ['table' => 'ca_collections', 'id' => (int)$qr->get('collection_id'), 'idno' => (string)$qr->get('idno'), 'name' => (string)$qr->get('name'), 'day' => $day, 'ml' => 0.0, 'm3' => 0.0, 'containers' => sizeof($ids)];
				if (sizeof($ids)) {
					// a container held in a container that stays frees nothing
					if ($content_rel = $this->contentTypeId()) {
						$qh = $this->db->query("SELECT object_left_id, object_right_id FROM ca_objects_x_objects WHERE type_id = ? AND object_left_id IN (?)", [$content_rel, $ids]);
						$stays = [];
						while ($qh->nextRow()) { if (!in_array((int)$qh->get('object_right_id'), $ids, true)) { $stays[(int)$qh->get('object_left_id')] = true; } }
						$ids = array_values(array_filter($ids, fn($id) => !isset($stays[$id])));
					}
					$by_location = [];
					if (sizeof($ids)) {
						$ql = $this->db->query("SELECT x.object_id, x.location_id FROM ca_objects_x_storage_locations x WHERE x.object_id IN (?) AND x.type_id = ? AND ".$this->latestEntry(), [$ids, $location_rel]);
						while ($ql->nextRow()) { $by_location[(int)$ql->get('location_id')][] = (int)$ql->get('object_id'); }
					}
					foreach ($by_location as $location_id => $there) {
						$measure = $this->measureSet($there);
						foreach (['ml', 'm3'] as $unit) {
							$out['locations'][$location_id][$unit] = (float)($out['locations'][$location_id][$unit] ?? 0) + (float)$measure[$unit];
							$record[$unit] += (float)$measure[$unit];
						}
					}
				}
				$out['records'][] = $record;
			}
		}
		return $out;
	}
	# -------------------------------------------------------
	/**
	 * Exits planned from records of ca_objects that carry a due date (archives: retention periods), added to $out.
	 * A container frees its place only when everything it holds leaves: each of its contents carries a due date
	 * up to the day, and the fate asked for when the source names one. One row per container freed.
	 */
	private function objectExits(array $source, int $until, array $container_types, int $location_rel, array &$out) : void {
		if (!($date_id = $this->elementId(trim((string)($source['date_element'] ?? '')))) || !($content_rel = $this->contentTypeId())) { return; }
		$params = [$date_id]; $where = '';
		$codes = array_values(array_filter(array_map('strval', (array)($source['types'] ?? [])), 'strlen'));
		if (sizeof($codes)) {
			$type_ids = array_values(array_filter(array_map(fn($code) => (int)caGetListItemID('object_types', $code), $codes)));
			if (!sizeof($type_ids)) { return; }
			$where = ' AND o.type_id IN (?)'; $params[] = $type_ids;
		}
		$qr = $this->db->query("
			SELECT o.object_id, MIN(v.value_decimal1) starts FROM ca_attributes a
			INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ? AND v.value_decimal1 IS NOT NULL
			INNER JOIN ca_objects o ON o.object_id = a.row_id AND o.deleted = 0
			WHERE a.table_num = 57{$where} GROUP BY o.object_id
		", $params);
		$leaving = [];
		while ($qr->nextRow()) { if (($day = self::day((float)$qr->get('starts'))) <= $until) { $leaving[(int)$qr->get('object_id')] = $day; } }
		// only the records whose fate is one of those named leave (a record kept for ever frees nothing)
		$fates = array_values(array_filter(array_map('strval', (array)($source['fate_values'] ?? [])), 'strlen'));
		if (sizeof($leaving) && sizeof($fates) && ($fate_id = $this->elementId(trim((string)($source['fate_element'] ?? ''))))) {
			$with_fate = [];
			foreach (array_chunk(array_keys($leaving), 5000) as $chunk) {
				$qf = $this->db->query("
					SELECT DISTINCT a.row_id FROM ca_attributes a
					INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ?
					INNER JOIN ca_list_items i ON i.item_id = v.item_id AND i.idno IN (?)
					WHERE a.table_num = 57 AND a.row_id IN (?)
				", [$fate_id, $fates, $chunk]);
				foreach ($qf->getAllFieldValues('row_id') ?: [] as $id) { $with_fate[(int)$id] = true; }
			}
			$leaving = array_intersect_key($leaving, $with_fate);
		}
		if (!sizeof($leaving)) { return; }
		// containers that hold at least one record leaving, with everything they hold
		$held = [];
		foreach (array_chunk(array_keys($leaving), 5000) as $chunk) {
			$qb = $this->db->query("
				SELECT DISTINCT x.object_right_id FROM ca_objects_x_objects x
				INNER JOIN ca_objects b ON b.object_id = x.object_right_id AND b.deleted = 0 AND b.type_id IN (?)
				WHERE x.type_id = ? AND x.object_left_id IN (?)
			", [$container_types, $content_rel, $chunk]);
			foreach ($qb->getAllFieldValues('object_right_id') ?: [] as $id) { $held[(int)$id] = []; }
		}
		if (!sizeof($held)) { return; }
		foreach (array_chunk(array_keys($held), 5000) as $chunk) {
			$qc = $this->db->query("
				SELECT x.object_right_id, x.object_left_id FROM ca_objects_x_objects x
				INNER JOIN ca_objects c ON c.object_id = x.object_left_id AND c.deleted = 0
				WHERE x.type_id = ? AND x.object_right_id IN (?)
			", [$content_rel, $chunk]);
			while ($qc->nextRow()) { $held[(int)$qc->get('object_right_id')][] = (int)$qc->get('object_left_id'); }
		}
		$freed = [];
		foreach ($held as $container_id => $contents) {
			$day = 0;
			foreach ($contents as $id) { if (!isset($leaving[$id])) { continue 2; } $day = max($day, $leaving[$id]); }
			$freed[$container_id] = $day;
		}
		if (!sizeof($freed)) { return; }
		// a container held in a container that stays frees nothing
		$qh = $this->db->query("SELECT object_left_id, object_right_id FROM ca_objects_x_objects WHERE type_id = ? AND object_left_id IN (?)", [$content_rel, array_keys($freed)]);
		while ($qh->nextRow()) { if (!isset($freed[(int)$qh->get('object_right_id')])) { unset($freed[(int)$qh->get('object_left_id')]); } }
		if (!sizeof($freed)) { return; }
		$location_of = [];
		$ql = $this->db->query("SELECT x.object_id, x.location_id FROM ca_objects_x_storage_locations x WHERE x.object_id IN (?) AND x.type_id = ? AND ".$this->latestEntry(), [array_keys($freed), $location_rel]);
		while ($ql->nextRow()) { $location_of[(int)$ql->get('object_id')] = (int)$ql->get('location_id'); }
		$names = [];
		$qn = $this->db->query("SELECT o.object_id, o.idno, MIN(l.name) name FROM ca_objects o LEFT JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1 WHERE o.object_id IN (?) GROUP BY o.object_id", [array_keys($freed)]);
		while ($qn->nextRow()) { $names[(int)$qn->get('object_id')] = [(string)$qn->get('idno'), (string)$qn->get('name')]; }
		asort($freed);
		foreach ($freed as $container_id => $day) {
			$record = ['table' => 'ca_objects', 'id' => $container_id, 'idno' => $names[$container_id][0] ?? '', 'name' => $names[$container_id][1] ?? '', 'day' => $day, 'ml' => 0.0, 'm3' => 0.0, 'containers' => 1];
			if (isset($location_of[$container_id])) {
				$measure = $this->measureSet([$container_id]); $location_id = $location_of[$container_id];
				foreach (['ml', 'm3'] as $unit) {
					$out['locations'][$location_id][$unit] = (float)($out['locations'][$location_id][$unit] ?? 0) + (float)$measure[$unit];
					$record[$unit] += (float)$measure[$unit];
				}
			}
			$out['records'][] = $record;
		}
	}
	# -------------------------------------------------------
	/**
	 * Forecast at a day (Ymd): taken today + entries announced up to that day - exits planned up to that day.
	 * $entries: entries not received yet, each ['planned' (Ymd|null), 'quantity' (float|null), 'unit' ('ml'|'m3'|''), 'location_id' (int), ...].
	 * @return array ['nodes' => tree() with incoming, outgoing, forecast, forecast_percent on each node,
	 *   'counted' => entries added to a location, 'unplaced' => entries without a location, 'unquantified' => entries without quantity or unit,
	 *   'other_unit' => entries whose unit is not that of their location, 'later' => entries planned after the day, 'undated' => number of counted entries without a planned date,
	 *   'exits' => plannedExits()['records']]
	 */
	public function forecast(int $until, array $entries) : array {
		$nodes = $this->tree();
		foreach ($nodes as $id => $node) { $nodes[$id]['incoming'] = 0.0; $nodes[$id]['outgoing'] = 0.0; }
		// what is added to a location is added to the levels above that count it in their own total
		$add = function(int $id, string $key, float $amount) use (&$nodes) : void {
			$guard = 0;
			while (isset($nodes[$id]) && ($guard++ < 30)) {
				$nodes[$id][$key] += $amount;
				$parent_id = $nodes[$id]['parent_id'];
				if (!isset($nodes[$parent_id]) || ($nodes[$parent_id]['unit'] !== $nodes[$id]['unit']) || $nodes[$id]['mixed']) { break; }
				$id = $parent_id;
			}
		};
		$out = ['counted' => [], 'unplaced' => [], 'unquantified' => [], 'other_unit' => [], 'later' => [], 'undated' => 0];
		foreach ($entries as $entry) {
			if (($entry['planned'] !== null) && ((int)$entry['planned'] > $until)) { $out['later'][] = $entry; continue; }
			if (($entry['quantity'] === null) || ((float)$entry['quantity'] <= 0) || ($entry['unit'] === '')) { $out['unquantified'][] = $entry; continue; }
			$location_id = (int)$entry['location_id'];
			if (!$location_id || !isset($nodes[$location_id])) { $out['unplaced'][] = $entry; continue; }
			if ($nodes[$location_id]['unit'] !== $entry['unit']) { $out['other_unit'][] = $entry; continue; }
			$add($location_id, 'incoming', (float)$entry['quantity']);
			$out['counted'][] = $entry;
			if ($entry['planned'] === null) { $out['undated']++; }
		}
		$exits = $this->plannedExits($until);
		foreach ($exits['locations'] as $location_id => $amounts) {
			if (isset($nodes[$location_id]) && (($unit = $nodes[$location_id]['unit']) !== '') && ($amounts[$unit] > 0)) { $add((int)$location_id, 'outgoing', (float)$amounts[$unit]); }
		}
		foreach ($nodes as $id => $node) {
			$nodes[$id]['forecast'] = max(0.0, (float)$node['occupied'] + $node['incoming'] - $node['outgoing']);
			$nodes[$id]['forecast_percent'] = (($node['unit'] !== '') && !$node['mixed'] && ($node['capacity'] !== null) && ($node['capacity'] > 0)) ? ($nodes[$id]['forecast'] / $node['capacity'] * 100) : null;
		}
		return ['nodes' => $nodes, 'exits' => $exits['records']] + $out;
	}
	# -------------------------------------------------------
	/**
	 * Branches where no unit is filled in, on the location nor above nor below: nothing can be measured there.
	 * @return array top location of each branch => number of locations in the branch
	 */
	public static function withoutUnit(array $nodes) : array {
		$out = [];
		$measured = function(int $id, int $depth=0) use (&$measured, $nodes) : bool {
			if ($nodes[$id]['unit'] !== '') { return true; }
			if ($depth < 30) { foreach ($nodes[$id]['children'] as $child) { if ($measured($child, $depth + 1)) { return true; } } }
			return false;
		};
		$size = function(int $id, int $depth=0) use (&$size, $nodes) : int {
			$n = 1;
			if ($depth < 30) { foreach ($nodes[$id]['children'] as $child) { $n += $size($child, $depth + 1); } }
			return $n;
		};
		$walk = function(array $ids, int $depth) use (&$walk, &$out, $measured, $size, $nodes) {
			foreach ($ids as $id) {
				if (!$measured($id)) { $out[$id] = $size($id); continue; }
				if ($depth < 30) { $walk($nodes[$id]['children'], $depth + 1); }
			}
		};
		$walk(self::top($nodes), 0);
		return $out;
	}
	# -------------------------------------------------------
	/** Top level shown: the children of the root(s) of the hierarchy */
	public static function top(array $nodes) : array {
		$out = [];
		foreach ($nodes as $node) { if (!isset($nodes[$node['parent_id']])) { $out = array_merge($out, $node['children']); } }
		return $out;
	}
	# -------------------------------------------------------
	/** "Building ➜ Room ➜ Shelf", the root left out */
	public static function path(array $nodes, int $id) : string {
		$names = []; $guard = 0;
		while (isset($nodes[$id]) && ($guard++ < 30)) { if (isset($nodes[$nodes[$id]['parent_id']])) { array_unshift($names, $nodes[$id]['name']); } $id = $nodes[$id]['parent_id']; }
		return join(' ➜ ', $names);
	}
	# -------------------------------------------------------
	/** 'none' (no rate), 'ok', 'warning' or 'alert' */
	public function level(?float $percent) : string {
		if ($percent === null) { return 'none'; }
		if ($percent >= (float)$this->settings['alert_threshold']) { return 'alert'; }
		return ($percent >= (float)$this->settings['warning_threshold']) ? 'warning' : 'ok';
	}
	# -------------------------------------------------------
	/** Locations at or above the alert threshold, fullest first: [node, ...] */
	public function saturated(array $nodes) : array {
		$out = array_values(array_filter($nodes, fn($n) => ($n['percent'] ?? null) !== null && ($this->level($n['percent']) === 'alert')));
		usort($out, fn($a, $b) => $b['percent'] <=> $a['percent']);
		return $out;
	}
	# -------------------------------------------------------
	/** Containers without measure in a location and below, for its unit: [[object_id, idno, name, location_id], ...] */
	public function unmeasured(array $nodes, int $location_id, int $limit=500) : array {
		if (!isset($nodes[$location_id]) || (($unit = $nodes[$location_id]['unit']) === '')) { return []; }
		$ids = []; $todo = [$location_id];
		while (sizeof($todo)) {
			$id = array_pop($todo);
			// same reach as the total: the levels below that share the unit
			if (($id !== $location_id) && (($nodes[$id]['unit'] !== $unit) || $nodes[$id]['mixed'])) { continue; }
			$ids[] = $id;
			foreach ($nodes[$id]['children'] as $child) { $todo[] = $child; }
		}
		$qr = $this->db->query("
			SELECT u.object_id, u.location_id, o.idno, l.name FROM ".self::UNMEASURED." u
			INNER JOIN ca_objects o ON o.object_id = u.object_id AND o.deleted = 0
			LEFT JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
			WHERE u.unit = ? AND u.location_id IN (?) GROUP BY u.object_id ORDER BY o.idno LIMIT ".max(1, $limit)
		, [$unit, $ids]);
		$out = [];
		while ($qr->nextRow()) { $out[] = ['object_id' => (int)$qr->get('object_id'), 'idno' => (string)$qr->get('idno'), 'name' => (string)$qr->get('name'), 'location_id' => (int)$qr->get('location_id')]; }
		return $out;
	}
	# -------------------------------------------------------
	/** "0,8", "12,35", "1 250": a quantity the way it is read, three decimals at most for small volumes */
	public static function number(float $value) : string {
		$decimals = (abs($value) < 1 && $value != 0) ? 3 : 2;
		$s = number_format($value, $decimals, ',', ' ');
		return (strpos($s, ',') !== false) ? rtrim(rtrim($s, '0'), ',') : $s;
	}
	# -------------------------------------------------------
	public static function unitLabel(string $unit) : string { return ($unit === 'm3') ? 'm³' : 'ml'; }
	# -------------------------------------------------------
}
