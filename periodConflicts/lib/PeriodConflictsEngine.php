<?php
/**
 * Finds the records that book the same objects as a record over an overlapping period.
 * Everything about what a booking is comes from the "sources" of the configuration.
 */
class PeriodConflictsEngine {
	# -------------------------------------------------------
	private $sources;
	private $max_records;
	/** True when the last search left records out because of max_records */
	public $truncated = false;
	# -------------------------------------------------------
	public function __construct(array $sources, int $max_records=300) {
		$this->sources = array_filter($sources, fn($s) => is_array($s) && !empty($s['table']));
		$this->max_records = max(1, $max_records);
	}
	# -------------------------------------------------------
	/** Source a record belongs to: [code, source], or null */
	public function sourceFor(BaseModel $t_record) : ?array {
		$table = $t_record->tableName();
		$type = method_exists($t_record, 'getTypeCode') ? (string)$t_record->getTypeCode() : '';
		foreach($this->sources as $code => $source) {
			if ((string)$source['table'] !== $table) { continue; }
			$types = array_filter((array)($source['types'] ?? []), 'strlen');
			if (sizeof($types) && !in_array($type, $types, true)) { continue; }
			return [(string)$code, $source];
		}
		return null;
	}
	# -------------------------------------------------------
	/** Start and end of the first date found in the elements; null when none has a value */
	private static function bounds(BaseModel $t_record, array $specs) : ?array {
		$o_tep = new TimeExpressionParser();
		foreach($specs as $spec) {
			foreach((array)$t_record->get((string)$spec, ['returnAsArray' => true]) as $value) {
				$value = trim((string)$value);
				if (!strlen($value) || !$o_tep->parse($value)) { continue; }
				$stamps = $o_tep->getUnixTimestamps();
				if (is_array($stamps) && isset($stamps['start'])) { return ['start' => (int)$stamps['start'], 'end' => (int)($stamps['end'] ?? $stamps['start']), 'text' => $value]; }
			}
		}
		return null;
	}
	# -------------------------------------------------------
	/** Period a record books its objects for: ['start', 'end' (null: no term), 'text'], or null when unknown */
	public function period(BaseModel $t_record, array $source) : ?array {
		$list = fn($key) => array_values(array_filter((array)($source[$key] ?? []), 'strlen'));
		if (sizeof($specs = $list('period'))) {
			return self::bounds($t_record, $specs);
		}
		if (!($start = self::bounds($t_record, $list('start')))) { return null; }
		$end = self::bounds($t_record, $list('end'));
		return ['start' => $start['start'], 'end' => $end ? $end['end'] : null, 'text' => $start['text'].' – '.($end ? $end['text'] : IdC::_t('no term'))];
	}
	# -------------------------------------------------------
	/** True when the status of the record says it books nothing */
	private function ignored(BaseModel $t_record, array $source) : bool {
		$element = (string)($source['status_element'] ?? '');
		$ignored = array_filter((array)($source['ignored_statuses'] ?? []), 'strlen');
		if (($element === '') || !sizeof($ignored)) { return false; }
		$status = (string)$t_record->get($t_record->tableName().'.'.$element, ['convertCodesToIdno' => true]);
		return ($status !== '') && in_array($status, array_map('strval', $ignored), true);
	}
	# -------------------------------------------------------
	/** Records of the same hierarchy as a record (itself, its ancestors, their descendants): they never conflict */
	private static function family(BaseModel $t_record) : array {
		$pk = $t_record->primaryKey(); $table = $t_record->tableName();
		$id = (int)$t_record->getPrimaryKey();
		if (!$t_record->hasField('parent_id')) { return [$id]; }
		$o_db = new Db();
		$root = $id;
		for($i = 0; $i < 10; $i++) {
			$qr = $o_db->query("SELECT parent_id FROM {$table} WHERE {$pk} = ?", [$root]);
			if (!$qr->nextRow() || !(int)$qr->get('parent_id')) { break; }
			$root = (int)$qr->get('parent_id');
		}
		$family = [$root]; $level = [$root];
		for($i = 0; ($i < 10) && sizeof($level); $i++) {
			$qr = $o_db->query("SELECT {$pk} FROM {$table} WHERE parent_id IN (?)".($t_record->hasField('deleted') ? " AND deleted = 0" : ""), [$level]);
			$level = [];
			while($qr->nextRow()) { $level[] = (int)$qr->get($pk); }
			$family = array_merge($family, $level);
		}
		return array_values(array_unique($family));
	}
	# -------------------------------------------------------
	/** Linking table between objects and a table, with its two key fields: [table, object key, other key], or null */
	private static function link(string $table) : ?array {
		$path = Datamodel::getPath('ca_objects', $table);
		if (!is_array($path) || (sizeof($path) !== 3)) { return null; }
		$rel = array_keys($path)[1];
		if (!($t_other = Datamodel::getInstance($table, true))) { return null; }
		return [$rel, 'object_id', $t_other->primaryKey()];
	}
	# -------------------------------------------------------
	/** Objects booked by given records of a source: [record id => [object ids]] */
	private function objectsOf(array $source, array $ids) : array {
		if (!sizeof($ids) || !($link = self::link((string)$source['table']))) { return []; }
		[$rel, $object_key, $other_key] = $link;
		$params = [$ids]; $where = '';
		$through = array_values(array_filter((array)($source['objects_through'] ?? []), 'strlen'));
		if (sizeof($through)) { $where = " AND t.type_code IN (?)"; $params[] = $through; }
		$o_db = new Db();
		$qr = $o_db->query("
			SELECT r.{$other_key} other_id, r.{$object_key} object_id
			FROM {$rel} r INNER JOIN ca_objects o ON o.object_id = r.{$object_key} AND o.deleted = 0
			LEFT JOIN ca_relationship_types t ON t.type_id = r.type_id
			WHERE r.{$other_key} IN (?){$where}", $params);
		$objects = [];
		while($qr->nextRow()) { $objects[(int)$qr->get('other_id')][(int)$qr->get('object_id')] = true; }
		return array_map('array_keys', $objects);
	}
	# -------------------------------------------------------
	/** Ids of a record and, when the source says so, of its descendants */
	private function withChildren(BaseModel $t_record, array $source) : array {
		$id = (int)$t_record->getPrimaryKey();
		if (empty($source['include_children']) || !$t_record->hasField('parent_id')) { return [$id]; }
		$pk = $t_record->primaryKey(); $table = $t_record->tableName();
		$o_db = new Db(); $ids = [$id]; $level = [$id];
		for($i = 0; ($i < 10) && sizeof($level); $i++) {
			$qr = $o_db->query("SELECT {$pk} FROM {$table} WHERE parent_id IN (?)".($t_record->hasField('deleted') ? " AND deleted = 0" : ""), [$level]);
			$level = [];
			while($qr->nextRow()) { $level[] = (int)$qr->get($pk); }
			$ids = array_merge($ids, $level);
		}
		return $ids;
	}
	# -------------------------------------------------------
	/**
	 * Bookings that overlap the one of a record.
	 *
	 * @return array|null null when the record is not a booking or books nothing (status); otherwise
	 *   ['period' => period or null, 'objects' => number of objects of the record,
	 *    'conflicts' => [object_id => ['object' => text, 'with' => [['table', 'id', 'label', 'source', 'period', 'detail']]]]]
	 */
	public function conflicts(BaseModel $t_record) : ?array {
		$this->truncated = false;
		if (!($found = $this->sourceFor($t_record)) || !$t_record->getPrimaryKey()) { return null; }
		[, $source] = $found;
		if ($this->ignored($t_record, $source)) { return null; }
		$period = $this->period($t_record, $source);
		$mine = [];
		foreach($this->objectsOf($source, $this->withChildren($t_record, $source)) as $object_ids) { foreach($object_ids as $object_id) { $mine[$object_id] = true; } }
		$result = ['period' => $period, 'objects' => sizeof($mine), 'conflicts' => []];
		if (!$period || !sizeof($mine)) { return $result; }

		$family = ($t_record->tableName() === 'ca_objects') ? [] : self::family($t_record);
		$o_db = new Db(); $compared = 0;
		foreach($this->sources as $other_source) {
			$table = (string)$other_source['table'];
			if (!($link = self::link($table)) || !($t_other = Datamodel::getInstance($table, true))) { continue; }
			[$rel, $object_key, $other_key] = $link;
			// records of this source linked to one of the objects, through the relationship types of the source
			$params = [array_keys($mine)]; $where = '';
			$through = array_values(array_filter((array)($other_source['objects_through'] ?? []), 'strlen'));
			if (sizeof($through)) { $where .= " AND t.type_code IN (?)"; $params[] = $through; }
			$types = array_values(array_filter((array)($other_source['types'] ?? []), 'strlen'));
			$type_ids = array_values(array_filter(array_map(fn($code) => (int)$t_other->getTypeIDForCode($code), $types)));
			if (sizeof($types)) { if (!sizeof($type_ids)) { continue; } $where .= " AND x.type_id IN (?)"; $params[] = $type_ids; }
			$qr = $o_db->query("
				SELECT r.{$other_key} other_id, r.{$object_key} object_id
				FROM {$rel} r INNER JOIN {$table} x ON x.{$other_key} = r.{$other_key}".($t_other->hasField('deleted') ? " AND x.deleted = 0" : "")."
				LEFT JOIN ca_relationship_types t ON t.type_id = r.type_id
				WHERE r.{$object_key} IN (?){$where}", $params);
			$others = [];
			while($qr->nextRow()) { $others[(int)$qr->get('other_id')][(int)$qr->get('object_id')] = true; }
			$same_table = ($table === $t_record->tableName());
			foreach($others as $other_id => $object_ids) {
				if ($same_table && in_array($other_id, $family, true)) { continue; }
				if (++$compared > $this->max_records) { $this->truncated = true; break 2; }
				$t = Datamodel::getInstance($table, false);
				if (!$t->load($other_id) || $this->ignored($t, $other_source)) { continue; }
				if (!($other_period = $this->period($t, $other_source))) { continue; }
				$mine_end = $period['end'] ?? PHP_INT_MAX; $other_end = $other_period['end'] ?? PHP_INT_MAX;
				if (($period['start'] > $other_end) || ($other_period['start'] > $mine_end)) { continue; }
				$detail = !empty($other_source['detail']) ? trim((string)$t->get((string)$other_source['detail'], ['convertCodesToDisplayText' => true])) : '';
				$entry = [
					'table' => $table, 'id' => $other_id,
					'label' => trim((string)$t->get("{$table}.preferred_labels").' ('.(string)$t->get("{$table}.idno").')'),
					'source' => (string)($other_source['label'] ?? ''), 'period' => (string)$other_period['text'], 'detail' => $detail
				];
				foreach(array_keys($object_ids) as $object_id) { $result['conflicts'][$object_id]['with'][] = $entry; }
			}
		}
		if (sizeof($result['conflicts'])) {
			$qr = caMakeSearchResult('ca_objects', array_keys($result['conflicts']));
			while($qr && $qr->nextHit()) {
				$result['conflicts'][(int)$qr->get('ca_objects.object_id')]['object'] = trim((string)$qr->get('ca_objects.preferred_labels.name').' ('.(string)$qr->get('ca_objects.idno').')');
			}
		}
		return $result;
	}
	# -------------------------------------------------------
}
