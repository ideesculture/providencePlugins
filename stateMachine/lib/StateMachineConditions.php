<?php
/**
 * Evaluates the conditions of a transition on a record.
 *
 * Every test returns ['ok' => bool, 'label' => string, 'count' => int|null, 'total' => int|null]:
 * count and total are set by the tests that count objects, and shown as "32 / 40".
 */
class StateMachineConditions {
	# -------------------------------------------------------
	/**
	 * @param BaseModel $t_record
	 * @param array $conditions code => condition, as written under "when"
	 * @param array $context ['loops' => number of loops into the current state, 'last_loop' => unix time of the last one or null]
	 * @return array ['ok' => all conditions hold, 'tests' => code => result]
	 */
	public static function evaluate(BaseModel $t_record, array $conditions, array $context=[]) : array {
		$tests = [];
		$ok = true;
		foreach($conditions as $code => $condition) {
			if (!is_array($condition)) { continue; }
			try {
				$result = self::test($t_record, $condition, $context);
			} catch (Throwable $e) {
				// a condition that cannot be evaluated (element removed, type retired) never holds
				$result = ['ok' => false, 'count' => null, 'total' => null];
			}
			if (!empty($condition['not'])) { $result['ok'] = !$result['ok']; }
			$result['label'] = (string)($condition['label'] ?? $code);
			$tests[(string)$code] = $result;
			if (!$result['ok']) { $ok = false; }
		}
		return ['ok' => $ok, 'tests' => $tests];
	}
	# -------------------------------------------------------
	private static function test(BaseModel $t_record, array $condition, array $context) : array {
		$table = $t_record->tableName();
		$result = ['ok' => false, 'count' => null, 'total' => null];

		if (isset($condition['objects'])) {
			return self::objects($t_record, $condition);
		}
		if (isset($condition['filled'])) {
			$spec = self::spec($table, (string)$condition['filled']);
			$values = array_values(array_filter((array)$t_record->get($spec, ['returnAsArray' => true]), fn($v) => strlen(trim((string)$v)) > 0));
			$result['ok'] = sizeof($values) > 0;
			if ($result['ok'] && !empty($condition['renewed']) && (($loops = (int)($context['loops'] ?? 0)) > 0)) {
				$result['ok'] = self::renewed($t_record, $spec, sizeof($values), $loops, $context['last_loop'] ?? null);
			}
			return $result;
		}
		if (isset($condition['date_reached'])) {
			$bounds = self::dateBounds($t_record, self::spec($table, (string)$condition['date_reached']));
			$bound = (($condition['bound'] ?? 'start') === 'end') ? 'end' : 'start';
			// "reached" for a start means the day has begun; for an end, that the last day is over
			$result['ok'] = !is_null($bounds) && ($bounds[$bound] <= time());
			return $result;
		}
		if (isset($condition['value_in'])) {
			$wanted = array_map('strval', is_array($condition['value_in']) ? $condition['value_in'] : [$condition['value_in']]);
			$values = (array)$t_record->get(self::spec($table, (string)($condition['element'] ?? '')), ['returnAsArray' => true, 'convertCodesToIdno' => true]);
			$result['ok'] = sizeof(array_intersect(array_map('strval', $values), $wanted)) > 0;
			return $result;
		}
		if (isset($condition['related'])) {
			// a record of another table is linked, optionally through given relationship types (the author of a report)
			$spec = (array)$condition['related'];
			$other = (string)($spec['table'] ?? '');
			if (!($t_other = Datamodel::getInstance($other, true))) { return $result; }
			$options = ['returnAsArray' => true];
			$types = array_values(array_filter((array)($spec['types'] ?? []), 'strlen'));
			if (sizeof($types)) { $options['restrictToRelationshipTypes'] = $types; }
			$ids = array_filter((array)$t_record->get("{$other}.".$t_other->primaryKey(), $options));
			$result['ok'] = sizeof($ids) > 0;
			return $result;
		}
		if (isset($condition['expression'])) {
			$result['ok'] = (bool)caEvaluateExpression($t_record, (string)$condition['expression']);
			return $result;
		}
		return $result;
	}
	# -------------------------------------------------------
	/** "element" or "table.element" => "table.element" */
	private static function spec(string $table, string $element) : string {
		return (strpos($element, '.') === false) ? "{$table}.{$element}" : $element;
	}
	# -------------------------------------------------------
	/** Start and end, as unix times, of the first date found in an element; null when empty */
	public static function dateBounds(BaseModel $t_record, string $spec) : ?array {
		$o_tep = new TimeExpressionParser();
		foreach((array)$t_record->get($spec, ['returnAsArray' => true]) as $value) {
			$value = trim((string)$value);
			if (!strlen($value) || !$o_tep->parse($value)) { continue; }
			$stamps = $o_tep->getUnixTimestamps();
			if (is_array($stamps) && isset($stamps['start'])) { return ['start' => (int)$stamps['start'], 'end' => (int)($stamps['end'] ?? $stamps['start'])]; }
		}
		return null;
	}
	# -------------------------------------------------------
	/**
	 * After a loop the value that let the record through the first time is still there: it must be new.
	 * A repeating element is new when it holds more values than there were loops; a date, when it is
	 * not older than the day of the last loop.
	 */
	private static function renewed(BaseModel $t_record, string $spec, int $value_count, int $loops, ?int $last_loop) : bool {
		if ($value_count > $loops) { return true; }
		if (!$last_loop) { return false; }
		$bounds = self::dateBounds($t_record, $spec);
		return !is_null($bounds) && ($bounds['end'] >= strtotime('today', $last_loop));
	}
	# -------------------------------------------------------
	/** The record and, on request, its descendants (rooms of an exhibition), as primary keys */
	public static function recordAndChildren(BaseModel $t_record, bool $include_children) : array {
		$ids = [(int)$t_record->getPrimaryKey()];
		if (!$include_children || !$t_record->hasField('parent_id')) { return $ids; }
		$o_db = new Db();
		$pk = $t_record->primaryKey();
		$table = $t_record->tableName();
		$deleted = $t_record->hasField('deleted') ? ' AND deleted = 0' : '';
		$level = $ids;
		for($depth = 0; ($depth < 5) && sizeof($level); $depth++) {
			$qr = $o_db->query("SELECT {$pk} FROM {$table} WHERE parent_id IN (?){$deleted}", [$level]);
			$level = [];
			while($qr->nextRow()) { $level[] = (int)$qr->get($pk); }
			$ids = array_merge($ids, $level);
		}
		return array_values(array_unique($ids));
	}
	# -------------------------------------------------------
	/** Counts, among the objects linked to the record, those that pass the test of the condition */
	private static function objects(BaseModel $t_record, array $condition) : array {
		$table = $t_record->tableName();
		$record_ids = self::recordAndChildren($t_record, !empty($condition['include_children']));
		$options = [];
		if (is_array($condition['through'] ?? null) && sizeof($condition['through'])) { $options['restrictToRelationshipTypes'] = $condition['through']; }

		// object_id => relationships (relation table instance ids) with the record or its children
		$objects = [];
		foreach($record_ids as $record_id) {
			$t = ($record_id === (int)$t_record->getPrimaryKey()) ? $t_record : self::load($table, $record_id);
			if (!$t) { continue; }
			foreach((array)$t->getRelatedItems('ca_objects', $options) as $rel) {
				if (!($object_id = (int)($rel['object_id'] ?? 0))) { continue; }
				$objects[$object_id][] = (int)($rel['relation_id'] ?? 0);
			}
		}
		$total = sizeof($objects);
		$passing = 0;

		if (isset($condition['has_record']) && is_array($condition['has_record'])) {
			$covered = self::objectsWithRecord($table, $record_ids, $condition['has_record']);
			$passing = sizeof(array_intersect(array_keys($objects), $covered));
		} elseif (isset($condition['relation_filled']) || isset($condition['relation_date_reached'])) {
			$path = Datamodel::getPath($table, 'ca_objects');
			$rel_table = (is_array($path) && (sizeof($path) === 3)) ? array_keys($path)[1] : null;
			$code = (string)($condition['relation_filled'] ?? $condition['relation_date_reached']);
			foreach($objects as $relation_ids) {
				foreach($relation_ids as $relation_id) {
					if (!$rel_table || !($t_rel = self::load($rel_table, $relation_id))) { continue; }
					if (isset($condition['relation_filled'])) {
						if (strlen(trim((string)$t_rel->get("{$rel_table}.{$code}")))) { $passing++; continue 2; }
					} else {
						$bounds = self::dateBounds($t_rel, "{$rel_table}.{$code}");
						if (!is_null($bounds) && ($bounds['start'] <= time())) { $passing++; continue 2; }
					}
				}
			}
		} else {
			$passing = $total;		// no test: the objects only have to be there
		}

		$ok = (($condition['objects'] ?? 'all') === 'any') ? ($passing > 0) : (($total > 0) && ($passing === $total));
		return ['ok' => $ok, 'count' => $passing, 'total' => $total];
	}
	# -------------------------------------------------------
	/** Objects covered by a record of the wanted kind linked to one of the given records */
	private static function objectsWithRecord(string $table, array $record_ids, array $spec) : array {
		$other_table = (string)($spec['table'] ?? '');
		if (!$other_table) { return []; }
		$types = is_array($spec['types'] ?? null) ? $spec['types'] : [];
		$found = [];
		foreach($record_ids as $record_id) {
			if (!($t = self::load($table, $record_id))) { continue; }
			$options = ['returnAs' => 'ids'];
			if (sizeof($types)) { $options['restrictToTypes'] = $types; }
			foreach(array_unique((array)$t->getRelatedItems($other_table, $options)) as $other_id) {
				if (!($t_other = self::load($other_table, (int)$other_id)) || ($t_other->hasField('deleted') && (bool)$t_other->get('deleted'))) { continue; }
				foreach(is_array($spec['values'] ?? null) ? $spec['values'] : [] as $code => $value) {
					if ((string)$t_other->get("{$other_table}.{$code}", ['convertCodesToIdno' => true]) !== (string)$value) { continue 2; }
				}
				if (!empty($spec['status_element']) && is_array($spec['status'] ?? null)) {
					if (!in_array((string)$t_other->get("{$other_table}.".$spec['status_element'], ['convertCodesToIdno' => true]), array_map('strval', $spec['status']), true)) { continue; }
				}
				foreach((array)$t_other->getRelatedItems('ca_objects', ['returnAs' => 'ids']) as $object_id) { $found[(int)$object_id] = true; }
			}
		}
		return array_keys($found);
	}
	# -------------------------------------------------------
	/** A fresh instance: the shared one kept by the data model would be overwritten by the next load */
	public static function load(string $table, int $id) : ?BaseModel {
		$t = Datamodel::getInstance($table, false);
		return ($t && $id && $t->load($id)) ? $t : null;
	}
	# -------------------------------------------------------
}
