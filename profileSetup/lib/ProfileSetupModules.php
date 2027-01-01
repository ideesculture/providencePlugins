<?php
/**
 * Optional modules of a shared profile: a group of fields, lists, record types, relationship types, editors
 * and editor screens an establishment may not want. Removing a module deletes them from the data model.
 * It is refused while a value, a record or a relationship of the module exists: nothing typed is ever lost.
 * A module removed can only come back by loading its part of the profile again.
 */
class ProfileSetupModules {
	# -------------------------------------------------------
	/** Modules of the configuration, with a clean shape */
	public static function modules(array $settings) : array {
		$out = [];
		foreach((array)($settings['modules'] ?? []) as $code => $module) {
			if (!is_array($module)) { continue; }
			$list = fn($key) => array_values(array_map('strval', is_array($module[$key] ?? null) ? $module[$key] : []));
			$map = fn($key) => array_map(fn($v) => array_values(array_map('strval', (array)$v)), array_filter((array)($module[$key] ?? []), 'is_array'));
			$out[(string)$code] = ['label' => (string)($module['label'] ?? $code), 'description' => (string)($module['description'] ?? ''),
				'elements' => $list('elements'), 'lists' => $list('lists'), 'editors' => $list('editors'), 'displays' => $list('displays'),
				'types' => $map('types'), 'relationship_types' => $map('relationship_types'), 'screens' => $map('screens')];
		}
		return $out;
	}
	# -------------------------------------------------------
	/** Ids of an element and of its sub-elements */
	private static function elementIds(Db $o_db, string $code) : array {
		$qr = $o_db->query("SELECT element_id FROM ca_metadata_elements WHERE element_code = ?", [$code]);
		if (!$qr->nextRow()) { return []; }
		$ids = [(int)$qr->get('element_id')];
		$qr = $o_db->query("SELECT element_id FROM ca_metadata_elements WHERE hier_element_id = ?", [$ids[0]]);
		while($qr->nextRow()) { $ids[] = (int)$qr->get('element_id'); }
		return array_values(array_unique($ids));
	}
	# -------------------------------------------------------
	private static function typeId(Db $o_db, string $table, string $code) : ?int {
		if (!($t_instance = Datamodel::getInstance($table, true)) || !method_exists($t_instance, 'getTypeListCode')) { return null; }
		$qr = $o_db->query("SELECT i.item_id FROM ca_list_items i INNER JOIN ca_lists l ON l.list_id = i.list_id WHERE l.list_code = ? AND i.idno = ? AND i.deleted = 0", [$t_instance->getTypeListCode(), $code]);
		return $qr->nextRow() ? (int)$qr->get('item_id') : null;
	}
	# -------------------------------------------------------
	/**
	 * State of a module: ['present' => parts still in the data model, 'values' => values typed in its fields,
	 * 'records' => records of its types, 'relations' => relationships of its types]
	 */
	public static function state(array $module) : array {
		$o_db = new Db(); $state = ['present' => 0, 'values' => 0, 'records' => 0, 'relations' => 0];
		foreach($module['elements'] as $code) {
			if (!sizeof($ids = self::elementIds($o_db, $code))) { continue; }
			$state['present']++;
			$qr = $o_db->query("SELECT COUNT(DISTINCT a.attribute_id) AS n FROM ca_attributes a INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id WHERE a.element_id = ? AND (v.value_longtext1 IS NOT NULL OR v.item_id IS NOT NULL OR v.value_decimal1 IS NOT NULL OR v.value_integer1 IS NOT NULL)", [$ids[0]]);
			if ($qr->nextRow()) { $state['values'] += (int)$qr->get('n'); }
		}
		foreach($module['types'] as $table => $codes) {
			$t_instance = Datamodel::getInstance($table, true);
			foreach($codes as $code) {
				if (!($type_id = self::typeId($o_db, $table, $code))) { continue; }
				$state['present']++;
				$qr = $o_db->query("SELECT COUNT(*) AS n FROM {$table} WHERE type_id = ?".($t_instance->hasField('deleted') ? ' AND deleted = 0' : ''), [$type_id]);
				if ($qr->nextRow()) { $state['records'] += (int)$qr->get('n'); }
			}
		}
		foreach($module['relationship_types'] as $table => $codes) {
			if (!($t_rel = Datamodel::getInstance($table, true))) { continue; }
			foreach($codes as $code) {
				$qr = $o_db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND type_code = ?", [(int)$t_rel->tableNum(), $code]);
				if (!$qr->nextRow()) { continue; }
				$state['present']++;
				$qr2 = $o_db->query("SELECT COUNT(*) AS n FROM {$table} WHERE type_id = ?", [(int)$qr->get('type_id')]);
				if ($qr2->nextRow()) { $state['relations'] += (int)$qr2->get('n'); }
			}
		}
		foreach($module['editors'] as $code) { $qr = $o_db->query("SELECT ui_id FROM ca_editor_uis WHERE editor_code = ?", [$code]); if ($qr->nextRow()) { $state['present']++; } }
		foreach($module['lists'] as $code) { $qr = $o_db->query("SELECT list_id FROM ca_lists WHERE list_code = ?", [$code]); if ($qr->nextRow()) { $state['present']++; } }
		return $state;
	}
	# -------------------------------------------------------
	/**
	 * Removes a module from the data model. Returns ['ok' => bool, 'removed' => what was deleted, 'errors' => texts].
	 * Nothing is touched when a value, a record or a relationship of the module exists.
	 */
	public static function remove(array $module) : array {
		$state = self::state($module);
		if ($state['values'] || $state['records'] || $state['relations']) { return ['ok' => false, 'removed' => [], 'errors' => ['in_use'], 'state' => $state]; }
		$o_db = new Db(); $removed = []; $errors = [];
		$delete = function($t_instance, string $what) use (&$removed, &$errors) {
			$t_instance->setMode(ACCESS_WRITE);
			$t_instance->delete(true, ['hard' => true]);
			if ($t_instance->numErrors()) { $errors[] = $what.' : '.join('; ', $t_instance->getErrors()); } else { $removed[] = $what; }
		};
		// editors and editor screens of the module
		foreach($module['editors'] as $code) {
			$qr = $o_db->query("SELECT ui_id FROM ca_editor_uis WHERE editor_code = ?", [$code]);
			if (!$qr->nextRow()) { continue; }
			// the screens go first (those of the editor, then the node that holds them), then the editor
			$ui_id = (int)$qr->get('ui_id'); $before = sizeof($errors);
			$qr = $o_db->query("SELECT screen_id FROM ca_editor_ui_screens WHERE ui_id = ? ORDER BY (parent_id IS NULL), screen_id", [$ui_id]);
			while($qr->nextRow()) { $t_screen = new ca_editor_ui_screens((int)$qr->get('screen_id')); $t_screen->setMode(ACCESS_WRITE); $t_screen->delete(true, ['hard' => true]); if ($t_screen->numErrors()) { $errors[] = "editor $code : ".join('; ', $t_screen->getErrors()); } }
			if (sizeof($errors) === $before) { $delete(new ca_editor_uis($ui_id), "editor $code"); }
		}
		foreach($module['screens'] as $editor => $idnos) {
			foreach($idnos as $idno) {
				$qr = $o_db->query("SELECT s.screen_id FROM ca_editor_ui_screens s INNER JOIN ca_editor_uis u ON u.ui_id = s.ui_id WHERE u.editor_code = ? AND s.idno = ?", [$editor, $idno]);
				while($qr->nextRow()) { $delete(new ca_editor_ui_screens((int)$qr->get('screen_id')), "screen $editor/$idno"); }
			}
		}
		foreach($module['displays'] as $code) {
			$qr = $o_db->query("SELECT display_id FROM ca_bundle_displays WHERE display_code = ?", [$code]);
			if ($qr->nextRow()) { $delete(new ca_bundle_displays((int)$qr->get('display_id')), "display $code"); }
		}
		// fields: their blocks leave every editor and every display, then the field itself goes
		foreach($module['elements'] as $code) {
			if (!sizeof(self::elementIds($o_db, $code))) { continue; }
			foreach(['ca_editor_ui_bundle_placements', 'ca_bundle_display_placements'] as $placements) {
				$o_db->query("DELETE FROM {$placements} WHERE bundle_name = ? OR bundle_name LIKE ? OR bundle_name LIKE ?", ['ca_attribute_'.$code, '%.'.$code, '%.'.$code.'.%']);
			}
			$t_element = ca_metadata_elements::getInstance($code);
			if ($t_element && $t_element->getPrimaryKey()) { $delete($t_element, "field $code"); }
		}
		foreach($module['relationship_types'] as $table => $codes) {
			if (!($t_rel = Datamodel::getInstance($table, true))) { continue; }
			foreach($codes as $code) {
				$qr = $o_db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND type_code = ?", [(int)$t_rel->tableNum(), $code]);
				if ($qr->nextRow()) { $delete(new ca_relationship_types((int)$qr->get('type_id')), "relationship type $table/$code"); }
			}
		}
		// record types, in the order of the configuration (a type before the group that holds it)
		foreach($module['types'] as $table => $codes) {
			foreach($codes as $code) { if ($type_id = self::typeId($o_db, $table, $code)) { $delete(new ca_list_items($type_id), "type $table/$code"); } }
		}
		// lists no field reads any more
		foreach($module['lists'] as $code) {
			$qr = $o_db->query("SELECT l.list_id, (SELECT COUNT(*) FROM ca_metadata_elements e WHERE e.list_id = l.list_id) AS n FROM ca_lists l WHERE l.list_code = ?", [$code]);
			if (!$qr->nextRow()) { continue; }
			if ((int)$qr->get('n')) { $errors[] = "list $code : still read by a field"; continue; }
			// the values go first, the deepest ones before those that hold them, then the list
			$list_id = (int)$qr->get('list_id'); $before = sizeof($errors);
			$qr = $o_db->query("SELECT item_id FROM ca_list_items WHERE list_id = ? ORDER BY (parent_id IS NULL), hier_left DESC", [$list_id]);
			while($qr->nextRow()) { $t_value = new ca_list_items((int)$qr->get('item_id')); $t_value->setMode(ACCESS_WRITE); $t_value->delete(true, ['hard' => true]); if ($t_value->numErrors()) { $errors[] = "list $code : ".join('; ', $t_value->getErrors()); } }
			if (sizeof($errors) === $before) { $delete(new ca_lists($list_id), "list $code"); }
		}
		CompositeCache::flush();
		return ['ok' => !sizeof($errors), 'removed' => $removed, 'errors' => $errors, 'state' => self::state($module)];
	}
	# -------------------------------------------------------
}
