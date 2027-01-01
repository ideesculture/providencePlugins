<?php
/**
 * Entries announced and received, read from object lots and from the lines of a repeatable block.
 * Nothing is stored by the plugin: every figure is read from the records.
 */
class Entrees {
	# -------------------------------------------------------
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
	/** Engine of the occupation plugin, which holds the rules of measure; null when the plugin is not there */
	public static function occupation() : ?Occupation {
		static $engine = false;
		if ($engine === false) {
			$engine = null;
			$path = __CA_APP_DIR__.'/plugins/occupation';
			if (file_exists($path.'/lib/Occupation.php') && file_exists($path.'/occupationPlugin.php')) {
				require_once($path.'/occupationPlugin.php');
				require_once($path.'/lib/Occupation.php');
				$settings = occupationPlugin::settings($path);
				if (!empty($settings['enabled']) && method_exists('Occupation', 'measureSet')) { $engine = new Occupation($settings); }
			}
		}
		return $engine;
	}
	# -------------------------------------------------------
	# Settings
	# -------------------------------------------------------
	/** Settings of a table: ['kind' => 'record'|'block'] + its keys, or null when the table carries no entry */
	public function source(string $table) : ?array {
		if (($table === 'ca_object_lots') && is_array($s = $this->settings['records'][$table] ?? null)) { return ['kind' => 'record'] + $s; }
		if (($table === 'ca_collections') && is_array($s = $this->settings['blocks'][$table] ?? null) && !empty($s['container'])) { return ['kind' => 'block'] + $s; }
		return null;
	}
	# -------------------------------------------------------
	/** @return string[] tables that carry entries */
	public function tables() : array {
		return array_values(array_filter(['ca_object_lots', 'ca_collections'], fn($t) => $this->source($t) !== null));
	}
	# -------------------------------------------------------
	/** Type ids of a source; [] when every type carries entries, null when none of the codes exists */
	private function typeIds(string $table, array $source) : ?array {
		$codes = array_values(array_filter(array_map('strval', (array)($source['types'] ?? [])), 'strlen'));
		if (!sizeof($codes)) { return []; }
		$t_instance = Datamodel::getInstance($table, true);
		$ids = [];
		foreach ($codes as $code) { if ($id = (int)caGetListItemID($t_instance->getTypeListCode(), $code)) { $ids[] = $id; } }
		return sizeof($ids) ? $ids : null;
	}
	# -------------------------------------------------------
	/** True when this record carries entries */
	public function concerns(BaseModel $t_record) : bool {
		if (!($source = $this->source($t_record->tableName())) || !$t_record->getPrimaryKey()) { return false; }
		$types = $this->typeIds($t_record->tableName(), $source);
		return ($types !== null) && (!sizeof($types) || in_array((int)$t_record->get('type_id'), $types, true));
	}
	# -------------------------------------------------------
	private function elementId(?string $code) : int {
		return (($code = trim((string)$code)) !== '') ? (int)ca_metadata_elements::getElementID($code) : 0;
	}
	# -------------------------------------------------------
	private function relationshipTypeId(string $table, ?string $code) : int {
		if (($code = trim((string)$code)) === '') { return 0; }
		$t_rel_type = new ca_relationship_types();
		return (int)$t_rel_type->getRelationshipTypeID($table, $code);
	}
	# -------------------------------------------------------
	/** 'ml', 'm3' or '' from the code of a value of the list of units */
	private function unit(?string $code) : string {
		$codes = array_flip(array_map('strval', (array)$this->settings['unit_codes']));
		return (string)($codes[(string)$code] ?? '');
	}
	# -------------------------------------------------------
	# Reading
	# -------------------------------------------------------
	/**
	 * Values typed in fields, by attribute: attribute_id => ['row_id' => int, 'element_id' => top-level element, values by sub-element id].
	 * A value is ['text', 'decimal' (float|null), 'integer' (int|null), 'item' (code of a list value)].
	 */
	private function attributes(int $table_num, array $element_ids, ?array $row_ids=null) : array {
		$element_ids = array_values(array_unique(array_filter(array_map('intval', $element_ids))));
		if (!sizeof($element_ids) || (is_array($row_ids) && !sizeof($row_ids))) { return []; }
		$params = [$table_num, $element_ids]; $where = '';
		if (is_array($row_ids)) { $where = ' AND a.row_id IN (?)'; $params[] = array_values(array_map('intval', $row_ids)); }
		$qr = $this->db->query("
			SELECT a.attribute_id, a.row_id, a.element_id top_id, v.element_id, v.value_longtext1, v.value_decimal1, v.value_integer1, i.idno item
			FROM ca_attributes a
			INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
			LEFT JOIN ca_list_items i ON i.item_id = v.item_id
			WHERE a.table_num = ? AND a.element_id IN (?){$where} ORDER BY a.attribute_id
		", $params);
		$out = [];
		while ($qr->nextRow()) {
			$id = (int)$qr->get('attribute_id');
			if (!isset($out[$id])) { $out[$id] = ['row_id' => (int)$qr->get('row_id'), 'element_id' => (int)$qr->get('top_id'), 'values' => []]; }
			$out[$id]['values'][(int)$qr->get('element_id')] = [
				'text' => (string)$qr->get('value_longtext1'),
				'decimal' => ($qr->get('value_decimal1') !== null) ? (float)$qr->get('value_decimal1') : null,
				'integer' => ($qr->get('value_integer1') !== null) ? (int)$qr->get('value_integer1') : null,
				'item' => (string)$qr->get('item')
			];
		}
		return $out;
	}
	# -------------------------------------------------------
	private static function number(?array $value) : ?float {
		if (!$value) { return null; }
		if ($value['decimal'] !== null) { return $value['decimal']; }
		$text = str_replace([' ', ','], ['', '.'], trim($value['text']));
		return is_numeric($text) ? (float)$text : null;
	}
	# -------------------------------------------------------
	private static function integer(?array $value) : ?int {
		if (!$value) { return null; }
		if ($value['integer'] !== null) { return $value['integer']; }
		return is_numeric(trim($value['text'])) ? (int)trim($value['text']) : null;
	}
	# -------------------------------------------------------
	/** Start of a date field as a day "Ymd" (int), or null */
	private static function day(?array $value) : ?int {
		if (!$value || ($value['decimal'] === null) || ($value['decimal'] <= 0)) { return null; }
		// historic timestamp of the application: year.MMDDhhmmss
		$s = sprintf('%.10F', $value['decimal']);
		[$year, $rest] = explode('.', $s);
		$month = (int)substr($rest, 0, 2); $day = (int)substr($rest, 2, 2);
		return ((int)$year * 10000) + (max(1, $month) * 100) + max(1, $day);
	}
	# -------------------------------------------------------
	/**
	 * Every entry, or those of some records of one table:
	 * [['table', 'id', 'line' (attribute of the block, 0 for a lot), 'idno', 'name', 'number', 'giver',
	 *   'planned' (Ymd|null), 'received' (Ymd|null), 'quantity' (float|null), 'unit' ('ml'|'m3'|''),
	 *   'containers' (int|null), 'location_id' (int), 'state' ('announced'|'received')], ...]
	 */
	public function entries(?string $only_table=null, ?array $only_ids=null) : array {
		$out = [];
		foreach ($this->tables() as $table) {
			if ($only_table && ($table !== $only_table)) { continue; }
			$source = $this->source($table);
			if (($types = $this->typeIds($table, $source)) === null) { continue; }
			$t_instance = Datamodel::getInstance($table, true);
			$pk = $t_instance->primaryKey(); $idno_field = $t_instance->getProperty('ID_NUMBERING_ID_FIELD'); $label_table = $t_instance->getLabelTableName();
			$label_field = $t_instance->getLabelDisplayField();
			$params = []; $where = '';
			if (sizeof($types)) { $where .= ' AND r.type_id IN (?)'; $params[] = $types; }
			if (is_array($only_ids)) { if (!sizeof($only_ids)) { continue; } $where .= " AND r.{$pk} IN (?)"; $params[] = array_values(array_map('intval', $only_ids)); }
			$qr = $this->db->query("
				SELECT r.{$pk} id, r.{$idno_field} idno, MIN(l.{$label_field}) name FROM {$table} r
				LEFT JOIN {$label_table} l ON l.{$pk} = r.{$pk} AND l.is_preferred = 1
				WHERE r.deleted = 0{$where} GROUP BY r.{$pk} ORDER BY r.{$idno_field}
			", $params);
			$records = [];
			while ($qr->nextRow()) { $records[(int)$qr->get('id')] = ['idno' => (string)$qr->get('idno'), 'name' => (string)$qr->get('name')]; }
			if (!sizeof($records)) { continue; }
			$table_num = (int)Datamodel::getTableNum($table);
			$e = [];
			foreach (['planned', 'received', 'quantity', 'unit', 'containers', 'number', 'giver', 'location'] as $key) { $e[$key] = $this->elementId($source[$key.'_element'] ?? null); }
			$read = function(array $values) use ($e) : array {
				return [
					'planned' => self::day($values[$e['planned']] ?? null), 'received' => self::day($values[$e['received']] ?? null),
					'quantity' => self::number($values[$e['quantity']] ?? null), 'unit' => $this->unit($values[$e['unit']]['item'] ?? ''),
					'containers' => self::integer($values[$e['containers']] ?? null)
				];
			};
			if ($source['kind'] === 'record') {
				// one entry per record: its fields are gathered whatever the attribute they sit in
				$by_record = [];
				foreach ($this->attributes($table_num, [$e['planned'], $e['received'], $e['quantity'], $e['unit'], $e['containers']], array_keys($records)) as $attribute) {
					$by_record[$attribute['row_id']] = ($by_record[$attribute['row_id']] ?? []) + $attribute['values'];
				}
				$givers = $this->lotGivers(array_keys($by_record), (array)($source['giver_relationships'] ?? []));
				$locations = $this->lotLocations(array_keys($by_record), (string)($source['location_relationship'] ?? ''));
				foreach ($by_record as $id => $values) {
					$row = $read($values);
					// a lot with none of the fields of an entry is not an entry
					if (($row['planned'] === null) && ($row['received'] === null) && ($row['quantity'] === null) && ($row['containers'] === null)) { continue; }
					$out[] = ['table' => $table, 'id' => $id, 'line' => 0, 'number' => '', 'giver' => join(', ', $givers[$id] ?? []), 'location_id' => (int)($locations[$id] ?? 0)] + $records[$id] + $row;
				}
			} else {
				$lines = $this->attributes($table_num, [$this->elementId($source['container'])], array_keys($records));
				$entity_ids = [];
				foreach ($lines as $line) { if ($id = (int)($line['values'][$e['giver']]['integer'] ?? 0)) { $entity_ids[$id] = true; } }
				$names = $this->entityNames(array_keys($entity_ids));
				foreach ($lines as $attribute_id => $line) {
					$values = $line['values']; $row = $read($values);
					if (($row['planned'] === null) && ($row['received'] === null) && ($row['quantity'] === null) && ($row['containers'] === null)) { continue; }
					$out[] = ['table' => $table, 'id' => $line['row_id'], 'line' => $attribute_id, 'number' => trim((string)($values[$e['number']]['text'] ?? '')),
						'giver' => (string)($names[(int)($values[$e['giver']]['integer'] ?? 0)] ?? ''), 'location_id' => (int)($values[$e['location']]['integer'] ?? 0)] + $records[$line['row_id']] + $row;
				}
			}
		}
		foreach ($out as $i => $row) { $out[$i]['state'] = ($row['received'] !== null) ? 'received' : 'announced'; }
		return $out;
	}
	# -------------------------------------------------------
	private function entityNames(array $ids) : array {
		if (!sizeof($ids)) { return []; }
		$qr = $this->db->query("SELECT e.entity_id, MIN(l.displayname) name FROM ca_entities e LEFT JOIN ca_entity_labels l ON l.entity_id = e.entity_id AND l.is_preferred = 1 WHERE e.deleted = 0 AND e.entity_id IN (?) GROUP BY e.entity_id", [$ids]);
		$out = [];
		while ($qr->nextRow()) { $out[(int)$qr->get('entity_id')] = (string)$qr->get('name'); }
		return $out;
	}
	# -------------------------------------------------------
	/** lot_id => [names of who hands over] */
	private function lotGivers(array $lot_ids, array $relationships) : array {
		if (!sizeof($lot_ids)) { return []; }
		$params = [$lot_ids]; $where = '';
		$type_ids = array_values(array_filter(array_map(fn($code) => $this->relationshipTypeId('ca_object_lots_x_entities', (string)$code), $relationships)));
		if (sizeof(array_filter($relationships, 'strlen'))) { if (!sizeof($type_ids)) { return []; } $where = ' AND x.type_id IN (?)'; $params[] = $type_ids; }
		$qr = $this->db->query("
			SELECT x.lot_id, e.entity_id, MIN(l.displayname) name FROM ca_object_lots_x_entities x
			INNER JOIN ca_entities e ON e.entity_id = x.entity_id AND e.deleted = 0
			LEFT JOIN ca_entity_labels l ON l.entity_id = e.entity_id AND l.is_preferred = 1
			WHERE x.lot_id IN (?){$where} GROUP BY x.lot_id, e.entity_id ORDER BY x.relation_id
		", $params);
		$out = [];
		while ($qr->nextRow()) { if (($name = trim((string)$qr->get('name'))) !== '') { $out[(int)$qr->get('lot_id')][] = $name; } }
		return $out;
	}
	# -------------------------------------------------------
	/** lot_id => location aimed at (the latest relationship when there are several) */
	private function lotLocations(array $lot_ids, string $relationship) : array {
		if (!sizeof($lot_ids)) { return []; }
		$params = [$lot_ids]; $where = '';
		if ($relationship !== '') { if (!($type_id = $this->relationshipTypeId('ca_object_lots_x_storage_locations', $relationship))) { return []; } $where = ' AND x.type_id = ?'; $params[] = $type_id; }
		$qr = $this->db->query("
			SELECT x.lot_id, x.location_id FROM ca_object_lots_x_storage_locations x
			INNER JOIN ca_storage_locations s ON s.location_id = x.location_id AND s.deleted = 0
			WHERE x.lot_id IN (?){$where} ORDER BY x.relation_id
		", $params);
		$out = [];
		while ($qr->nextRow()) { $out[(int)$qr->get('lot_id')] = (int)$qr->get('location_id'); }
		return $out;
	}
	# -------------------------------------------------------
	# What has really arrived
	# -------------------------------------------------------
	/** @return int[] containers that came with this record */
	public function containerIds(string $table, int $id) : array {
		if (!($o_occupation = self::occupation()) || !sizeof($types = array_values($o_occupation->containerTypeIds())) || !($source = $this->source($table))) { return []; }
		if ($table === 'ca_object_lots') {
			$qr = $this->db->query("SELECT object_id FROM ca_objects WHERE lot_id = ? AND deleted = 0 AND type_id IN (?)", [$id, $types]);
		} else {
			$params = [$id, $types]; $where = '';
			if (($code = trim((string)($source['container_relationship'] ?? ''))) !== '') {
				if (!($type_id = $this->relationshipTypeId('ca_objects_x_collections', $code))) { return []; }
				$where = ' AND x.type_id = ?'; $params[] = $type_id;
			}
			$qr = $this->db->query("
				SELECT DISTINCT o.object_id FROM ca_objects_x_collections x
				INNER JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
				WHERE x.collection_id = ? AND o.type_id IN (?){$where}
			", $params);
		}
		return array_map('intval', $qr->getAllFieldValues('object_id') ?: []);
	}
	# -------------------------------------------------------
	/** Measure of the containers that came with this record: ['ml', 'm3', 'containers', 'unmeasured' => ['ml' => n, 'm3' => n]], or null without the occupation plugin */
	public function arrived(string $table, int $id) : ?array {
		if (!($o_occupation = self::occupation())) { return null; }
		$ids = $this->containerIds($table, $id);
		$measure = $o_occupation->measureSet($ids);
		return ['ml' => (float)$measure['ml'], 'm3' => (float)$measure['m3'], 'containers' => sizeof($ids),
			'unmeasured' => ['ml' => sizeof($measure['unmeasured']['ml'] ?? []), 'm3' => sizeof($measure['unmeasured']['m3'] ?? [])]];
	}
	# -------------------------------------------------------
	/**
	 * Summary of a record: ['entries' => [...], 'announced' => ['ml' => float, 'm3' => float, 'containers' => int, 'lines' => int] (not received yet),
	 *   'received' => the same for the lines received, 'arrived' => arrived() ]
	 */
	public function summary(string $table, int $id) : array {
		$entries = $this->entries($table, [$id]);
		$totals = ['announced' => ['ml' => 0.0, 'm3' => 0.0, 'containers' => 0, 'lines' => 0], 'received' => ['ml' => 0.0, 'm3' => 0.0, 'containers' => 0, 'lines' => 0]];
		foreach ($entries as $entry) {
			$t = &$totals[$entry['state']];
			$t['lines']++; $t['containers'] += (int)$entry['containers'];
			if (($entry['unit'] !== '') && ($entry['quantity'] !== null)) { $t[$entry['unit']] += $entry['quantity']; }
			unset($t);
		}
		return ['entries' => $entries] + $totals + ['arrived' => $this->arrived($table, $id)];
	}
	# -------------------------------------------------------
	/** Entries not received yet, for a forecast: [['table', 'id', 'idno', 'name', 'number', 'planned', 'quantity', 'unit', 'location_id'], ...] */
	public function announced() : array {
		return array_values(array_filter($this->entries(), fn($entry) => $entry['state'] === 'announced'));
	}
	# -------------------------------------------------------
	/** "12/01/2027" from a day Ymd */
	public static function date(?int $day) : string {
		return $day ? sprintf('%02d/%02d/%04d', $day % 100, intdiv($day, 100) % 100, intdiv($day, 10000)) : '';
	}
	# -------------------------------------------------------
	/** "1,8 m³": a quantity the way it is read */
	public static function quantity(?float $value, string $unit) : string {
		if ($value === null) { return ''; }
		$decimals = (abs($value) < 1 && $value != 0) ? 3 : 2;
		$s = number_format($value, $decimals, ',', ' ');
		if (strpos($s, ',') !== false) { $s = rtrim(rtrim($s, '0'), ','); }
		return trim($s.' '.(($unit === 'm3') ? 'm³' : (($unit === 'ml') ? 'ml' : '')));
	}
	# -------------------------------------------------------
}
