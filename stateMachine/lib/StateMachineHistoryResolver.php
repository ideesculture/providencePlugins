<?php
/**
 * State of a "derived" machine: read from the history of the record (history tracking policy of
 * CollectiveAccess) instead of being reached by transitions. Used for the current situation of objects.
 */
class StateMachineHistoryResolver {
	# -------------------------------------------------------
	/**
	 * @return array|null ['state' => code, 'record' => text naming the record the state comes from,
	 *                     'return' => date text or null, 'origin' => [table_num, row_id]], null when no rule applies
	 */
	public static function resolve(BaseModel $t_record, array $machine) : ?array {
		$policy = (string)$machine['policy'];
		if (!method_exists($t_record, 'getHistory') || !$t_record::isValidHistoryTrackingCurrentValuePolicy($policy)) { return null; }
		$history = $t_record->getHistory(['policy' => $policy, 'noCache' => true]);
		if (!is_array($history)) { return null; }
		$now = time();
		foreach($history as $entries) {				// most recent first
			foreach($entries as $entry) {
				if (($entry['status'] ?? null) === 'FUTURE') { continue; }
				if (!($rule = self::matchingRule($entry, $machine['rules']))) { continue; }
				if (self::ignoredByStatus($entry, $rule)) { continue; }		// not started, refused, closed...
				if (self::arrived($entry, $rule)) { continue; }				// a movement that reached its destination
				if (!self::through($t_record->tableName(), $entry, $rule)) { continue; }	// a relationship type that does not count
				$end = self::endOf($entry, $rule);
				// The relationship between the record and the entry may say more than the entry: this object
				// came back earlier than the others, or is expected back on a date of its own
				$own = self::relationDates($t_record->tableName(), $entry, $rule);
				if (!empty($rule['relation_end']) && (int)($entry['relation_id'] ?? 0)) {
					// the actual return is tracked object by object: a late object is still away, whatever the planned end.
					// A return dated today has happened: the object is back as soon as that day has begun, as the
					// count of returned works of the loan says (the timestamp is the last second of the day).
					if (!is_null($own['end']['timestamp']) && (($own['end']['timestamp'] - 86399) <= $now)) { continue; }
				} elseif (!is_null($end['timestamp']) && ($end['timestamp'] < $now)) {
					continue;		// over: look at older entries
				}
				if (!is_null($own['return']['text'])) { $end = $own['return']; }
				return [
					'state' => (string)$rule['state'],
					'record' => trim(html_entity_decode(strip_tags((string)($entry['display'] ?? '')), ENT_QUOTES)),
					'return' => $end['text'],
					'origin' => [(int)($entry['current_table_num'] ?? 0), (int)($entry['current_row_id'] ?? 0)]
				];
			}
		}
		return null;
	}
	# -------------------------------------------------------
	private static function matchingRule(array $entry, array $rules) : ?array {
		$table = Datamodel::getTableName((int)($entry['current_table_num'] ?? 0));
		foreach($rules as $rule) {
			if (!is_array($rule) || (($rule['table'] ?? null) !== $table) || empty($rule['state'])) { continue; }
			$types = $rule['types'] ?? null;
			if (is_array($types) && sizeof($types)) {
				$type_code = caGetListItemIdno((int)($entry['current_type_id'] ?? 0));
				if (!in_array($type_code, $types, true)) { continue; }
			}
			if (!self::valueMatches($entry, $rule)) { continue; }
			return $rule;
		}
		return null;
	}
	# -------------------------------------------------------
	/**
	 * A rule may depend on a value of the record behind the entry (keys value_of, value_in, value_not_in,
	 * value_inherited): the kind of room of a storage location, the nature of an exhibition, the purpose
	 * of a loan. True when the rule asks for nothing.
	 */
	private static function valueMatches(array $entry, array $rule) : bool {
		$specs = array_values(array_filter((array)($rule['value_of'] ?? []), 'strlen'));
		$in = array_map('strval', array_filter((array)($rule['value_in'] ?? []), 'strlen'));
		$not_in = array_map('strval', array_filter((array)($rule['value_not_in'] ?? []), 'strlen'));
		if (!sizeof($specs) || (!sizeof($in) && !sizeof($not_in))) { return true; }
		$table = (string)$rule['table'];
		$t = StateMachineConditions::load($table, (int)($entry['current_row_id'] ?? 0));
		$value = '';
		for($level = 0; $t && ($level < 12); $level++) {
			foreach($specs as $spec) {
				$read = $t->get((string)$spec, ['convertCodesToIdno' => true, 'returnAsArray' => true]);
				$read = array_values(array_filter(array_map('strval', is_array($read) ? $read : [$read]), 'strlen'));
				if (sizeof($read)) { $value = $read[0]; break 2; }
			}
			// nothing on the record: the value of the record it is filed under, when the rule says so (a showcase in an exhibition room)
			if (empty($rule['value_inherited']) || !$t->hasField('parent_id') || !($parent_id = (int)$t->get('parent_id'))) { break; }
			$t = StateMachineConditions::load($table, $parent_id);
		}
		if (sizeof($in)) { return ($value !== '') && in_array($value, $in, true); }
		return ($value !== '') && !in_array($value, $not_in, true);		// an empty value is not "another value"
	}
	# -------------------------------------------------------
	/** True when the status of the record behind the entry says the entry does not count (rule keys status_element, ignored_statuses) */
	private static function ignoredByStatus(array $entry, array $rule) : bool {
		$element = (string)($rule['status_element'] ?? '');
		$ignored = array_filter((array)($rule['ignored_statuses'] ?? []), 'strlen');
		if (($element === '') || !sizeof($ignored)) { return false; }
		if (!($t = StateMachineConditions::load((string)$rule['table'], (int)($entry['current_row_id'] ?? 0)))) { return false; }
		$status = (string)$t->get($rule['table'].'.'.$element, ['convertCodesToIdno' => true]);
		return ($status !== '') && in_array($status, array_map('strval', $ignored), true);
	}
	# -------------------------------------------------------
	/** False when the rule names relationship types (key through) and the relationship behind the entry is of another type */
	private static function through(string $table, array $entry, array $rule) : bool {
		$types = array_map('strval', array_filter((array)($rule['through'] ?? []), 'strlen'));
		$relation_id = (int)($entry['relation_id'] ?? 0);
		if (!sizeof($types) || !$relation_id) { return true; }
		$path = Datamodel::getPath($table, (string)$rule['table']);
		if (!is_array($path) || (sizeof($path) !== 3)) { return true; }
		if (!($t_rel = StateMachineConditions::load(array_keys($path)[1], $relation_id))) { return true; }
		return in_array((string)$t_rel->getRelationshipTypeCode(), $types, true);
	}
	# -------------------------------------------------------
	/** True when the record behind the entry is linked to a record of the table named by the rule key over_when_related */
	private static function arrived(array $entry, array $rule) : bool {
		$other = (string)($rule['over_when_related'] ?? '');
		if (($other === '') || !($t_other = Datamodel::getInstance($other, true))) { return false; }
		if (!($t = StateMachineConditions::load((string)$rule['table'], (int)($entry['current_row_id'] ?? 0)))) { return false; }
		return sizeof(array_filter((array)$t->get("{$other}.".$t_other->primaryKey(), ['returnAsArray' => true]))) > 0;
	}
	# -------------------------------------------------------
	/** End of the record behind a history entry: ['timestamp' => unix time or null, 'text' => displayable date or null] */
	private static function endOf(array $entry, array $rule) : array {
		$specs = $rule['end_date'] ?? null;
		if (!$specs || !($t = StateMachineConditions::load((string)$rule['table'], (int)$entry['current_row_id']))) { return ['timestamp' => null, 'text' => null]; }
		return self::lastDayOf($t, is_array($specs) ? $specs : [$specs]);
	}
	# -------------------------------------------------------
	private static function lastDayOf(BaseModel $t, array $specs) : array {
		foreach($specs as $spec) {
			if (is_null($bounds = StateMachineConditions::dateBounds($t, (string)$spec))) { continue; }
			$o_end = new TimeExpressionParser();
			$o_end->setUnixTimestamps($bounds['end'], $bounds['end']);
			return ['timestamp' => $bounds['end'], 'text' => $o_end->getText(['timeOmit' => true])];
		}
		return ['timestamp' => null, 'text' => null];
	}
	# -------------------------------------------------------
	/** Dates carried by the relationship: 'end' is the actual end for this record, 'return' its expected return */
	private static function relationDates(string $table, array $entry, array $rule) : array {
		$none = ['timestamp' => null, 'text' => null];
		$dates = ['end' => $none, 'return' => $none];
		$relation_id = (int)($entry['relation_id'] ?? 0);
		if (!$relation_id || (empty($rule['relation_end']) && empty($rule['relation_return']))) { return $dates; }
		$path = Datamodel::getPath($table, (string)$rule['table']);
		if (!is_array($path) || (sizeof($path) !== 3)) { return $dates; }
		$rel_table = array_keys($path)[1];
		if (!($t_rel = StateMachineConditions::load($rel_table, $relation_id))) { return $dates; }
		foreach(['end' => 'relation_end', 'return' => 'relation_return'] as $key => $option) {
			$codes = $rule[$option] ?? null;
			if (!$codes) { continue; }
			$dates[$key] = self::lastDayOf($t_rel, array_map(fn($c) => "{$rel_table}.{$c}", is_array($codes) ? $codes : [$codes]));
		}
		return $dates;
	}
	# -------------------------------------------------------
}
