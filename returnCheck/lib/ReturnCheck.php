<?php
/**
 * Reads and writes what the return check screen works on: the objects of a file, the relationship that
 * carries their return date, the locations, the movement.
 */
class ReturnCheck {
	# -------------------------------------------------------
	private $settings;
	# -------------------------------------------------------
	public function __construct(array $settings) {
		$this->settings = $settings;
	}
	# -------------------------------------------------------
	/** Definition of the file a record is, or null */
	public function fileFor(BaseModel $t_record) : ?array {
		$type = method_exists($t_record, 'getTypeCode') ? (string)$t_record->getTypeCode() : '';
		foreach($this->settings['files'] as $code => $file) {
			if ((string)($file['table'] ?? '') !== $t_record->tableName()) { continue; }
			$types = array_filter((array)($file['types'] ?? []), 'strlen');
			if (sizeof($types) && !in_array($type, $types, true)) { continue; }
			return $file + ['code' => (string)$code];
		}
		return null;
	}
	# -------------------------------------------------------
	/**
	 * Files that have left (away_element, away_values) on which an object still is, its return not checked in.
	 * Returns their names, as "title (number)".
	 */
	public function filesAway(ca_objects $t_object) : array {
		$out = [];
		if (!$t_object->getPrimaryKey()) { return $out; }
		foreach($this->settings['files'] as $file) {
			$element = (string)($file['away_element'] ?? ''); $values = array_values(array_filter(array_map('strval', (array)($file['away_values'] ?? [])), 'strlen'));
			$table = (string)($file['table'] ?? '');
			if (($element === '') || !sizeof($values) || !ca_metadata_elements::getElementID($element) || !($link = self::linkTable($table)) || !($t_file = Datamodel::getInstance($table, true))) { continue; }
			$options = ['returnAs' => 'array'];
			$through = array_values(array_filter((array)($file['objects_through'] ?? []), 'strlen'));
			if (sizeof($through)) { $options['restrictToRelationshipTypes'] = $through; }
			$types = array_values(array_filter((array)($file['types'] ?? []), 'strlen'));
			if (sizeof($types)) { $options['restrictToTypes'] = $types; }
			foreach((array)$t_object->getRelatedItems($table, $options) as $rel) {
				if (!($t_file->load((int)$rel[$t_file->primaryKey()]))) { continue; }
				if (!sizeof(array_intersect((array)$t_file->get("{$table}.{$element}", ['returnAsArray' => true, 'convertCodesToIdno' => true]), $values))) { continue; }
				// back already for this object: the return date is on the relationship
				if (($return = (string)($file['return_element'] ?? '')) !== '') {
					$t_rel = Datamodel::getInstance($link, true);
					if ($t_rel && $t_rel->load((int)$rel['relation_id']) && (trim((string)$t_rel->get("{$link}.{$return}")) !== '')) { continue; }
				}
				$out[] = trim((string)$t_file->getLabelForDisplay().' ('.(string)$t_file->get("{$table}.idno").')');
			}
		}
		return array_values(array_unique($out));
	}
	# -------------------------------------------------------
	/** True when movements are followed for the type of the record */
	public function movementsFollowed(BaseModel $t_record) : bool {
		if (!strlen($var = $this->settings['movements_off_var'])) { return true; }
		$o_vars = new ApplicationVars();
		$off = $o_vars->getVar($var);
		return empty($off[$t_record->tableName()][(string)$t_record->getTypeCode()]);
	}
	# -------------------------------------------------------
	/** Name of the table linking a table to objects */
	public static function linkTable(string $table) : ?string {
		$path = Datamodel::getPath($table, 'ca_objects');
		return (is_array($path) && (sizeof($path) === 3)) ? (string)array_keys($path)[1] : null;
	}
	# -------------------------------------------------------
	/** First date of an element as [text, unix start], or null */
	private static function date(BaseModel $t, string $spec) : ?array {
		$o_tep = new TimeExpressionParser();
		foreach((array)$t->get($spec, ['returnAsArray' => true]) as $value) {
			$value = trim((string)$value);
			if (strlen($value) && $o_tep->parse($value)) {
				$stamps = $o_tep->getUnixTimestamps();
				$start = (int)($stamps['start'] ?? 0); $end = (int)($stamps['end'] ?? $start);
				// a single day reads the same everywhere on the screen, however the element displays it
				if ($start && (($end - $start) < 86400)) { $value = date('d/m/Y', $start); }
				return ['text' => $value, 'start' => $start];
			}
		}
		return null;
	}
	# -------------------------------------------------------
	/**
	 * Objects of a file: [relation_id => ['relation_id', 'object_id', 'idno', 'label', 'expected' => text,
	 *   'late' => bool, 'returned' => text or null, 'home_location_id']]
	 */
	public function rows(BaseModel $t_record, array $file) : array {
		if (!($rel_table = self::linkTable($t_record->tableName()))) { return []; }
		$options = [];
		$through = array_values(array_filter((array)($file['objects_through'] ?? []), 'strlen'));
		if (sizeof($through)) { $options['restrictToRelationshipTypes'] = $through; }
		$related = $t_record->getRelatedItems('ca_objects', $options);
		$rows = [];
		foreach(is_array($related) ? $related : [] as $item) {
			$relation_id = (int)($item['relation_id'] ?? 0); $object_id = (int)($item['object_id'] ?? 0);
			if (!$relation_id || !$object_id) { continue; }
			$t_rel = Datamodel::getInstance($rel_table, false);
			$t_object = new ca_objects();
			if (!$t_rel->load($relation_id) || !$t_object->load($object_id) || $t_object->get('deleted')) { continue; }
			$expected = !empty($file['expected_element']) ? self::date($t_rel, "{$rel_table}.".$file['expected_element']) : null;
			$returned = self::date($t_rel, "{$rel_table}.".$file['return_element']);
			$rows[$relation_id] = [
				'relation_id' => $relation_id, 'object_id' => $object_id,
				'idno' => (string)$t_object->get('ca_objects.idno'), 'label' => (string)$t_object->getLabelForDisplay(),
				'expected' => $expected ? $expected['text'] : '', 'late' => $expected && !$returned && ($expected['start'] < time()),
				'returned' => $returned ? $returned['text'] : null,
				'home_location_id' => $t_object->hasField('home_location_id') ? (int)$t_object->get('home_location_id') : 0
			];
		}
		uasort($rows, fn($a, $b) => strnatcasecmp($a['idno'], $b['idno']));
		return $rows;
	}
	# -------------------------------------------------------
	/** Storage locations: [location_id => ['idno', 'label' => full path]] */
	public function locations() : array {
		$ids = ca_storage_locations::find(['deleted' => 0], ['returnAs' => 'ids', 'limit' => $this->settings['max_locations']]);
		$locations = [];
		$qr = (is_array($ids) && sizeof($ids)) ? caMakeSearchResult('ca_storage_locations', $ids) : null;
		while($qr && $qr->nextHit()) {
			if (!(int)$qr->get('ca_storage_locations.parent_id')) { continue; }		// root of the hierarchy
			$locations[(int)$qr->get('ca_storage_locations.location_id')] = [
				'idno' => (string)$qr->get('ca_storage_locations.idno'),
				'label' => (string)$qr->get('ca_storage_locations.hierarchy.preferred_labels.name', ['delimiter' => ' › '])
			];
		}
		// When every filed location hangs from the same top one (a single building), its name opens each
		// line and says nothing: it is left out of the paths below it.
		$tops = [];
		foreach($locations as $location) { if (strpos($location['label'], ' › ') !== false) { $tops[explode(' › ', $location['label'], 2)[0]] = true; } }
		if (sizeof($tops) === 1) {
			$top = array_key_first($tops).' › ';
			foreach($locations as $id => $location) { if (strpos($location['label'], $top) === 0) { $locations[$id]['label'] = substr($location['label'], strlen($top)); } }
		}
		uasort($locations, fn($a, $b) => strnatcasecmp($a['label'], $b['label']));
		return $locations;
	}
	# -------------------------------------------------------
	/**
	 * Movement for objects put back in locations, linked to the file.
	 *
	 * @param array $placed [object_id => location_id]
	 * @return string|null label of the movement, null when none could be created
	 */
	public function createMovement(BaseModel $t_file, array $file, array $placed, string $date, array &$errors) : ?string {
		global $g_ui_locale_id;
		$movement = $this->settings['movement'];
		if (!sizeof($placed) || empty($movement['type'])) { return null; }
		$file_table = $t_file->tableName(); $file_id = (int)$t_file->getPrimaryKey();
		$title = trim(strtr((string)($movement['title'] ?? '^file'), ['^file_idno' => (string)$t_file->get("{$file_table}.idno"), '^file' => (string)$t_file->getLabelForDisplay()]));
		$t_movement = new ca_movements();
		if (!(int)$t_movement->getTypeIDForCode((string)$movement['type'])) { return null; }	// movement type withdrawn from this installation
		$t_movement->set('type_id', (string)$movement['type']);
		if ($t_movement->hasField('access')) { $t_movement->set('access', 0); }
		if ($t_movement->hasField('status')) { $t_movement->set('status', 0); }
		// number of the movement: a template of the numbering scheme when it holds %, otherwise the text itself
		$idno = trim(strtr((string)($movement['idno'] ?? '%'), ['^file_idno' => (string)$t_file->get("{$file_table}.idno"), '^date' => preg_replace('/[^0-9]/', '', $date)]));
		if (strpos($idno, '%') !== false) { $t_movement->setIdnoWithTemplate($idno); } else { $t_movement->set('idno', $idno); }
		if (!empty($movement['date_element'])) { $t_movement->addAttribute(['locale_id' => $g_ui_locale_id, (string)$movement['date_element'] => $date], (string)$movement['date_element']); }
		$t_movement->insert();
		if ($t_movement->numErrors()) { $errors[] = join('; ', $t_movement->getErrors()); return null; }
		$t_movement->addLabel([$t_movement->getLabelDisplayField() => $title], $g_ui_locale_id, null, true);
		foreach(array_keys($placed) as $object_id) { $t_movement->addRelationship('ca_objects', (int)$object_id, (string)($movement['object_relationship'] ?? '')); }
		foreach(array_unique(array_values($placed)) as $location_id) { $t_movement->addRelationship('ca_storage_locations', (int)$location_id, (string)($movement['location_relationship'] ?? '')); }
		if (!empty($file['movement_relationship'])) { $t_movement->addRelationship($file_table, $file_id, (string)$file['movement_relationship']); }
		if ($t_movement->numErrors()) { $errors[] = join('; ', $t_movement->getErrors()); }
		return $title.' ('.(string)$t_movement->get('ca_movements.idno').')';
	}
	# -------------------------------------------------------
}
