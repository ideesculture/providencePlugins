<?php
/**
 * Fields offered by the visual editor for a kind of record: what the left column lists. Everything
 * is read from the data model of the installation.
 */
class DocumentTemplatesFields {
	# -------------------------------------------------------
	/** Kinds of records a document can list in a repeated part */
	const RELATED = ['ca_objects', 'ca_entities', 'ca_occurrences', 'ca_loans', 'ca_movements', 'ca_object_lots', 'ca_collections', 'ca_places', 'ca_storage_locations'];
	# -------------------------------------------------------
	private static function plural(string $table) : string {
		$t_instance = Datamodel::getInstance($table, true);
		if (!$t_instance) { return $table; }
		// the name CollectiveAccess shows in its menus, when the model holds an untranslated one
		$name = (string)$t_instance->getProperty('NAME_PLURAL');
		$translated = _t(ucfirst($name));
		return ($translated !== ucfirst($name)) ? mb_strtolower($translated) : $name;
	}
	# -------------------------------------------------------
	/** Metadata elements of a table as fields; the sub-fields of a container follow it */
	private static function elements(string $table, array $type_codes=[]) : array {
		$fields = [];
		// limited to the record types of the template when it names some
		$elements = [];
		foreach((sizeof($type_codes) ? $type_codes : [null]) as $type) { $elements += (ca_metadata_elements::getElementsAsList(true, $table, $type, true, false, true) ?: []); }
		foreach($elements as $code => $element) {
			$label = (string)($element['display_label'] ?: $code);
			if ((int)$element['datatype'] !== 0) { $fields[] = ['tag' => "$table.$code", 'label' => $label]; continue; }
			foreach((ca_metadata_elements::getElementsForSet((int)$element['element_id']) ?: []) as $child) {
				if (((int)$child['element_id'] === (int)$element['element_id']) || ((int)$child['datatype'] === 0)) { continue; }
				$fields[] = ['tag' => "$table.$code.".$child['element_code'], 'label' => $label.' › '.(string)($child['display_label'] ?: $child['element_code'])];
			}
		}
		return $fields;
	}
	# -------------------------------------------------------
	/**
	 * Fields of a table, in groups: [['label' => ..., 'fields' => [['tag' => ..., 'label' => ...]]]].
	 * $main_table is given for a repeated part: the fields of the relationship with it are added.
	 * $type_codes limits the fields to those of some record types.
	 */
	public static function catalogue(string $table, ?string $main_table=null, array $type_codes=[]) : array {
		$t_instance = Datamodel::getInstance($table, true);
		if (!$t_instance) { return ['groups' => [], 'repeatable' => []]; }
		$groups = [];
		$own = [];
		if (method_exists($t_instance, 'getLabelTableName') && $t_instance->getLabelTableName()) { $own[] = ['tag' => "$table.preferred_labels", 'label' => IdC::_t('Name or title')]; }
		if ($t_instance->hasField('idno')) { $own[] = ['tag' => "$table.idno", 'label' => IdC::_t('Identifier')]; }
		if ($t_instance->hasField('type_id')) { $own[] = ['tag' => "$table.type_id", 'label' => IdC::_t('Type')]; }
		$groups[] = ['label' => self::plural($table), 'fields' => array_merge($own, self::elements($table, $type_codes))];

		if ($main_table && ($t_main = Datamodel::getInstance($main_table, true)) && ($relation = (string)$t_main->getRelationshipTableName($table)) && ($relation !== $table)) {
			$fields = self::elements($relation);
			$fields[] = ['tag' => 'position', 'label' => IdC::_t('Rank in the list')];
			$groups[] = ['label' => IdC::_t('The relationship'), 'fields' => $fields];
		} elseif ($main_table) {
			$groups[] = ['label' => IdC::_t('The relationship'), 'fields' => [['tag' => 'position', 'label' => IdC::_t('Rank in the list')]]];
		}

		$related = []; $repeatable = [];
		foreach(self::RELATED as $other) {
			if (!Datamodel::tableExists($other) || !$t_instance->getRelationshipTableName($other)) { continue; }
			$o_config = Configuration::load();
			if ($o_config->get($other.'_disable')) { continue; }
			$related[] = ['tag' => "$other.preferred_labels", 'label' => IdC::_t('%1: names', self::plural($other))];
			$related[] = ['tag' => "$other.idno", 'label' => IdC::_t('%1: identifiers', self::plural($other))];
			// what a repeated part can be narrowed to: relationship types with the main record, record types
			$relations = []; $types = [];
			if (($relation_table = (string)$t_instance->getRelationshipTableName($other)) && ($t_relation = Datamodel::getInstance($relation_table, true))) {
				$qr = (new Db())->query("SELECT t.type_code, (SELECT l.typename FROM ca_relationship_type_labels l WHERE l.type_id = t.type_id ORDER BY (l.locale_id = ?) DESC LIMIT 1) AS label
					FROM ca_relationship_types t WHERE t.table_num = ? AND t.parent_id IS NOT NULL ORDER BY t.`rank`, t.type_id", [(int)($GLOBALS['g_ui_locale_id'] ?? 0), (int)$t_relation->tableNum()]);
				while($qr->nextRow()) { $relations[] = ['code' => (string)$qr->get('type_code'), 'label' => (string)($qr->get('label') ?: $qr->get('type_code'))]; }
			}
			$t_other = Datamodel::getInstance($other, true);
			foreach((method_exists($t_other, 'getTypeList') ? ($t_other->getTypeList() ?: []) : []) as $type) {
				if (strlen((string)($type['idno'] ?? ''))) { $types[] = ['code' => (string)$type['idno'], 'label' => (string)($type['name_singular'] ?? $type['idno'])]; }
			}
			$repeatable[] = ['table' => $other, 'label' => self::plural($other), 'relations' => $relations, 'types' => $types];
		}
		if (sizeof($related)) { $groups[] = ['label' => IdC::_t('Related records'), 'fields' => $related]; }

		$misc = [];
		if (method_exists($t_instance, 'getPrimaryRepresentation')) { $misc[] = ['tag' => 'image medium width=4cm', 'label' => IdC::_t('Main picture')]; }
		if (!$main_table) {
			$misc[] = ['tag' => 'today', 'label' => IdC::_t('Date of the day')];
			$misc[] = ['tag' => 'user', 'label' => IdC::_t('Who produces the document')];
		}
		if (sizeof($misc)) { $groups[] = ['label' => IdC::_t('Other'), 'fields' => $misc]; }
		return ['table' => $table, 'groups' => $groups, 'repeatable' => $main_table ? [] : $repeatable, 'hierarchical' => $t_instance->hasField('parent_id')];
	}
	# -------------------------------------------------------
}
