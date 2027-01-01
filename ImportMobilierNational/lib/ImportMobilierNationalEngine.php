<?php
/**
 * Creates the object record of a normalised notice, in the fields named by the configuration, and
 * returns the report: what was taken, what was not and why. Nothing is left out silently.
 *
 * Normalised notice: number, root, is_set, title, denominations[], description, date, materials,
 * dimensions[height|width|depth => metres], authors[[surname, forename, group]], not_taken[], source.
 *
 * Report: ok, object_id, message, duplicate[[object_id, number]], warnings[], siblings[],
 * taken[[field, value]], not_taken[[field, value, reason]], created_entities[[entity_id, name]].
 */
require_once(__CA_MODELS_DIR__.'/ca_objects.php');
require_once(__CA_MODELS_DIR__.'/ca_entities.php');
require_once(__CA_MODELS_DIR__.'/ca_locales.php');
require_once(__CA_MODELS_DIR__.'/ca_metadata_elements.php');
require_once(__CA_LIB_DIR__.'/Parsers/TimeExpressionParser.php');

class ImportMobilierNationalEngine {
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
	/** What the import would write; nothing is written */
	public function preview(array $notice) : array { return $this->run($notice, false); }
	/** Creates the record */
	public function import(array $notice) : array { return $this->run($notice, true); }
	# -------------------------------------------------------
	# Targets
	# -------------------------------------------------------
	/**
	 * A field of the configuration: null when the key is empty, or
	 * [code, element_id, datatype, list_id, container (code of the top element), label], or ['error' => reason]
	 */
	private function target(string $code) : ?array {
		if ($code === '') { return null; }
		$qr = $this->db->query("
			SELECT e.element_id, e.datatype, e.list_id, e.parent_id, r.element_code container, r.element_id container_id
			FROM ca_metadata_elements e INNER JOIN ca_metadata_elements r ON r.element_id = e.hier_element_id
			WHERE e.element_code = ?
		", [$code]);
		if (!$qr->nextRow()) { return ['error' => IdC::_t('the field %1 named by the configuration does not exist in this base', $code)]; }
		$label = (string)ca_metadata_elements::getElementLabel((int)$qr->get('element_id'));
		$target = ['code' => $code, 'element_id' => (int)$qr->get('element_id'), 'datatype' => (int)$qr->get('datatype'), 'list_id' => (int)$qr->get('list_id'),
			'container' => (string)$qr->get('container'), 'label' => ($label !== '') ? $label : $code];
		// CollectiveAccess drops without a word a value written in a field that the type of record does not offer
		if (!$this->offered((int)$qr->get('container_id'))) { return ['error' => IdC::_t('the field « %1 » is not offered for this type of object record', $target['label'])]; }
		return $target;
	}
	# -------------------------------------------------------
	/** True when the field is offered for object records of the configured type (or of a type above it, or of every type) */
	private function offered(int $container_id) : bool {
		$type_id = (int)caGetListItemID('object_types', $this->settings['object_type']);
		$qr = $this->db->query("
			SELECT r.restriction_id FROM ca_metadata_type_restrictions r
			LEFT JOIN ca_list_items t ON t.item_id = r.type_id
			LEFT JOIN ca_list_items o ON o.item_id = ?
			WHERE r.element_id = ? AND r.table_num = 57 AND (r.type_id IS NULL OR (t.list_id = o.list_id AND t.hier_left <= o.hier_left AND t.hier_right >= o.hier_right)) LIMIT 1
		", [$type_id, $container_id]);
		return (bool)$qr->nextRow();
	}
	# -------------------------------------------------------
	/** Entry of a list whose name or code matches one of the candidates: [item_id, name] or null */
	private function listItem(int $list_id, array $candidates) : ?array {
		$index = [];
		$qr = $this->db->query("
			SELECT i.item_id, i.idno, l.name_singular FROM ca_list_items i
			INNER JOIN ca_list_item_labels l ON l.item_id = i.item_id AND l.is_preferred = 1
			WHERE i.list_id = ? AND i.deleted = 0 AND i.parent_id IS NOT NULL
		", [$list_id]);
		while ($qr->nextRow()) {
			foreach ([ImportMobilierNationalSource::normalize($qr->get('name_singular')), ImportMobilierNationalSource::normalize($qr->get('idno'))] as $key) {
				if (($key !== '') && !isset($index[$key])) { $index[$key] = [(int)$qr->get('item_id'), (string)$qr->get('name_singular')]; }
			}
		}
		foreach ($candidates as $candidate) {
			$key = ImportMobilierNationalSource::normalize($candidate);
			foreach ([$key, preg_replace('!s$!', '', $key)] as $try) { if (($try !== '') && isset($index[$try])) { return $index[$try]; } }
		}
		// second pass: first word of each candidate ("Fauteuil Jockey" -> "fauteuil")
		foreach ($candidates as $candidate) {
			$words = explode(' ', ImportMobilierNationalSource::normalize($candidate));
			if ((sizeof($words) < 2) || (strlen($words[0]) < 4)) { continue; }
			foreach ([$words[0], preg_replace('!s$!', '', $words[0])] as $try) { if (isset($index[$try])) { return $index[$try]; } }
		}
		return null;
	}
	# -------------------------------------------------------
	/**
	 * Value to write for a piece of information, according to the type of its field.
	 * @return array ['value' => mixed, 'shown' => string] or ['error' => reason]
	 */
	private function valueFor(array $target, array $candidates) : array {
		$text = (string)reset($candidates);
		switch ($target['datatype']) {
			case 1:		// text
			case 5:		// url
				return ['value' => $text, 'shown' => $text];
			case 2:		// date
				$o_tep = new TimeExpressionParser(null, $this->settings['locale']);
				return $o_tep->parse($text) ? ['value' => $text, 'shown' => $text] : ['error' => IdC::_t('date not recognised by CollectiveAccess')];
			case 3:		// list
				$item = $this->listItem($target['list_id'], $candidates);
				return $item ? ['value' => $item[0], 'shown' => $item[1]] : ['error' => IdC::_t('no matching entry in the list of the field « %1 »', $target['label'])];
			case 11:	// integer
			case 12:	// number
				return is_numeric(str_replace(',', '.', $text)) ? ['value' => $text, 'shown' => $text] : ['error' => IdC::_t('not a number')];
			default:
				return ['error' => IdC::_t('the field « %1 » takes its values from a thesaurus or a service: to fill in by hand', $target['label'])];
		}
	}
	# -------------------------------------------------------
	# Records already in the base
	# -------------------------------------------------------
	/** SQL fragments to search the place where the number is kept: [from, column, extra parameters] */
	private function numberQuery() : ?array {
		if ($this->settings['number_target'] === 'idno') { return ['', 'o.idno', []]; }
		if (!($target = $this->target($this->settings['number_target'])) || isset($target['error'])) { return null; }
		return ["INNER JOIN ca_attributes a ON a.row_id = o.object_id AND a.table_num = 57 INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ?", 'TRIM(v.value_longtext1)', [$target['element_id']]];
	}
	# -------------------------------------------------------
	/** Object record already carrying this number: [object_id, number] or null */
	public function existing(string $number) : ?array {
		$number = trim($number);
		if (($number === '') || !($q = $this->numberQuery())) { return null; }
		$qr = $this->db->query("SELECT o.object_id FROM ca_objects o {$q[0]} WHERE o.deleted = 0 AND {$q[1]} = ? LIMIT 1", array_merge($q[2], [$number]));
		return $qr->nextRow() ? ['object_id' => (int)$qr->get('object_id'), 'number' => $number] : null;
	}
	# -------------------------------------------------------
	/** Records whose number belongs to the same set: "GMT 14231", "GMT 14231/2". Ten at most. */
	private function siblings(string $root) : array {
		$root = trim($root);
		if (($root === '') || !($q = $this->numberQuery())) { return []; }
		$like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $root);
		$qr = $this->db->query("
			SELECT DISTINCT o.object_id, {$q[1]} number FROM ca_objects o {$q[0]}
			WHERE o.deleted = 0 AND ({$q[1]} = ? OR {$q[1]} LIKE ? OR {$q[1]} LIKE ?) ORDER BY o.object_id LIMIT 10
		", array_merge($q[2], [$root, $like.'/%', $like.' (%']));
		$out = [];
		while ($qr->nextRow()) { $out[] = ['object_id' => (int)$qr->get('object_id'), 'number' => (string)$qr->get('number')]; }
		return $out;
	}
	# -------------------------------------------------------
	# Authors
	# -------------------------------------------------------
	/** Entities whose name matches, whatever the case, the accents and the order of the two parts: [[entity_id, name], ...] */
	private function entities(array $author) : array {
		$wanted = array_values(array_filter([ImportMobilierNationalSource::normalize($author['surname'] ?? ''), ImportMobilierNationalSource::normalize($author['forename'] ?? '')], 'strlen'));
		if (!sizeof($wanted)) { return []; }
		sort($wanted);
		$key = join(' ', $wanted);
		$key_words = explode(' ', $key); sort($key_words);
		$first = explode(' ', ImportMobilierNationalSource::normalize($author['surname'] ?? '') ?: $wanted[0])[0];
		$qr = $this->db->query("
			SELECT DISTINCT l.entity_id, l.forename, l.surname, l.displayname FROM ca_entity_labels l
			INNER JOIN ca_entities e ON e.entity_id = l.entity_id AND e.deleted = 0
			WHERE l.forename LIKE ? OR l.surname LIKE ? OR l.displayname LIKE ?
		", ['%'.$first.'%', '%'.$first.'%', '%'.$first.'%']);
		$out = [];
		while ($qr->nextRow()) {
			$parts = array_values(array_filter([ImportMobilierNationalSource::normalize($qr->get('forename')), ImportMobilierNationalSource::normalize($qr->get('surname'))], 'strlen'));
			sort($parts);
			$display = explode(' ', ImportMobilierNationalSource::normalize($qr->get('displayname'))); sort($display);
			if ((join(' ', $parts) === $key) || ($display === $key_words)) { $out[(int)$qr->get('entity_id')] = [(int)$qr->get('entity_id'), (string)$qr->get('displayname')]; }
		}
		return array_values($out);
	}
	# -------------------------------------------------------
	/** Name parts of an author as this base files them: [forename, surname, displayname] */
	private function entityName(array $author) : array {
		$surname = trim((string)($author['surname'] ?? '')); $forename = trim((string)($author['forename'] ?? ''));
		if ($this->settings['author_name_order'] === 'reversed') {
			$upper = mb_strtoupper($surname, 'UTF-8');
			return ['forename' => $upper, 'surname' => $forename, 'displayname' => trim($upper.' '.$forename)];
		}
		$surname = mb_convert_case(mb_strtolower($surname, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
		return ['forename' => $forename, 'surname' => $surname, 'displayname' => trim($forename.' '.$surname)];
	}
	# -------------------------------------------------------
	/** Creates the entity of an author: [entity_id, name], or null and $error */
	private function createEntity(array $author, int $locale_id, &$error) : ?array {
		$name = $this->entityName($author);
		$t_entity = new ca_entities();
		$t_entity->set(['type_id' => $this->settings['author_entity_type'], 'idno' => '', 'locale_id' => $locale_id, 'access' => 0, 'status' => 0]);
		$t_entity->insert();
		if ($t_entity->numErrors()) { $error = join(' ; ', $t_entity->getErrors()); return null; }
		$t_entity->addLabel($name, $locale_id, null, true);
		if ($t_entity->numErrors()) { $error = join(' ; ', $t_entity->getErrors()); $t_entity->delete(true, ['hard' => true]); return null; }
		return [(int)$t_entity->getPrimaryKey(), $name['displayname']];
	}
	# -------------------------------------------------------
	/** Length in metres written the way records are typed: "48 cm", "78,5 cm", "0,60 m" */
	public static function length(float $metres, string $unit) : string {
		if ($unit === 'm') {
			$s = number_format($metres, 3, ',', '');
			if (substr($s, -4) === ',000') { return substr($s, 0, -4).' m'; }
			return ((substr($s, -1) === '0') ? substr($s, 0, -1) : $s).' m';
		}
		return rtrim(rtrim(number_format($metres * 100, 2, ',', ''), '0'), ',').' cm';
	}
	# -------------------------------------------------------
	# Import
	# -------------------------------------------------------
	private function run(array $notice, bool $write) : array {
		$s = $this->settings;
		$result = ['ok' => false, 'object_id' => null, 'message' => '', 'duplicate' => [], 'siblings' => [], 'warnings' => [], 'taken' => [], 'not_taken' => (array)($notice['not_taken'] ?? []), 'created_entities' => []];
		$number = trim((string)($notice['number'] ?? ''));
		if ($number === '') { $result['message'] = IdC::_t('The notice has no inventory number: no record created.'); return $result; }
		if (($s['number_target'] !== 'idno') && (!($number_target = $this->target($s['number_target'])) || isset($number_target['error']) || ($number_target['datatype'] !== 1))) {
			$result['message'] = IdC::_t('The field of the inventory number (%1) named by the configuration is not a text field of this base: no record created.', $s['number_target']); return $result;
		}
		if (!($type_id = (int)caGetListItemID('object_types', $s['object_type']))) {
			$result['message'] = IdC::_t('The object type %1 named by the configuration does not exist in this base: no record created.', $s['object_type']); return $result;
		}
		if ($existing = $this->existing($number)) {
			$result['message'] = IdC::_t('The inventory number « %1 » is already carried by a record. No record created.', $number);
			$result['duplicate'] = [$existing];
			return $result;
		}
		// sets: a base often numbers the pieces ("GMT 14231/2") when the source publishes the set ("GMT 14231")
		if ((($root = trim((string)($notice['root'] ?? ''))) !== '') && sizeof($siblings = $this->siblings($root))) {
			if (!empty($notice['is_set'])) {
				$result['message'] = IdC::_t('The notice « %1 » describes the set %2, of which elements are already in the base. No record created.', $number, $root);
				$result['duplicate'] = $siblings;
				return $result;
			}
			$result['warnings'][] = IdC::_t('Other elements of the set %1 are already in the base. Check that it is not the same item before importing.', $root);
			$result['siblings'] = $siblings;
		}
		$locale_id = (int)ca_locales::codeToID($s['locale']);

		// --- what would be written ---------------------------------------------------------------
		$title = trim(strip_tags((string)($notice['title'] ?? '')));
		$denominations = array_values(array_filter(array_map('strval', (array)($notice['denominations'] ?? [])), 'strlen'));
		$name = ($title !== '') ? $title : (sizeof($denominations) ? $denominations[0] : $number);
		$result['taken'][] = [IdC::_t('Inventory number'), $number];
		$result['taken'][] = [IdC::_t('Name of the record'), $name];

		$attributes = [];	// [container code, [element code => value], field label, value shown]
		$pieces = [
			'title_element' => [IdC::_t('Title'), ($title !== '') ? [$title] : []],
			'denomination_element' => [IdC::_t('Denomination / domain'), $denominations],
			'description_element' => [IdC::_t('Description'), (($d = trim((string)($notice['description'] ?? ''))) !== '') ? [$d] : []],
			'date_element' => [IdC::_t('Date of creation'), (($d = trim((string)($notice['date'] ?? ''))) !== '') ? [$d] : []],
			'materials_element' => [IdC::_t('Materials and techniques'), (($d = trim((string)($notice['materials'] ?? ''))) !== '') ? [$d] : []],
			'source_element' => [IdC::_t('Source'), (($d = trim((string)($notice['source'] ?? ''))) !== '') ? [$d] : []]
		];
		foreach ($pieces as $key => $piece) {
			list($source_label, $candidates) = $piece;
			if (!sizeof($candidates)) { continue; }
			$shown = join(' ; ', array_unique($candidates));
			if (!($target = $this->target($s[$key]))) {
				// the title and the first denomination may already be the name of the record; the source text is only written on request
				if (($key === 'source_element') || (($key === 'title_element') && ($name === $title)) || (($key === 'denomination_element') && ($name === $denominations[0]) && (sizeof($denominations) === 1))) { continue; }
				$result['not_taken'][] = [$source_label, $shown, IdC::_t('no field is named for it in the configuration of the plugin')];
				continue;
			}
			if (isset($target['error'])) { $result['not_taken'][] = [$source_label, $shown, $target['error']]; continue; }
			$value = $this->valueFor($target, $candidates);
			if (isset($value['error'])) { $result['not_taken'][] = [$source_label, $shown, $value['error']]; continue; }
			$attributes[] = [$target['container'], [$target['code'] => $value['value']], $target['label'], mb_substr((string)$value['shown'], 0, 160).(mb_strlen((string)$value['shown']) > 160 ? '…' : '')];
		}
		// dimensions
		$dims = (array)($notice['dimensions'] ?? []);
		if (sizeof($dims)) {
			$conf = $s['dimensions']; $values = []; $shown = []; $unit = (($conf['unit'] ?? 'cm') === 'm') ? 'm' : 'cm';
			$names = ['height' => IdC::_t('height'), 'width' => IdC::_t('width'), 'depth' => IdC::_t('depth')];
			$container = $this->target((string)($conf['container'] ?? ''));
			foreach ($names as $key => $label) {
				if (!isset($dims[$key]) || !is_numeric($dims[$key]) || ((float)$dims[$key] <= 0)) { continue; }
				$text = self::length((float)$dims[$key], $unit);
				$target = $container && !isset($container['error']) ? $this->target((string)($conf[$key] ?? '')) : null;
				if (!$target || isset($target['error']) || ($target['datatype'] !== 8) || ($target['container'] !== $container['code'])) {
					$result['not_taken'][] = [IdC::_t('Dimensions').' ('.$label.')', $text, IdC::_t('no length field is named for it in the configuration of the plugin')];
					continue;
				}
				$values[$target['code']] = $text; $shown[] = $label.' '.$text;
			}
			if (sizeof($values)) { $attributes[] = [$container['code'], $values, $container['label'], join(', ', $shown)]; }
		}
		foreach ($attributes as $attribute) { $result['taken'][] = [$attribute[2], $attribute[3]]; }

		// authors: one matching entity -> linked; several -> flagged, none linked; none -> created when allowed
		$authors = [];	// [entity_id|null, name shown, author]
		foreach ((array)($notice['authors'] ?? []) as $author) {
			if (!is_array($author) || (trim(($author['surname'] ?? '').($author['forename'] ?? '')) === '')) { continue; }
			$source_name = trim(($author['forename'] ?? '').' '.($author['surname'] ?? ''));
			if ($s['author_relationship'] === '') { $result['not_taken'][] = [IdC::_t('Author'), $source_name, IdC::_t('no relationship type is named for the authors in the configuration of the plugin')]; continue; }
			if (!empty($author['group'])) { $result['not_taken'][] = [IdC::_t('Author'), $source_name, IdC::_t('group or collective author: no entity is created for it, to link by hand')]; continue; }
			$found = $this->entities($author);
			if (sizeof($found) === 1) {
				$authors[] = [$found[0][0], $found[0][1], $author];
				$result['taken'][] = [IdC::_t('Author (existing entity)'), $found[0][1]];
			} elseif (sizeof($found) > 1) {
				$list = join(', ', array_map(fn($c) => $c[1].' (id '.$c[0].')', $found));
				$result['not_taken'][] = [IdC::_t('Author'), $source_name, IdC::_t('several entities match, none is linked: %1', $list)];
				$result['warnings'][] = IdC::_t('Author « %1 »: several entities match (%2). None is linked, to choose by hand in the record.', $source_name, $list);
			} elseif (!$s['author_create'] || ($s['author_entity_type'] === '')) {
				$result['not_taken'][] = [IdC::_t('Author'), $source_name, IdC::_t('no entity of this name in the base, and the plugin is set not to create any')];
			} else {
				$authors[] = [null, $this->entityName($author)['displayname'], $author];
				$result['taken'][] = [IdC::_t('Author (new entity)'), $this->entityName($author)['displayname']];
			}
		}

		if (!$write) { $result['ok'] = true; return $result; }

		// --- writing -----------------------------------------------------------------------------
		$t_object = new ca_objects();
		$t_object->set(['type_id' => $type_id, 'idno' => ($s['number_target'] === 'idno') ? $number : '', 'locale_id' => $locale_id, 'access' => 0, 'status' => 0]);
		$t_object->insert();
		if ($t_object->numErrors()) { $result['message'] = IdC::_t('The record could not be created: %1', join(' ; ', $t_object->getErrors())); $result['taken'] = []; return $result; }
		$result['object_id'] = $object_id = (int)$t_object->getPrimaryKey();

		$failed = [];	// [field, value, reason]
		$t_object->addLabel(['name' => $name], $locale_id, null, true);
		if ($t_object->numErrors()) { $failed[] = [IdC::_t('Name of the record'), $name, join(' ; ', $t_object->getErrors())]; $t_object->clearErrors(); }
		if ($s['number_target'] !== 'idno') { array_unshift($attributes, [$number_target['container'], [$number_target['code'] => $number], IdC::_t('Inventory number'), $number]); }
		// lengths are written with a decimal comma: read in the locale of the record, whatever the language of the interface
		global $g_ui_locale;
		$ui_locale = $g_ui_locale; $g_ui_locale = $s['locale'];
		try {
			foreach ($attributes as $attribute) {
				$t_object->addAttribute(array_merge($attribute[1], ['locale_id' => $locale_id]), $attribute[0]);
				$t_object->update();
				if ($t_object->numErrors()) { $failed[] = [$attribute[2], $attribute[3], join(' ; ', $t_object->getErrors())]; $t_object->clearErrors(); }
			}
		} finally { $g_ui_locale = $ui_locale; }
		foreach ($authors as $author) {
			$label = $author[0] ? IdC::_t('Author (existing entity)') : IdC::_t('Author (new entity)');
			if (!$author[0]) {
				if (!($created = $this->createEntity($author[2], $locale_id, $error))) { $failed[] = [$label, $author[1], IdC::_t('entity not created: %1', $error)]; continue; }
				$author[0] = $created[0];
				$result['created_entities'][] = $created;
			}
			$t_object->addRelationship('ca_entities', $author[0], $s['author_relationship']);
			if ($t_object->numErrors()) { $failed[] = [$label, $author[1], join(' ; ', $t_object->getErrors())]; $t_object->clearErrors(); }
		}
		// a field refused at writing goes from "taken" to "not taken"
		foreach ($failed as $row) {
			foreach ($result['taken'] as $i => $taken) { if (($taken[0] === $row[0]) && ($taken[1] === $row[1])) { unset($result['taken'][$i]); } }
			$result['not_taken'][] = [$row[0], $row[1], IdC::_t('refused by CollectiveAccess: %1', $row[2])];
		}
		$result['taken'] = array_values($result['taken']);
		$result['ok'] = true;
		$result['message'] = IdC::_t('Record created.');
		return $result;
	}
	# -------------------------------------------------------
}
