<?php
/**
 * Runs the follow-up views declared in the configuration.
 *
 * Rows are found by SQL on the attribute tables, with element and list item codes turned into
 * identifiers here; what the user reads is produced by the display templates of CollectiveAccess.
 * Records of a type the user has no access to are left out, on both sides of a relationship.
 */
class TrackingViewsEngine {
	# -------------------------------------------------------
	/** @var array view definitions keyed by code */
	private $views;
	/** @var ca_users|null */
	private $user;
	/** @var Db */
	private $db;
	# -------------------------------------------------------
	public function __construct(array $views, $t_user=null) {
		$this->views = array_filter($views, fn($view) => is_array($view) && self::typesInUse($view));
		$this->user = $t_user;
		$this->db = new Db();
	}
	# -------------------------------------------------------
	/**
	 * False when a view names record types and none of them exists any more: a type withdrawn from the
	 * installation is logically deleted, and a view about it has nothing left to show.
	 */
	private static function typesInUse(array $view) : bool {
		$types = array_values(array_filter((array)($view['types'] ?? []), 'strlen'));
		if (!sizeof($types) || !($t_instance = Datamodel::getInstance((string)($view['table'] ?? ''), true)) || !method_exists($t_instance, 'getTypeIDForCode')) { return true; }
		foreach($types as $code) { if ((int)$t_instance->getTypeIDForCode($code) > 0) { return true; } }
		return false;
	}
	# -------------------------------------------------------
	public function views() : array {
		return $this->views;
	}
	# -------------------------------------------------------
	/** Today as CollectiveAccess stores dates (year.monthday) */
	private static function today() : string {
		return date('Y').'.'.date('md').'000000';
	}
	# -------------------------------------------------------
	/** Date stored by CollectiveAccess as a Unix timestamp at noon, null when unreadable */
	private static function toTime($historic) : ?int {
		if (is_null($historic) || !preg_match('/^(\d{1,4})\.(\d{2})(\d{2})/', (string)$historic, $m) || !(int)$m[2]) { return null; }
		return mktime(12, 0, 0, (int)$m[2], max(1, (int)$m[3]), (int)$m[1]) ?: null;
	}
	# -------------------------------------------------------
	/** Types of a table the user may not read, as identifiers */
	private function forbiddenTypes(string $table) : array {
		$t_instance = Datamodel::getInstance($table, true);
		if (!$this->user || !$t_instance || !method_exists($t_instance, 'getTypeList') || !method_exists($this->user, 'getTypeAccessLevel')) { return []; }
		$forbidden = [];
		foreach(($t_instance->getTypeList() ?: []) as $type) {
			if ((int)$this->user->getTypeAccessLevel($table, (int)$type['item_id']) < __CA_BUNDLE_ACCESS_READONLY__) { $forbidden[] = (int)$type['item_id']; }
		}
		return $forbidden;
	}
	# -------------------------------------------------------
	/** SQL conditions on a table alias for its record types and what the user may read */
	private function typeSql(string $table, string $alias, array $type_codes) : string {
		$t_instance = Datamodel::getInstance($table, true);
		$sql = $t_instance->hasField('deleted') ? " AND $alias.deleted = 0" : '';
		if (sizeof($type_codes)) {
			$ids = array_values(array_filter(array_map(fn($code) => (int)$t_instance->getTypeIDForCode($code), $type_codes)));
			$sql .= " AND $alias.type_id IN (".(sizeof($ids) ? join(',', $ids) : '0').")";
		}
		if (sizeof($forbidden = $this->forbiddenTypes($table))) { $sql .= " AND $alias.type_id NOT IN (".join(',', $forbidden).")"; }
		return $sql;
	}
	# -------------------------------------------------------
	/** SQL for a list of conditions on the attributes of rows "table_num / $row" */
	private function whereSql(array $conditions, int $table_num, string $row) : string {
		$sql = '';
		foreach($conditions as $condition) {
			if (!is_array($condition)) { continue; }	// the configuration parser leaves empty entries behind
			if (!($element_id = (int)ca_metadata_elements::getElementID((string)($condition['element'] ?? '')))) { $sql .= ' AND 0'; continue; }
			$has = "EXISTS (SELECT 1 FROM ca_attributes a INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id WHERE a.table_num = $table_num AND a.row_id = $row AND v.element_id = $element_id";
			$filled = " AND ((v.value_longtext1 IS NOT NULL AND v.value_longtext1 <> '') OR v.item_id IS NOT NULL OR v.value_decimal1 IS NOT NULL)";
			switch((string)($condition['test'] ?? 'filled')) {
				case 'empty': $sql .= " AND NOT $has$filled)"; break;
				case 'in':
				case 'not_in':
					$list_id = (int)ca_metadata_elements::getElementListID($element_id);
					$items = array_values(array_filter(array_map(fn($code) => strlen((string)$code) ? (int)caGetListItemID($list_id, $code) : 0, (array)($condition['values'] ?? []))));
					$sql .= ' AND '.(($condition['test'] === 'not_in') ? 'NOT ' : '')."$has AND v.item_id IN (".(sizeof($items) ? join(',', $items) : '0')."))";
					break;
				case 'before_today': $sql .= " AND $has AND v.value_decimal2 < ".self::today().")"; break;
				case 'from_today': $sql .= " AND $has AND v.value_decimal2 >= ".self::today().")"; break;
				default: $sql .= " AND $has$filled)";
			}
		}
		return $sql;
	}
	# -------------------------------------------------------
	/**
	 * SQL keeping the records linked to the person the connected user is: { related = ca_entities, through = [roles] }.
	 * The person is the entity attached to the user account (ca_users.entity_id); without one, nothing is kept.
	 */
	private function mineSql(BaseModel $t_instance, array $mine) : string {
		$t_related = Datamodel::getInstance((string)($mine['related'] ?? 'ca_entities'), true);
		$relation = $t_related ? (string)$t_instance->getRelationshipTableName($t_related->tableName()) : '';
		$own_id = ($this->user && $this->user->hasField('entity_id')) ? (int)$this->user->get('entity_id') : 0;
		if (!$t_related || !$relation || !$own_id || ($t_related->tableName() !== 'ca_entities')) { return ' AND 0'; }
		$pk = $t_instance->primaryKey(); $related_pk = $t_related->primaryKey();
		$sql = " AND EXISTS (SELECT 1 FROM $relation m WHERE m.$pk = t.$pk AND m.$related_pk = $own_id";
		if (sizeof($through = array_values(array_filter((array)($mine['through'] ?? []), 'strlen')))) {
			$type_ids = [];
			$qr = $this->db->query("SELECT type_id, type_code FROM ca_relationship_types WHERE table_num = ?", [(int)Datamodel::getTableNum($relation)]);
			while($qr->nextRow()) { if (in_array($qr->get('type_code'), $through, true)) { $type_ids[] = (int)$qr->get('type_id'); } }
			$sql .= " AND m.type_id IN (".(sizeof($type_ids) ? join(',', $type_ids) : '0').")";
		}
		return $sql.')';
	}
	# -------------------------------------------------------
	/** True when a view is about the connected user and the account is attached to no person */
	public function needsPerson(string $code) : bool {
		return is_array($this->views[$code]['mine'] ?? null) && !(($this->user && $this->user->hasField('entity_id')) ? (int)$this->user->get('entity_id') : 0);
	}
	# -------------------------------------------------------
	/** SQL expression giving the due date of a row, 'NULL' when the view has none */
	private function dueSql(array $view, int $table_num, string $row, string $on) : string {
		$due = is_array($view['due'] ?? null) ? $view['due'] : [];
		if ((($due['on'] ?? 'record') !== $on) || !($element_id = (int)ca_metadata_elements::getElementID((string)($due['element'] ?? '')))) { return 'NULL'; }
		return "(SELECT MIN(v.value_decimal2) FROM ca_attributes a INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id WHERE a.table_num = $table_num AND a.row_id = $row AND v.element_id = $element_id)";
	}
	# -------------------------------------------------------
	/**
	 * Rows of a view: [['record' => id, 'related' => id|null, 'relation' => id|null, 'due' => timestamp|null, 'late' => bool, 'count' => n]]
	 * Sorted by due date, rows without one last. Null when the view is unknown or badly declared.
	 */
	public function rows(string $code) : ?array {
		$view = $this->views[$code] ?? null;
		if (!is_array($view) || !($t_instance = Datamodel::getInstance((string)($view['table'] ?? ''), true))) { return null; }
		$table = $t_instance->tableName(); $pk = $t_instance->primaryKey(); $table_num = (int)$t_instance->tableNum();
		$kind = (string)($view['kind'] ?? 'records');
		$types = array_values(array_filter((array)($view['types'] ?? []), 'strlen'));
		$where = $this->typeSql($table, 't', $types).$this->whereSql((array)($view['where'] ?? []), $table_num, "t.$pk");
		if (is_array($view['mine'] ?? null)) { $where .= $this->mineSql($t_instance, $view['mine']); }
		$rows = [];
		if ($kind === 'records') {
			$qr = $this->db->query("SELECT t.$pk AS record_id, ".$this->dueSql($view, $table_num, "t.$pk", 'record')." AS due FROM $table t WHERE 1 $where");
			while($qr->nextRow()) { $rows[] = ['record' => (int)$qr->get('record_id'), 'related' => null, 'relation' => null, 'due' => self::toTime($qr->get('due')), 'count' => 1]; }
		} else {
			$t_related = Datamodel::getInstance((string)($view['related'] ?? ''), true);
			$relation = $t_related ? (string)$t_instance->getRelationshipTableName($t_related->tableName()) : '';
			if (!$t_related || !$relation || ($t_related->tableName() === $table)) { return null; }
			$t_relation = Datamodel::getInstance($relation, true);
			$related = $t_related->tableName(); $related_pk = $t_related->primaryKey(); $relation_num = (int)$t_relation->tableNum();
			$sql = "FROM $relation r INNER JOIN $table t ON t.$pk = r.$pk INNER JOIN $related o ON o.$related_pk = r.$related_pk WHERE 1 $where".$this->typeSql($related, 'o', []);
			if (sizeof($through = array_values(array_filter((array)($view['through'] ?? []), 'strlen')))) {
				$type_ids = [];
				$qr = $this->db->query("SELECT type_id, type_code FROM ca_relationship_types WHERE table_num = ?", [$relation_num]);
				while($qr->nextRow()) { if (in_array($qr->get('type_code'), $through, true)) { $type_ids[] = (int)$qr->get('type_id'); } }
				$sql .= " AND r.type_id IN (".(sizeof($type_ids) ? join(',', $type_ids) : '0').")";
			}
			if ($kind === 'group') {
				$qr = $this->db->query("SELECT o.$related_pk AS related_id, COUNT(DISTINCT t.$pk) AS n $sql GROUP BY o.$related_pk ORDER BY n DESC");
				while($qr->nextRow()) { $rows[] = ['record' => null, 'related' => (int)$qr->get('related_id'), 'relation' => null, 'due' => null, 'late' => false, 'count' => (int)$qr->get('n')]; }
				return $rows;
			}
			$sql .= $this->whereSql((array)($view['relation_where'] ?? []), $relation_num, 'r.relation_id');
			$due = (($view['due']['on'] ?? 'record') === 'relation') ? $this->dueSql($view, $relation_num, 'r.relation_id', 'relation') : $this->dueSql($view, $table_num, "t.$pk", 'record');
			$qr = $this->db->query("SELECT t.$pk AS record_id, o.$related_pk AS related_id, r.relation_id, $due AS due $sql");
			while($qr->nextRow()) { $rows[] = ['record' => (int)$qr->get('record_id'), 'related' => (int)$qr->get('related_id'), 'relation' => (int)$qr->get('relation_id'), 'due' => self::toTime($qr->get('due')), 'count' => 1]; }
		}
		$today = mktime(0, 0, 0);
		foreach($rows as $i => $row) { $rows[$i]['late'] = !is_null($row['due']) && ($row['due'] < $today); }
		if (!empty($view['late_only'])) { $rows = array_values(array_filter($rows, fn($r) => $r['late'])); }
		usort($rows, fn($a, $b) => [is_null($a['due']) ? 1 : 0, $a['due']] <=> [is_null($b['due']) ? 1 : 0, $b['due']]);
		return $rows;
	}
	# -------------------------------------------------------
	/** Number of rows of a view, and how many are late */
	public function count(string $code) : array {
		$rows = $this->rows($code);
		if (is_null($rows)) { return ['ok' => false, 'rows' => 0, 'late' => 0]; }
		return ['ok' => true, 'rows' => sizeof($rows), 'late' => sizeof(array_filter($rows, fn($r) => !empty($r['late'])))];
	}
	# -------------------------------------------------------
	/**
	 * A view ready to show: ['columns' => labels, 'lines' => [['cells' => [text], 'late' => bool, 'days' => n|null, 'count' => n, 'table' => ..., 'id' => ...]]]
	 */
	public function table(string $code, ?int $limit=null, ?int $from=null, ?int $to=null) : ?array {
		$rows = $this->rows($code);
		if (is_null($rows)) { return null; }
		// only the rows due in a period, for the calendar
		if ($from && $to) { $rows = array_values(array_filter($rows, fn($r) => !is_null($r['due']) && ($r['due'] >= $from) && ($r['due'] < $to))); }
		$view = $this->views[$code];
		$total = sizeof($rows);
		if ($limit) { $rows = array_slice($rows, 0, $limit); }
		$t_instance = Datamodel::getInstance((string)$view['table'], true);
		$table = $t_instance->tableName();
		$related = ($t = Datamodel::getInstance((string)($view['related'] ?? ''), true)) ? $t->tableName() : null;
		$relation = $related ? (string)$t_instance->getRelationshipTableName($related) : null;
		$columns = array_values(array_filter((array)($view['columns'] ?? []), 'is_array'));
		$today = mktime(12, 0, 0);
		$lines = [];
		foreach($rows as $row) {
			$cells = [];
			foreach($columns as $column) {
				$on = (string)($column['on'] ?? 'record');
				[$on_table, $id] = ($on === 'related') ? [$related, $row['related']] : (($on === 'relation') ? [$relation, $row['relation']] : [$table, $row['record']]);
				$value = ($on_table && $id) ? (string)caProcessTemplateForIDs((string)$column['template'], $on_table, [$id], ['returnAsArray' => false, 'delimiter' => ', ', 'requireLinkTags' => true]) : '';
				$value = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
				// a date typed as YYYY-MM-DD is displayed as typed by the application: one format on the screen
				$cells[] = preg_replace('/\b(\d{4})-(\d{2})-(\d{2})\b/', '$3/$2/$1', $value);
			}
			$lines[] = [
				'cells' => $cells, 'late' => !empty($row['late']), 'count' => (int)$row['count'], 'due' => $row['due'],
				'days' => (!empty($row['late']) && $row['due']) ? (int)round(($today - $row['due']) / 86400) : null,
				'table' => $row['record'] ? $table : $related, 'id' => $row['record'] ?: $row['related'],
				'related_table' => $row['record'] ? $related : null, 'related_id' => $row['record'] ? $row['related'] : null
			];
		}
		return ['columns' => array_map(fn($c) => (string)($c['label'] ?? ''), $columns), 'lines' => $lines, 'total' => $total, 'kind' => (string)($view['kind'] ?? 'records'), 'has_due' => is_array($view['due'] ?? null)];
	}
	# -------------------------------------------------------
}
