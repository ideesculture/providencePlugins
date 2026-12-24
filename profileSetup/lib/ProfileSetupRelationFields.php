<?php
/**
 * Fields carried by relationships (objects of a loan, people of a loan...), as the setup screen shows
 * and changes them.
 *
 * What is shown, and in which order, is what the editing interface of the relationship table says: the
 * placements of its default screen, the one the core shows for a relationship. Hiding a field removes
 * its placement; the values typed in it stay in the database, and the placement is kept aside (with its
 * settings) to be put back as it was.
 *
 * "Full width" is a display hint for the relationTable plugin and the tables of the theme: it is stored
 * in an application variable these read, since a placement has no native setting for it.
 */
class ProfileSetupRelationFields {
	# -------------------------------------------------------
	/** Application variable: placements hidden from this screen, [relationship table => [field code => placement]] */
	const HIDDEN_VAR = 'profileSetup_relation_fields_hidden';
	/** Application variable read by relationTable: [relationship table => [field codes shown on a line of their own]] */
	const WIDE_VAR = 'relationTable_wide_columns';
	/** Application variable read by relationTable: [table => 0|1], is the record type shown beside a linked record */
	const TYPE_SHOWN_VAR = 'relationTable_item_type_shown';
	# -------------------------------------------------------
	/** Field code of a placement: its bundle name without the table or the "ca_attribute_" prefix */
	public static function code(string $bundle_name) : string {
		return (string)preg_replace('/^ca_attribute_/', '', (string)preg_replace('/^ca_[a-z_]+\./', '', $bundle_name));
	}
	# -------------------------------------------------------
	/** Plural name of a table, in the words of the plugin when the application has none in the user's language */
	private static function tableName(string $table) : string {
		$t_instance = Datamodel::getInstance($table, true);
		return IdC::_t((string)$t_instance->getProperty('NAME_PLURAL'));
	}
	# -------------------------------------------------------
	/** Editing interfaces of relationship tables, with the screen the core shows: [table => ['ui_id', 'screen_id']] */
	private static function interfaces() : array {
		$o_db = new Db();
		$qr = $o_db->query("
			SELECT u.ui_id, u.editor_type, s.screen_id
			FROM ca_editor_uis u INNER JOIN ca_editor_ui_screens s ON s.ui_id = u.ui_id
			WHERE s.parent_id IS NOT NULL
			ORDER BY u.ui_id, s.is_default DESC, s.rank, s.screen_id");
		$found = [];
		while($qr->nextRow()) {
			$t_rel = Datamodel::getInstanceByTableNum((int)$qr->get('editor_type'), true);
			if (!$t_rel || !($t_rel instanceof BaseRelationshipModel) || isset($found[$t_rel->tableName()])) { continue; }
			$found[$t_rel->tableName()] = ['ui_id' => (int)$qr->get('ui_id'), 'screen_id' => (int)$qr->get('screen_id')];
		}
		return $found;
	}
	# -------------------------------------------------------
	private static function placements(int $screen_id) : array {
		$o_db = new Db();
		$qr = $o_db->query("SELECT placement_id, placement_code, bundle_name, `rank` FROM ca_editor_ui_bundle_placements WHERE screen_id = ? ORDER BY `rank`, placement_id", [$screen_id]);
		$rows = [];
		while($qr->nextRow()) { $rows[self::code((string)$qr->get('bundle_name'))] = $qr->getRow(); }
		return $rows;
	}
	# -------------------------------------------------------
	/** Metadata elements declared for a relationship table, placed or not: [code => datatype] */
	private static function elements(int $table_num) : array {
		$o_db = new Db();
		$qr = $o_db->query("
			SELECT DISTINCT e.element_code, e.datatype
			FROM ca_metadata_type_restrictions r INNER JOIN ca_metadata_elements e ON e.element_id = r.element_id
			WHERE r.table_num = ? AND e.parent_id IS NULL
			ORDER BY e.element_id", [$table_num]);
		$rows = [];
		while($qr->nextRow()) { $rows[(string)$qr->get('element_code')] = (int)$qr->get('datatype'); }
		return $rows;
	}
	# -------------------------------------------------------
	/**
	 * What the setup screen shows: one entry per relationship table that carries fields.
	 * [table => ['label', 'ui_id', 'screen_id', 'fields' => [code => ['label', 'shown', 'wide', 'can_wide']]]]
	 * Shown fields first, in their order; then the hidden ones.
	 */
	public static function describe() : array {
		$o_vars = new ApplicationVars();
		$hidden = $o_vars->getVar(self::HIDDEN_VAR);
		$wide = $o_vars->getVar(self::WIDE_VAR);
		$text = defined('__CA_ATTRIBUTE_VALUE_TEXT__') ? (int)__CA_ATTRIBUTE_VALUE_TEXT__ : 1;
		$plan = 31;		// floor plan (__CA_ATTRIBUTE_VALUE_FLOORPLAN__, only defined once its class is loaded): too wide for a column
		$tables = [];
		foreach(self::interfaces() as $table => $interface) {
			$t_rel = Datamodel::getInstance($table, true);
			$elements = self::elements((int)$t_rel->tableNum());
			$fields = [];
			foreach(self::placements($interface['screen_id']) as $code => $placement) { $fields[$code] = true; }
			foreach(array_keys(is_array($hidden[$table] ?? null) ? $hidden[$table] : []) as $code) { if (!isset($fields[$code])) { $fields[$code] = false; } }
			foreach(array_keys($elements) as $code) { if (!isset($fields[$code])) { $fields[$code] = false; } }
			if (!sizeof($fields)) { continue; }
			foreach($fields as $code => $shown) {
				$fields[$code] = [
					'label' => (string)($t_rel->getDisplayLabel($table.'.'.$code) ?: $code), 'shown' => $shown,
					'wide' => in_array($code, (array)($wide[$table] ?? []), true), 'can_wide' => in_array($elements[$code] ?? null, [$text, $plan], true)
				];
			}
			$tables[$table] = $interface + ['label' => self::tableName($t_rel->getLeftTableName()).' × '.self::tableName($t_rel->getRightTableName()), 'fields' => $fields];
		}
		return $tables;
	}
	# -------------------------------------------------------
	/**
	 * Applies what the form sent for the tables it showed.
	 * $posted: [table => ['order' => [codes, in the order of the screen], 'shown' => [code => 1], 'wide' => [code => 1]]]
	 *
	 * @return array ['changed' => int, 'journal' => [['action' => 'field_hidden'|'field_shown', 'table', 'code', 'label']], 'errors' => [string]]
	 */
	public static function save(array $posted) : array {
		$result = ['changed' => 0, 'journal' => [], 'errors' => []];
		$o_vars = new ApplicationVars();
		$hidden = $o_vars->getVar(self::HIDDEN_VAR); if (!is_array($hidden)) { $hidden = []; }
		$wide = $o_vars->getVar(self::WIDE_VAR); if (!is_array($wide)) { $wide = []; }
		$described = self::describe();
		foreach($described as $table => $info) {
			if (!is_array($posted[$table] ?? null)) { continue; }		// not on the form
			$order = array_values(array_filter(array_map('strval', (array)($posted[$table]['order'] ?? [])), fn($code) => isset($info['fields'][$code])));
			foreach(array_keys($info['fields']) as $code) { if (!in_array((string)$code, $order, true)) { $order[] = (string)$code; } }
			$shown = (array)($posted[$table]['shown'] ?? []);
			$placements = self::placements($info['screen_id']);
			$rank = 0;
			foreach($order as $code) {
				$label = $info['fields'][$code]['label'];
				if (empty($shown[$code])) {
					if (!isset($placements[$code])) { continue; }
					$t_placement = new ca_editor_ui_bundle_placements((int)$placements[$code]['placement_id']);
					if (!$t_placement->getPrimaryKey()) { continue; }
					$kept = ['bundle_name' => (string)$t_placement->get('bundle_name'), 'placement_code' => (string)$t_placement->get('placement_code'), 'settings' => $t_placement->get('settings')];
					$t_placement->delete(true);
					if ($t_placement->numErrors()) { $result['errors'][] = $label.' : '.join('; ', $t_placement->getErrors()); continue; }
					$hidden[$table][$code] = $kept;
					$result['journal'][] = ['action' => 'field_hidden', 'table' => $table, 'code' => $code, 'label' => $label];
					$result['changed']++;
					continue;
				}
				$rank++;
				if (isset($placements[$code])) {
					if ((int)$placements[$code]['rank'] !== $rank) {
						$t_placement = new ca_editor_ui_bundle_placements((int)$placements[$code]['placement_id']);
						$t_placement->set('rank', $rank);
						$t_placement->update();
						$result['changed']++;
					}
					continue;
				}
				// put back as it was, or placed for the first time
				$kept = is_array($hidden[$table][$code] ?? null) ? $hidden[$table][$code] : ['bundle_name' => $table.'.'.$code, 'placement_code' => $code, 'settings' => []];
				$t_placement = new ca_editor_ui_bundle_placements();
				$t_placement->set(['screen_id' => $info['screen_id'], 'bundle_name' => $kept['bundle_name'], 'placement_code' => $kept['placement_code'], 'rank' => $rank]);
				if (is_array($kept['settings']) && sizeof($kept['settings'])) { $t_placement->set('settings', $kept['settings']); }
				$t_placement->insert();
				if ($t_placement->numErrors()) { $result['errors'][] = $label.' : '.join('; ', $t_placement->getErrors()); continue; }
				unset($hidden[$table][$code]);
				$result['journal'][] = ['action' => 'field_shown', 'table' => $table, 'code' => $code, 'label' => $label];
				$result['changed']++;
			}
			$now_wide = array_values(array_filter(array_keys((array)($posted[$table]['wide'] ?? [])), fn($code) => !empty($info['fields'][$code]['can_wide'])));
			sort($now_wide);
			$before = (array)($wide[$table] ?? []); sort($before);
			if ($now_wide !== $before) { $result['changed']++; }
			if (sizeof($now_wide)) { $wide[$table] = $now_wide; } else { unset($wide[$table]); }
		}
		$o_vars->setVar(self::HIDDEN_VAR, $hidden);
		$o_vars->setVar(self::WIDE_VAR, $wide);
		$o_vars->save();
		return $result;
	}
	# -------------------------------------------------------
	/**
	 * Tables whose record type can be shown beside a linked record: [table => ['label', 'types' => [names], 'shown']]
	 * A table with a single type is left out: there is nothing to tell apart.
	 */
	public static function describeTypes(array $tables) : array {
		$chosen = (new ApplicationVars())->getVar(self::TYPE_SHOWN_VAR); if (!is_array($chosen)) { $chosen = []; }
		$hidden = self::typesHiddenByDefault();
		$described = [];
		foreach($tables as $table) {
			if (!($t_instance = Datamodel::getInstance($table, true)) || !method_exists($t_instance, 'getTypeList')) { continue; }
			$names = array_values(array_filter(array_map(fn($type) => (string)($type['name_singular'] ?? ''), (array)$t_instance->getTypeList())));
			if (sizeof($names) < 2) { continue; }
			$described[$table] = ['label' => self::tableName($table), 'types' => $names, 'shown' => isset($chosen[$table]) ? (bool)$chosen[$table] : !in_array($table, $hidden, true)];
		}
		return $described;
	}
	# -------------------------------------------------------
	/** Tables the relationTable plugin leaves without the type until told otherwise (its item_type_hidden_by_default setting) */
	private static function typesHiddenByDefault() : array {
		$path = __CA_APP_DIR__.'/plugins/relationTable/conf';
		$hidden = [];
		foreach([$path.'/relationTable.conf', $path.'/local/relationTable.conf'] as $file) {
			if (file_exists($file) && is_array($list = Configuration::load($file)->getList('item_type_hidden_by_default'))) { $hidden = $list; }
		}
		return $hidden;
	}
	# -------------------------------------------------------
	/** @param array $posted [table => 1] for the tables ticked; returns the number of tables changed */
	public static function saveTypes(array $tables, array $posted) : int {
		$o_vars = new ApplicationVars();
		$chosen = $o_vars->getVar(self::TYPE_SHOWN_VAR); if (!is_array($chosen)) { $chosen = []; }
		$changed = 0;
		foreach(self::describeTypes($tables) as $table => $info) {
			$shown = !empty($posted[$table]);
			if ($shown === $info['shown']) { continue; }
			$chosen[$table] = $shown ? 1 : 0;
			$changed++;
		}
		if ($changed) { $o_vars->setVar(self::TYPE_SHOWN_VAR, $chosen); $o_vars->save(); }
		return $changed;
	}
	# -------------------------------------------------------
}
