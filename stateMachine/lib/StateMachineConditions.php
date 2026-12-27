<?php
/**
 * Evaluates the conditions of a transition on a record.
 *
 * Every test returns ['ok' => bool, 'label' => string, 'count' => int|null, 'total' => int|null]:
 * count and total are set by the tests that count objects, and shown as "32 / 40"; they then come with
 * 'missing', the names of the first objects that do not pass. 'advisory' marks a test that informs only.
 */
class StateMachineConditions {
	# -------------------------------------------------------
	/** Objects named when a count is not complete */
	const NAMED = 8;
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
				// a condition may apply to some records only (a return date for a treatment done outside)
				if (is_array($condition['only_if'] ?? null) && !self::applies($t_record, $condition['only_if'])) { continue; }
				$result = self::test($t_record, $condition, $context);
			} catch (Throwable $e) {
				// a condition that cannot be evaluated (element removed, type retired) never holds
				$result = ['ok' => false, 'count' => null, 'total' => null];
			}
			if (!empty($result['skip'])) { continue; }	// names something this installation does not have
			if (!empty($condition['not'])) { $result['ok'] = !$result['ok']; }
			$result['label'] = (string)($condition['label'] ?? $code);
			// an advisory condition is shown and counted, and never holds the record back
			$result['advisory'] = !empty($condition['advisory']);
			// a field that is not filled in: the editor screens where it can be, since a short editor may not carry it
			if (!$result['ok'] && (($element = (string)($condition['filled'] ?? $condition['date_reached'] ?? $condition['element'] ?? '')) !== '')) {
				$result['where'] = self::screensOf($t_record->tableName(), $element);
			}
			$tests[(string)$code] = $result;
			if (!$result['ok'] && !$result['advisory']) { $ok = false; }
		}
		return ['ok' => $ok, 'tests' => $tests];
	}
	# -------------------------------------------------------
	/** Does a record match { element = code, value_in = [codes], not = 1 }? Used by "only_if". */
	private static function applies(BaseModel $t_record, array $spec) : bool {
		$wanted = array_map('strval', is_array($spec['value_in'] ?? null) ? $spec['value_in'] : [(string)($spec['value_in'] ?? '')]);
		$values = (array)$t_record->get(self::spec($t_record->tableName(), (string)($spec['element'] ?? '')), ['returnAsArray' => true, 'convertCodesToIdno' => true]);
		$match = sizeof(array_intersect(array_map('strval', $values), $wanted)) > 0;
		return empty($spec['not']) ? $match : !$match;
	}
	# -------------------------------------------------------
	/** Ids of relationship type codes between two tables; codes that do not exist are left out */
	private static function relationshipTypeIDs(string $table, string $other, array $codes) : array {
		$path = Datamodel::getPath($table, $other);
		$rel_table = (is_array($path) && (sizeof($path) === 3)) ? array_keys($path)[1] : null;
		if (!$rel_table || !($t_rel = Datamodel::getInstance($rel_table, true))) { return []; }
		$ids = [];
		$qr = (new Db())->query("SELECT type_id, type_code FROM ca_relationship_types WHERE table_num = ?", [(int)$t_rel->tableNum()]);
		while($qr->nextRow()) { if (in_array((string)$qr->get('type_code'), $codes, true)) { $ids[(string)$qr->get('type_code')] = (int)$qr->get('type_id'); } }
		return $ids;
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
			$options = [];
			$types = array_values(array_filter((array)($spec['types'] ?? []), 'strlen'));
			if (sizeof($types)) {
				// the roles named do not exist on this installation: the condition does not apply
				if (!sizeof(self::relationshipTypeIDs($table, $other, $types))) { return ['ok' => true, 'skip' => true, 'count' => null, 'total' => null]; }
				$options['restrictToRelationshipTypes'] = $types;
			}
			$relations = (array)$t_record->getRelatedItems($other, $options);
			// "relation_filled": the relationship itself must carry a value (the date of an authorisation);
			// ignored while that element does not exist
			$wanted = (string)($spec['relation_filled'] ?? '');
			$path = Datamodel::getPath($table, $other);
			$rel_table = (is_array($path) && (sizeof($path) === 3)) ? array_keys($path)[1] : null;
			if (!strlen($wanted) || !$rel_table || !ca_metadata_elements::getElementID($wanted)) {
				$result['ok'] = sizeof($relations) > 0;
				return $result;
			}
			foreach($relations as $relation) {
				if (($t_rel = self::load($rel_table, (int)($relation['relation_id'] ?? 0))) && strlen(trim((string)$t_rel->get("{$rel_table}.{$wanted}")))) { $result['ok'] = true; break; }
			}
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
	/** Editor screens ("editor › screen") on which an element of a table is placed; empty when on none */
	private static function screensOf(string $table, string $element) : array {
		static $cache = [];
		$code = (strpos($element, '.') === false) ? $element : explode('.', $element)[1];
		if (isset($cache[$key = $table.'/'.$code])) { return $cache[$key]; }
		$out = [];
		try {
			global $g_ui_locale_id;
			$o_db = new Db();
			$qr = $o_db->query("SELECT DISTINCT u.ui_id, s.screen_id FROM ca_editor_ui_bundle_placements p
				INNER JOIN ca_editor_ui_screens s ON s.screen_id = p.screen_id INNER JOIN ca_editor_uis u ON u.ui_id = s.ui_id
				WHERE u.editor_type = ? AND p.bundle_name IN (?, ?) ORDER BY u.ui_id, s.`rank`", [(int)Datamodel::getTableNum($table), $code, $table.'.'.$code]);
			while($qr->nextRow()) {
				$names = [];
				foreach([['ca_editor_ui_labels', 'ui_id'], ['ca_editor_ui_screen_labels', 'screen_id']] as [$label_table, $key_field]) {
					$qr_l = $o_db->query("SELECT name FROM {$label_table} WHERE {$key_field} = ? ORDER BY (locale_id = ?) DESC LIMIT 1", [(int)$qr->get($key_field), (int)$g_ui_locale_id]);
					if ($qr_l->nextRow()) { $names[] = trim((string)$qr_l->get('name')); }
				}
				if (sizeof($names) === 2) { $out[] = join(' › ', $names); }
			}
		} catch (Throwable $e) { $out = []; }
		return $cache[$key] = array_values(array_unique($out));
	}
	# -------------------------------------------------------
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

		$path = Datamodel::getPath($table, 'ca_objects');
		$rel_table = (is_array($path) && (sizeof($path) === 3)) ? array_keys($path)[1] : null;
		// relationships whose own status says the object is out of the file (withdrawn from a loan) do not count
		$ignored = array_map('strval', array_filter((array)($condition['ignored_statuses'] ?? []), 'strlen'));
		$status_element = (string)($condition['status_element'] ?? '');
		$filter = sizeof($ignored) && $rel_table && $status_element && ca_metadata_elements::getElementID($status_element);

		// object_id => relationships (relation table instance ids) with the record or its children
		$objects = [];
		foreach($record_ids as $record_id) {
			$t = ($record_id === (int)$t_record->getPrimaryKey()) ? $t_record : self::load($table, $record_id);
			if (!$t) { continue; }
			foreach((array)$t->getRelatedItems('ca_objects', $options) as $rel) {
				if (!($object_id = (int)($rel['object_id'] ?? 0))) { continue; }
				if ($filter && ($t_rel = self::load($rel_table, (int)($rel['relation_id'] ?? 0)))
					&& in_array((string)$t_rel->get("{$rel_table}.{$status_element}", ['convertCodesToIdno' => true]), $ignored, true)) { continue; }
				$objects[$object_id][] = (int)($rel['relation_id'] ?? 0);
			}
		}
		$total = sizeof($objects);
		$passing = 0;
		$passed = [];	// object_id => true

		if (isset($condition['has_record']) && is_array($condition['has_record'])) {
			$covered = self::objectsWithRecord($table, $record_ids, $condition['has_record']);
			foreach(array_intersect(array_keys($objects), $covered) as $object_id) { $passed[(int)$object_id] = true; }
			$passing = sizeof($passed);
		} elseif (isset($condition['relation_filled']) || isset($condition['relation_date_reached'])) {
			$code = (string)($condition['relation_filled'] ?? $condition['relation_date_reached']);
			foreach($objects as $object_id => $relation_ids) {
				foreach($relation_ids as $relation_id) {
					if (!$rel_table || !($t_rel = self::load($rel_table, $relation_id))) { continue; }
					if (isset($condition['relation_filled'])) {
						if (strlen(trim((string)$t_rel->get("{$rel_table}.{$code}")))) { $passing++; $passed[(int)$object_id] = true; continue 2; }
					} else {
						$bounds = self::dateBounds($t_rel, "{$rel_table}.{$code}");
						if (!is_null($bounds) && ($bounds['start'] <= time())) { $passing++; $passed[(int)$object_id] = true; continue 2; }
					}
				}
			}
		} else {
			$passing = $total;		// no test: the objects only have to be there
			$passed = array_fill_keys(array_keys($objects), true);
		}

		$ok = (($condition['objects'] ?? 'all') === 'any') ? ($passing > 0) : (($total > 0) && ($passing === $total));
		// the objects still expected, by name, so that the user does not have to look for them
		$missing = [];
		foreach(array_slice(array_diff(array_keys($objects), array_keys($passed)), 0, self::NAMED) as $object_id) {
			if ($t_object = self::load('ca_objects', (int)$object_id)) { $missing[] = trim((string)$t_object->getLabelForDisplay().' ('.(string)$t_object->get('ca_objects.idno').')'); }
		}
		return ['ok' => $ok, 'count' => $passing, 'total' => $total, 'missing' => $missing, 'missing_more' => max(0, $total - $passing - sizeof($missing))];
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
