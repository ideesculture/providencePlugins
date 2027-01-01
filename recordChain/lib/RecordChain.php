<?php
/**
 * Creates the records a chain describes, from an origin record: one per object linked to the origin,
 * or a single one, each linked to its object(s) and to the origin, and never twice.
 */
class RecordChain {
	# -------------------------------------------------------
	/** @var RecordChainConfig */
	private $config;
	# -------------------------------------------------------
	public function __construct($config) {
		$this->config = $config;
	}
	# -------------------------------------------------------
	/** Chains that start from a record, keyed by their code */
	public function chainsFor(BaseModel $t_origin, $t_user=null) : array {
		$chains = $this->config->getAssoc('chains');
		$found = [];
		foreach(is_array($chains) ? $chains : [] as $code => $chain) {
			if (!is_array($chain) || (($chain['from_table'] ?? null) !== $t_origin->tableName())) { continue; }
			$types = $chain['from_types'] ?? null;
			if (is_array($types) && sizeof($types) && !in_array($t_origin->getTypeCode(), $types, true)) { continue; }
			if (!self::typeExists((string)($chain['create_table'] ?? ''), (string)($chain['create_type'] ?? ''))) { continue; }		// type withdrawn from this installation
			if (is_array($chain['only_if'] ?? null) && !self::applies($t_origin, $chain['only_if'])) { continue; }
			if ($t_user && !self::mayCreate($t_user, $chain)) { continue; }
			$found[$code] = $chain;
		}
		return $found;
	}
	# -------------------------------------------------------
	/** Does the origin match { element = code, value_in = [codes] }? A chain may be offered for some records only. */
	private static function applies(BaseModel $t_origin, array $spec) : bool {
		$wanted = array_map('strval', is_array($spec['value_in'] ?? null) ? $spec['value_in'] : [(string)($spec['value_in'] ?? '')]);
		$values = (array)$t_origin->get($t_origin->tableName().'.'.(string)($spec['element'] ?? ''), ['returnAsArray' => true, 'convertCodesToIdno' => true]);
		return sizeof(array_intersect(array_map('strval', $values), $wanted)) > 0;
	}
	# -------------------------------------------------------
	/** May the user create records of the table and type a chain creates? */
	public static function mayCreate($t_user, array $chain) : bool {
		$table = (string)($chain['create_table'] ?? '');
		if (!$t_user || !$t_user->getPrimaryKey() || !$t_user->canDoAction('can_create_'.$table)) { return false; }
		return !method_exists($t_user, 'getTypeAccessLevel') || ((int)$t_user->getTypeAccessLevel($table, (string)($chain['create_type'] ?? '')) >= __CA_BUNDLE_ACCESS_EDIT__);
	}
	# -------------------------------------------------------
	/** True when a type code of a table is still in use: not deleted (withdrawn types are logically deleted) */
	private static function typeExists(string $table, string $code) : bool {
		$t_instance = Datamodel::getInstance($table, true);
		if (!$t_instance || !method_exists($t_instance, 'getTypeListCode') || !($list_code = $t_instance->getTypeListCode())) { return false; }
		$o_db = new Db();
		$qr = $o_db->query("SELECT COUNT(*) AS n FROM ca_list_items i INNER JOIN ca_lists l ON l.list_id = i.list_id WHERE l.list_code = ? AND i.idno = ? AND i.deleted = 0", [$list_code, $code]);
		return $qr->nextRow() && ((int)$qr->get('n') > 0);
	}
	# -------------------------------------------------------
	/** Objects of the origin a chain applies to */
	public function objectsOf(BaseModel $t_origin, array $chain) : array {
		$options = [];
		if (is_array($chain['objects_through'] ?? null) && sizeof($chain['objects_through'])) { $options['restrictToRelationshipTypes'] = $chain['objects_through']; }
		$table = $t_origin->tableName();
		// relationships whose own status says the object left the file (withdrawn from a loan) are left out
		$ignored = is_array($chain['objects_ignored'] ?? null) ? $chain['objects_ignored'] : [];
		$status_element = (string)($ignored['status_element'] ?? '');
		$statuses = array_map('strval', array_filter((array)($ignored['ignored_statuses'] ?? []), 'strlen'));
		$rel_table = (string)$t_origin->getRelationshipTableName('ca_objects');
		$filter = sizeof($statuses) && $rel_table && $status_element && ca_metadata_elements::getElementID($status_element);

		$ids = [];
		foreach($this->originAndChildren($t_origin, !empty($chain['include_children'])) as $record_id) {
			$t = ($record_id === (int)$t_origin->getPrimaryKey()) ? $t_origin : Datamodel::getInstance($table, false);
			if (($t !== $t_origin) && !$t->load($record_id)) { continue; }
			foreach((array)$t->getRelatedItems('ca_objects', $options) as $relation) {
				if (!($object_id = (int)($relation['object_id'] ?? 0))) { continue; }
				if ($filter) {
					$t_rel = Datamodel::getInstance($rel_table, false);
					if ($t_rel->load((int)($relation['relation_id'] ?? 0)) && in_array((string)$t_rel->get("{$rel_table}.{$status_element}", ['convertCodesToIdno' => true]), $statuses, true)) { continue; }
				}
				$ids[$object_id] = true;
			}
		}
		return array_keys($ids);
	}
	# -------------------------------------------------------
	/** The origin and, on request, its descendants (the rooms of an exhibition), as primary keys */
	private function originAndChildren(BaseModel $t_origin, bool $include_children) : array {
		$ids = [(int)$t_origin->getPrimaryKey()];
		if (!$include_children || !$t_origin->hasField('parent_id')) { return $ids; }
		$o_db = new Db();
		$pk = $t_origin->primaryKey(); $table = $t_origin->tableName();
		$deleted = $t_origin->hasField('deleted') ? ' AND deleted = 0' : '';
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
	/**
	 * What a run would do, without doing it.
	 *
	 * @return array ['objects' => all object ids, 'missing' => object ids still without a record (per_object), 'single_missing' => bool]
	 */
	public function plan(BaseModel $t_origin, array $chain) : array {
		$objects = $this->objectsOf($t_origin, $chain);
		$existing = $this->existing($t_origin, $chain);
		if (empty($chain['per_object'])) {
			return ['objects' => $objects, 'missing' => [], 'single_missing' => !sizeof($existing['records'])];
		}
		return ['objects' => $objects, 'missing' => array_values(array_diff($objects, $existing['objects'])), 'single_missing' => false];
	}
	# -------------------------------------------------------
	/** Records this chain already created from the origin, and the objects they cover */
	private function existing(BaseModel $t_origin, array $chain) : array {
		$found = ['records' => [], 'objects' => []];
		$create_table = (string)$chain['create_table'];
		// with include_children, what was created from a room counts for the exhibition too
		$ids = [];
		foreach($this->originAndChildren($t_origin, !empty($chain['include_children'])) as $record_id) {
			$t = ($record_id === (int)$t_origin->getPrimaryKey()) ? $t_origin : Datamodel::getInstance($t_origin->tableName(), false);
			if (($t !== $t_origin) && !$t->load($record_id)) { continue; }
			$linked = $t->getRelatedItems($create_table, ['returnAs' => 'ids', 'restrictToTypes' => [(string)$chain['create_type']]]);
			$ids = array_merge($ids, is_array($linked) ? $linked : []);
		}
		if (!sizeof($ids)) { return $found; }
		$values = is_array($chain['values'] ?? null) ? $chain['values'] : [];
		$unique_on = is_array($chain['unique_on'] ?? null) ? $chain['unique_on'] : [];
		foreach(array_unique($ids) as $id) {
			$t_record = Datamodel::getInstance($create_table, false);
			if (!$t_record->load((int)$id) || (bool)$t_record->get('deleted')) { continue; }
			foreach($unique_on as $code) {
				$current = (string)$t_record->get("{$create_table}.{$code}", ['convertCodesToIdno' => true]);
				if ($current !== (string)($values[$code] ?? '')) { continue 2; }
			}
			$found['records'][] = (int)$id;
			$object_ids = $t_record->getRelatedItems('ca_objects', ['returnAs' => 'ids']);
			foreach(is_array($object_ids) ? $object_ids : [] as $object_id) { $found['objects'][] = (int)$object_id; }
		}
		$found['objects'] = array_values(array_unique($found['objects']));
		return $found;
	}
	# -------------------------------------------------------
	/**
	 * Creates the missing records of a chain.
	 *
	 * @param array|null $only_objects for a chain that creates one record per object: the objects to create records for (default: all)
	 * @return array ['created' => ids of the new records, 'errors' => messages]
	 */
	public function run(BaseModel $t_origin, array $chain, ?array $only_objects=null) : array {
		$result = ['created' => [], 'errors' => []];
		$plan = $this->plan($t_origin, $chain);
		if (is_array($only_objects) && !empty($chain['per_object'])) { $plan['missing'] = array_values(array_intersect($plan['missing'], array_map('intval', $only_objects))); }
		$batches = empty($chain['per_object']) ? ($plan['single_missing'] ? [$plan['objects']] : []) : array_map(fn($id) => [$id], $plan['missing']);
		$max = max(1, (int)$this->config->get('max_records_per_run'));
		if (sizeof($batches) > $max) {
			$result['errors'][] = recordChainPlugin::message($this->config, 'too_many', sizeof($batches), $max);
			return $result;
		}
		foreach($batches as $object_ids) {
			try {
				if ($id = $this->create($t_origin, $chain, $object_ids)) { $result['created'][] = $id; }
			} catch (Exception $e) {
				$result['errors'][] = $e->getMessage();
			}
		}
		return $result;
	}
	# -------------------------------------------------------
	private function create(BaseModel $t_origin, array $chain, array $object_ids) : ?int {
		global $g_ui_locale_id;
		$create_table = (string)$chain['create_table'];
		// Read before anything is written: see ChainController::Run() on shared instances
		$origin_table = $t_origin->tableName();
		$origin_id = (int)$t_origin->getPrimaryKey();
		// A fresh instance for each record: the shared one kept by the data model would carry over the previous record
		$t_record = Datamodel::getInstance($create_table, false);
		$t_object = sizeof($object_ids) ? new ca_objects((int)$object_ids[0]) : null;

		$t_record->set('type_id', (string)$chain['create_type']);
		if ($t_record->hasField('access')) { $t_record->set('access', 0); }
		if ($t_record->hasField('status')) { $t_record->set('status', 0); }
		$t_record->setIdnoWithTemplate((string)($chain['idno_template'] ?? '%') ?: '%');
		foreach(is_array($chain['values'] ?? null) ? $chain['values'] : [] as $code => $value) {
			$t_record->addAttribute(['locale_id' => $g_ui_locale_id, $code => $value], $code);
		}
		// Values copied from the origin and from the object, element by element. Empty sources are skipped;
		// containers are not copied.
		foreach(['copy_from_origin' => $t_origin, 'copy_from_object' => $t_object] as $key => $t_source) {
			if (!$t_source || !is_array($chain[$key] ?? null)) { continue; }
			foreach($chain[$key] as $target => $source) {
				$spec = (strpos((string)$source, '.') === false) ? $t_source->tableName().'.'.$source : (string)$source;
				$value = trim((string)$t_source->get($spec, ['convertCodesToIdno' => true]));
				if (!strlen($value)) { continue; }
				// "container.field" writes one field of a container; a bare code writes a plain element
				$parts = explode('.', (string)$target, 2);
				$t_record->addAttribute(['locale_id' => $g_ui_locale_id, (string)end($parts) => $value], (string)$parts[0]);
			}
		}
		$t_record->insert();
		if ($t_record->numErrors()) { throw new Exception(join('; ', $t_record->getErrors())); }

		$title = strtr((string)($chain['title'] ?? '^origin'), [
			'^origin_idno' => (string)$t_origin->get($t_origin->tableName().'.idno'),
			'^origin' => (string)$t_origin->getLabelForDisplay(),
			'^object_idno' => $t_object ? (string)$t_object->get('ca_objects.idno') : '',
			'^object' => $t_object ? (string)$t_object->getLabelForDisplay() : ''
		]);
		$t_record->addLabel([$t_record->getLabelDisplayField() => trim($title)], $g_ui_locale_id, null, true);

		foreach($object_ids as $object_id) {
			$t_record->addRelationship('ca_objects', (int)$object_id, (string)$chain['object_relationship']);
		}
		$t_record->addRelationship($origin_table, $origin_id, (string)$chain['origin_relationship']);
		$new_id = (int)$t_record->getPrimaryKey();

		// People of the origin carried over, role by role: { role on the origin = role on the new record }
		foreach(is_array($chain['copy_entities'] ?? null) ? $chain['copy_entities'] : [] as $from_role => $to_role) {
			$entity_ids = $t_origin->getRelatedItems('ca_entities', ['returnAs' => 'ids', 'restrictToRelationshipTypes' => [(string)$from_role]]);
			foreach(array_unique(is_array($entity_ids) ? $entity_ids : []) as $entity_id) { $t_record->addRelationship('ca_entities', (int)$entity_id, (string)$to_role); }
		}
		// The record of the same kind the object already had, linked as the one this record follows
		if (!empty($chain['previous_relationship']) && (sizeof($object_ids) === 1) && ($previous_id = $this->previous($create_table, (string)$chain['create_type'], (int)$object_ids[0], $new_id))) {
			$t_record->addRelationship($create_table, $previous_id, (string)$chain['previous_relationship'], null, null, 'ltor');
		}
		if ($t_record->numErrors()) { throw new Exception(join('; ', $t_record->getErrors())); }
		return $new_id;
	}
	# -------------------------------------------------------
	/** Latest record of a type linked to an object, other than the one just created; null when none */
	private function previous(string $table, string $type, int $object_id, int $new_id) : ?int {
		$t_object = new ca_objects($object_id);
		$ids = $t_object->getRelatedItems($table, ['returnAs' => 'ids', 'restrictToTypes' => [$type]]);
		$ids = array_values(array_filter(array_unique(array_map('intval', is_array($ids) ? $ids : [])), fn($id) => $id && ($id !== $new_id)));
		if (!sizeof($ids)) { return null; }
		$t_instance = Datamodel::getInstance($table, true);
		$pk = $t_instance->primaryKey();
		$qr = (new Db())->query("SELECT MAX({$pk}) AS id FROM {$table} WHERE {$pk} IN (?)".($t_instance->hasField('deleted') ? ' AND deleted = 0' : ''), [$ids]);
		return ($qr->nextRow() && (int)$qr->get('id')) ? (int)$qr->get('id') : null;
	}
	# -------------------------------------------------------
}
