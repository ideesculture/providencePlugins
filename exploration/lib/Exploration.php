<?php
/**
 * exploration: rooms (storage locations whose georeference is an outline), the objects they hold, the objects
 * to watch among them. Read only: nothing is ever saved by this class.
 */
class Exploration {
	# -------------------------------------------------------
	/** @var Db */
	private $db;
	/** @var array */
	private $settings;
	/** @var array|null room id => [object ids], computed once per request */
	private $objects = null;
	/** @var int|null */
	private $unlocated = null;
	# -------------------------------------------------------
	public function __construct(array $settings) {
		$this->settings = $settings;
		$this->db = new Db();
	}
	# -------------------------------------------------------
	/** The mapping plugin of the fork when it is the one the application uses, null otherwise */
	public static function engine() {
		$class = 'WLPlugGeographicMap'.preg_replace('![^A-Za-z0-9_]!', '', (string)Configuration::load()->get('mapping_plugin'));
		if ($class !== 'WLPlugGeographicMapMapLibreIDC') { return null; }
		if (!class_exists($class)) { @include_once(__CA_LIB_DIR__.'/Plugins/GeographicMap/MapLibreIDC.php'); }
		return class_exists($class) ? new $class() : null;
	}
	# -------------------------------------------------------
	/** Layers of the database (tile background and plans), as the mapping plugin gives them */
	public function layers(string $base_path) : array {
		return ($engine = self::engine()) ? $engine->layers($base_path) : [];
	}
	# -------------------------------------------------------
	private function elementId(string $code) : int {
		return strlen($code) ? (int)ca_metadata_elements::getElementID($code) : 0;
	}
	# -------------------------------------------------------
	/** Rings of a stored Geocode value: [[[lat, lng], ...], ...]; only outlines of three points and more are kept */
	public static function rings(string $value) : array {
		$rings = [];
		foreach(explode(':', $value) as $shape) {
			$points = [];
			foreach(explode(';', $shape) as $point) {
				if (!preg_match('!^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$!', $point, $m)) { $points = []; break; }
				$points[] = [(float)$m[1], (float)$m[2]];
			}
			if (sizeof($points) >= 3) { $rings[] = $points; }
		}
		return $rings;
	}
	# -------------------------------------------------------
	/**
	 * Rooms: location_id => [id, name, parent_id, left, right, plan (layer code|null), rings, inner (code of the plan
	 * its sub-rooms are drawn on, when it is another one)]
	 */
	public function rooms(array $layers) : array {
		static $cache = null;
		if ($cache !== null) { return $cache; }
		$rooms = [];
		if (!($element_id = $this->elementId($this->settings['georeference_element']))) { return $cache = []; }
		$qr = $this->db->query("
			SELECT s.location_id, s.parent_id, s.hier_left, s.hier_right, l.name, v.value_longtext1, v.value_longtext2
			FROM ca_attributes a
			INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ?
			INNER JOIN ca_storage_locations s ON s.location_id = a.row_id AND s.deleted = 0
			LEFT JOIN ca_storage_location_labels l ON l.location_id = s.location_id AND l.is_preferred = 1
			WHERE a.table_num = 89 AND a.element_id = ? ORDER BY s.hier_left, a.attribute_id
		", [$element_id, $element_id]);
		while($qr->nextRow()) {
			$id = (int)$qr->get('location_id');
			if (!sizeof($rings = self::rings((string)$qr->get('value_longtext2')))) { continue; }
			if (isset($rooms[$id])) { $rooms[$id]['rings'] = array_merge($rooms[$id]['rings'], $rings); continue; }
			$name = (string)$qr->get('name');
			// the plan is named at the end of the label of the georeference, else at the end of the name of the location
			$plan = WLPlugGeographicMapMapLibreIDC::layerOfLabel((string)$qr->get('value_longtext1'), $layers) ?: WLPlugGeographicMapMapLibreIDC::layerOfLabel($name, $layers);
			$rooms[$id] = ['id' => $id, 'name' => $name, 'parent_id' => (int)$qr->get('parent_id'), 'left' => (float)$qr->get('hier_left'), 'right' => (float)$qr->get('hier_right'),
				'plan' => $plan, 'rings' => $rings, 'inner' => null];
		}
		// inner plan: the rooms under a room are drawn on another plan
		foreach($rooms as $id => $room) {
			foreach($rooms as $other) {
				if (($other['left'] > $room['left']) && ($other['right'] < $room['right']) && $other['plan'] && ($other['plan'] !== $room['plan'])) { $rooms[$id]['inner'] = $other['plan']; break; }
			}
		}
		return $cache = $rooms;
	}
	# -------------------------------------------------------
	/** Ids of the object types counted, empty for all */
	private function objectTypeIds() : array {
		$ids = [];
		if (sizeof($this->settings['object_types'])) {
			$t_list = new ca_lists();
			foreach($this->settings['object_types'] as $code) { if ($id = (int)$t_list->getItemIDFromList('object_types', $code)) { $ids[] = $id; } }
			if (!sizeof($ids)) { $ids = [0]; }
		}
		return $ids;
	}
	# -------------------------------------------------------
	private function relationshipTypeId(string $table, string $code) : int {
		if (!strlen($code)) { return 0; }
		$qr = $this->db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND type_code = ?", [(int)Datamodel::getTableNum($table), $code]);
		return $qr->nextRow() ? (int)$qr->get('type_id') : 0;
	}
	# -------------------------------------------------------
	/** Is the point inside the ring? (even-odd rule) */
	public static function inside(float $lat, float $lng, array $ring) : bool {
		$in = false; $n = sizeof($ring);
		for($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
			[$yi, $xi] = $ring[$i]; [$yj, $xj] = $ring[$j];
			if ((($yi > $lat) !== ($yj > $lat)) && ($lng < (($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12)) + $xi)) { $in = !$in; }
		}
		return $in;
	}
	# -------------------------------------------------------
	/** Objects of each room, following the mode of the database: room id => [object ids] */
	public function objectsByRoom(array $layers) : array {
		if ($this->objects !== null) { return $this->objects; }
		$rooms = $this->rooms($layers);
		$out = array_fill_keys(array_keys($rooms), []);
		$types = $this->objectTypeIds();
		$type_sql = sizeof($types) ? " AND o.type_id IN (".join(',', array_map('intval', $types)).")" : "";
		$qr = $this->db->query("SELECT COUNT(*) c FROM ca_objects o WHERE o.deleted = 0".$type_sql);
		$total = $qr->nextRow() ? (int)$qr->get('c') : 0;
		$located = 0;

		if ($this->settings['mode'] === 'contour') {
			$with = [];
			if ($element_id = $this->elementId($this->settings['georeference_element'])) {
				$qr = $this->db->query("
					SELECT a.row_id, v.value_longtext1, v.value_decimal1, v.value_decimal2 FROM ca_attributes a
					INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ?
					INNER JOIN ca_objects o ON o.object_id = a.row_id AND o.deleted = 0".$type_sql."
					WHERE a.table_num = 57 AND a.element_id = ? AND v.value_decimal1 IS NOT NULL
				", [$element_id, $element_id]);
				while($qr->nextRow()) {
					$id = (int)$qr->get('row_id'); $with[$id] = true;
					$plan = WLPlugGeographicMapMapLibreIDC::layerOfLabel((string)$qr->get('value_longtext1'), $layers);
					$lat = (float)$qr->get('value_decimal1'); $lng = (float)$qr->get('value_decimal2');
					foreach($rooms as $room_id => $room) {
						// two floors share their coordinates: only the points of the plan of the room count
						if ($room['plan'] !== $plan) { continue; }
						foreach($room['rings'] as $ring) { if (self::inside($lat, $lng, $ring)) { $out[$room_id][$id] = $id; break; } }
					}
				}
			}
			$located = sizeof($with);
		} else {
			// latest location of each object
			$rel = $this->relationshipTypeId('ca_objects_x_storage_locations', $this->settings['location_relationship']);
			$qr = $this->db->query("
				SELECT x.object_id, x.location_id FROM ca_objects_x_storage_locations x
				INNER JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
				INNER JOIN ca_storage_locations s ON s.location_id = x.location_id AND s.deleted = 0
				".($rel ? "WHERE x.type_id = ".(int)$rel : "")."
				ORDER BY x.object_id, (x.sdatetime IS NULL), x.sdatetime DESC, x.relation_id DESC
			");
			$at = [];
			while($qr->nextRow()) { $id = (int)$qr->get('object_id'); if (!isset($at[$id])) { $at[$id] = (int)$qr->get('location_id'); } }
			// an object without a location of its own is where its container is
			if ($content = $this->relationshipTypeId('ca_objects_x_objects', $this->settings['content_relationship'])) {
				$holder = [];
				$qr = $this->db->query("SELECT x.object_left_id, x.object_right_id FROM ca_objects_x_objects x INNER JOIN ca_objects o ON o.object_id = x.object_left_id AND o.deleted = 0 WHERE x.type_id = ?", [$content]);
				while($qr->nextRow()) { $holder[(int)$qr->get('object_left_id')] = (int)$qr->get('object_right_id'); }
				foreach($holder as $id => $container) {
					if (isset($at[$id])) { continue; }
					for($depth = 0; ($depth < 6) && $container; $depth++) {
						if (isset($at[$container])) { $at[$id] = $at[$container]; break; }
						$container = $holder[$container] ?? 0;
					}
				}
			}
			// only the object types counted are kept
			if (sizeof($types) && sizeof($at)) {
				$keep = [];
				foreach(array_chunk(array_keys($at), 5000) as $chunk) {
					$qr = $this->db->query("SELECT object_id FROM ca_objects WHERE object_id IN (?) AND type_id IN (?)", [$chunk, $types]);
					foreach($qr->getAllFieldValues('object_id') ?: [] as $id) { $keep[(int)$id] = true; }
				}
				$at = array_intersect_key($at, $keep);
			}
			$located = sizeof($at);
			// rooms of each location: the room itself and the rooms above it
			$of = [];
			if (sizeof($rooms)) {
				$qr = $this->db->query("SELECT location_id, hier_left FROM ca_storage_locations WHERE deleted = 0");
				while($qr->nextRow()) {
					$left = (float)$qr->get('hier_left');
					foreach($rooms as $room_id => $room) { if (($left >= $room['left']) && ($left < $room['right'])) { $of[(int)$qr->get('location_id')][] = $room_id; } }
				}
			}
			foreach($at as $id => $location_id) { foreach($of[$location_id] ?? [] as $room_id) { $out[$room_id][$id] = $id; } }
		}
		$this->unlocated = max(0, $total - $located);
		return $this->objects = array_map('array_values', $out);
	}
	# -------------------------------------------------------
	/** Number of objects with no place: no location (mode "emplacement") or no georeference (mode "contour") */
	public function unlocated(array $layers) : int {
		$this->objectsByRoom($layers);
		return (int)$this->unlocated;
	}
	# -------------------------------------------------------
	/**
	 * Occupation of the rooms, from the occupation plugin when it is installed and enabled:
	 * location_id => ['percent' => float, 'level' => ok|warning|alert, 'text' => "3,9 m³ sur 10 m³"]
	 */
	public function rates(array $ids) : array {
		$path = __CA_APP_DIR__.'/plugins/occupation';
		if (!sizeof($ids) || !file_exists($path.'/occupationPlugin.php') || !file_exists($path.'/lib/Occupation.php')) { return []; }
		require_once($path.'/occupationPlugin.php');
		$settings = occupationPlugin::settings($path);
		if (!$settings['enabled']) { return []; }
		require_once($path.'/lib/Occupation.php');
		if (!Occupation::installed()) { return []; }
		$engine = new Occupation($settings);
		$nodes = $engine->tree();
		$out = [];
		foreach($ids as $id) {
			if (!isset($nodes[$id]) || !isset($nodes[$id]['percent']) || ($nodes[$id]['percent'] === null)) { continue; }
			$node = $nodes[$id]; $unit = Occupation::unitLabel((string)$node['unit']);
			$out[$id] = ['percent' => round((float)$node['percent'], 1), 'level' => $engine->level((float)$node['percent']),
				'text' => Occupation::number((float)$node['occupied']).' '.$unit.' / '.Occupation::number((float)$node['capacity']).' '.$unit];
		}
		return $out;
	}
	# -------------------------------------------------------
	/** Objects to watch among these: object_id => [labels of the rules that name it] */
	public function watched(array $ids) : array {
		$out = [];
		if (!sizeof($ids)) { return $out; }
		$linking = ['ca_loans' => ['ca_loans_x_objects', 'loan_id', 133], 'ca_occurrences' => ['ca_objects_x_occurrences', 'occurrence_id', 67], 'ca_movements' => ['ca_movements_x_objects', 'movement_id', 137]];
		$t_list = new ca_lists();
		foreach($this->settings['watch'] as $code => $rule) {
			if (!is_array($rule)) { continue; }
			$label = (string)($rule['label'] ?? $code);
			$found = [];
			if (strlen($element = (string)($rule['element'] ?? '')) && ($element_id = $this->elementId($element)) && is_array($rule['values'] ?? null) && sizeof($rule['values'])) {
				foreach(array_chunk($ids, 5000) as $chunk) {
					$qr = $this->db->query("
						SELECT DISTINCT a.row_id, v.item_id FROM ca_attributes a INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ?
						INNER JOIN ca_list_items i ON i.item_id = v.item_id WHERE a.table_num = 57 AND a.row_id IN (?) AND i.idno IN (?)
					", [$element_id, $chunk, array_map('strval', $rule['values'])]);
					// the reason shown is the value itself ("En prêt"), not the name of the field
					while($qr->nextRow()) { $found[(int)$qr->get('row_id')] = (string)($t_list->getItemForDisplayByItemID((int)$qr->get('item_id')) ?: $label); }
				}
			} elseif (isset($linking[$table = (string)($rule['table'] ?? '')]) && ($status_id = $this->elementId((string)($rule['status_element'] ?? ''))) && is_array($rule['statuses'] ?? null) && sizeof($rule['statuses'])) {
				[$rel_table, $key, $table_num] = $linking[$table];
				$type_ids = [];
				$list_code = Datamodel::getInstance($table, true)->getTypeListCode();
				foreach((array)($rule['types'] ?? []) as $type) { if ($type_id = (int)$t_list->getItemIDFromList($list_code, (string)$type)) { $type_ids[] = $type_id; } }
				if (sizeof((array)($rule['types'] ?? [])) && !sizeof($type_ids)) { continue; }
				foreach(array_chunk($ids, 5000) as $chunk) {
					$qr = $this->db->query("
						SELECT DISTINCT x.object_id FROM {$rel_table} x
						INNER JOIN {$table} t ON t.{$key} = x.{$key} AND t.deleted = 0".(sizeof($type_ids) ? " AND t.type_id IN (".join(',', $type_ids).")" : "")."
						INNER JOIN ca_attributes a ON a.table_num = {$table_num} AND a.row_id = t.{$key}
						INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ?
						INNER JOIN ca_list_items i ON i.item_id = v.item_id
						WHERE x.object_id IN (?) AND i.idno IN (?)
					", [$status_id, $chunk, array_map('strval', $rule['statuses'])]);
					foreach($qr->getAllFieldValues('object_id') ?: [] as $id) { $found[(int)$id] = true; }
				}
			}
			foreach($found as $id => $reason) { $out[$id][] = is_string($reason) ? $reason : $label; }
		}
		return $out;
	}
	# -------------------------------------------------------
	/** Everything the map needs: rooms with their plan, outline, number of objects and occupation */
	public function mapData(array $layers) : array {
		$rooms = $this->rooms($layers);
		$objects = $this->objectsByRoom($layers);
		$rates = $this->rates(array_keys($rooms));
		$out = [];
		foreach($rooms as $id => $room) {
			$watched = $this->watched($objects[$id] ?? []);
			$out[] = ['id' => $id, 'name' => $room['name'], 'plan' => $room['plan'], 'inner' => $room['inner'],
				'rings' => array_map(fn($ring) => array_map(fn($p) => [$p[1], $p[0]], $ring), $room['rings']),	// [lng, lat] for the map
				'count' => sizeof($objects[$id] ?? []), 'watched' => sizeof($watched),
				'percent' => $rates[$id]['percent'] ?? null, 'level' => $rates[$id]['level'] ?? null, 'occupation' => $rates[$id]['text'] ?? null];
		}
		return $out;
	}
	# -------------------------------------------------------
}
