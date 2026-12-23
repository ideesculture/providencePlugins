<?php
/**
 * Creates the records a chain describes, from an origin record: one per object linked to the origin,
 * or a single one, each linked to its object(s) and to the origin, and never twice.
 */
class RecordChain {
	# -------------------------------------------------------
	/** @var Configuration */
	private $config;
	# -------------------------------------------------------
	public function __construct(Configuration $config) {
		$this->config = $config;
	}
	# -------------------------------------------------------
	/** Chains that start from a record, keyed by their code */
	public function chainsFor(BaseModel $t_origin) : array {
		$chains = $this->config->getAssoc('chains');
		$found = [];
		foreach(is_array($chains) ? $chains : [] as $code => $chain) {
			if (($chain['from_table'] ?? null) !== $t_origin->tableName()) { continue; }
			$types = $chain['from_types'] ?? null;
			if (is_array($types) && sizeof($types) && !in_array($t_origin->getTypeCode(), $types, true)) { continue; }
			if (!self::typeExists((string)($chain['create_table'] ?? ''), (string)($chain['create_type'] ?? ''))) { continue; }		// type withdrawn from this installation
			$found[$code] = $chain;
		}
		return $found;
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
		$options = ['returnAs' => 'ids'];
		if (is_array($chain['objects_through'] ?? null) && sizeof($chain['objects_through'])) { $options['restrictToRelationshipTypes'] = $chain['objects_through']; }
		$ids = $t_origin->getRelatedItems('ca_objects', $options);
		return is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : [];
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
		$ids = $t_origin->getRelatedItems($create_table, ['returnAs' => 'ids', 'restrictToTypes' => [(string)$chain['create_type']]]);
		if (!is_array($ids) || !sizeof($ids)) { return $found; }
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
				if (strlen($value)) { $t_record->addAttribute(['locale_id' => $g_ui_locale_id, (string)$target => $value], (string)$target); }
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
		if ($t_record->numErrors()) { throw new Exception(join('; ', $t_record->getErrors())); }
		return (int)$t_record->getPrimaryKey();
	}
	# -------------------------------------------------------
}
