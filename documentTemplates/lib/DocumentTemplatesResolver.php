<?php
/**
 * Gives the values of a template from a record of CollectiveAccess.
 *
 * A field tag is a bundle (ca_loans.idno) or a display template of CollectiveAccess
 * (^ca_loans.idno, <unit relativeTo="ca_entities">^ca_entities.preferred_labels</unit>): nothing new
 * to learn for who already writes display templates.
 *
 * Inside a repeated part, a tag that starts with the related table is read on the related record, one
 * that starts with the relationship table (ca_loans_x_objects.rel_valeur_objet) on the relationship,
 * and any other one on the main record.
 *
 *   {{repeat ca_objects relation=prete type=tableau sort=ca_objects.idno where=field:value children=1}}
 *     children=1: the records under the main one count too; inside the part, a tag naming the main
 *     table is then read on the record the row hangs from (the room of an exhibition)
 *   {{repeat ca_objects descendants=1 type=file,item depth=6}}
 *     descendants=1, on the table of the main record: every record under the main one, in the order of
 *     the tree (a finding aid). {{level}} is the depth of the row (1 = directly under the main record),
 *     {{indent}} a blank that grows with it, {{branch}} an angle (└) from the second level on. type= keeps some levels only, depth= stops the descent.
 *   {{image medium width=5cm}}     primary representation of the record (of the related record in a repeated part)
 *   {{image logo width=4cm}}       logo of the reports of the application (branding > report of app.conf)
 *   {{today}}  {{user}}  {{base}} (name of the system)  {{position}} (rank of the row in a repeated part)
 */
class DocumentTemplatesResolver implements DocxMergerResolver {
	# -------------------------------------------------------
	/** @var BaseModel main record */
	private $record;
	/** @var ca_users|null */
	private $user;
	/** @var string */
	private $date_format;
	/** @var DocumentTemplatesAccess what the user may read */
	private $access;
	# -------------------------------------------------------
	public function __construct(BaseModel $t_record, $t_user=null, string $date_format='d/m/Y', array $follows=[]) {
		$this->record = $t_record;
		$this->user = $t_user;
		$this->date_format = $date_format;
		$this->access = new DocumentTemplatesAccess($t_user, $follows);
	}
	# -------------------------------------------------------
	/** Labels of the fields left empty because the user may not read them */
	public function withheld() : array {
		return $this->access->withheld();
	}
	# -------------------------------------------------------
	/** Display template of a field tag */
	public static function template(string $spec) : string {
		return ((strpos($spec, '^') !== false) || (strpos($spec, '<') !== false)) ? $spec : '^'.$spec;
	}
	# -------------------------------------------------------
	/** First table a tag names, '' when it names none */
	public static function tableOf(string $spec) : string {
		return preg_match('/(?:^|[\^\s"\'=>])(ca_[a-z_]+)\./', ' '.$spec, $m) ? $m[1] : '';
	}
	# -------------------------------------------------------
	private function text(string $html) : string {
		$text = preg_replace('!<br\s*/?>|</p>|</div>|</li>!i', "\n", $html);
		return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}
	# -------------------------------------------------------
	/** Table and record a tag is read from: [table, id] */
	private function target(string $spec, ?array $context) : array {
		$table = $this->record->tableName(); $id = (int)$this->record->getPrimaryKey();
		if ($context) {
			$named = self::tableOf($spec);
			if (($named === $context['relation_table']) && $context['relation_id']) { $table = $context['relation_table']; $id = (int)$context['relation_id']; }
			elseif (($named === $context['table']) || ($named === '') || ($named !== $table)) { $table = $context['table']; $id = (int)$context['id']; }
			elseif (!empty($context['holder'])) { $id = (int)$context['holder']; }	// the record the row hangs from: the main one, or one of its children
		}
		return [$table, $id];
	}
	# -------------------------------------------------------
	/** May the user read what a tag names? The merger asks, to leave out a table column nothing may fill. */
	public function readable(string $spec, ?array $context) : bool {
		if (in_array(mb_strtolower($spec), ['today', 'aujourdhui', "aujourd'hui", 'user', 'utilisateur', 'base', 'system', 'systeme', 'système', 'position', 'level', 'niveau', 'indent', 'retrait', 'branch', 'branche'], true)) { return true; }
		[$table, ] = $this->target($spec, $context);
		return $this->access->canReadTemplate(self::template($spec), [$table, $this->record->tableName(), $context['table'] ?? null, $context['relation_table'] ?? null]);
	}
	# -------------------------------------------------------
	public function value(string $spec, ?array $context) : string {
		$word = mb_strtolower($spec);
		if (in_array($word, ['today', 'aujourdhui', "aujourd'hui"], true)) { return date($this->date_format); }
		if (in_array($word, ['user', 'utilisateur'], true)) { return $this->user ? trim($this->user->get('fname').' '.$this->user->get('lname')) : ''; }
		// name of the system, as the application shows it
		if (in_array($word, ['base', 'system', 'systeme', 'système'], true)) { return defined('__CA_APP_DISPLAY_NAME__') ? (string)__CA_APP_DISPLAY_NAME__ : ''; }
		if ($word === 'position') { return (string)($context['position'] ?? ''); }
		if (in_array($word, ['level', 'niveau'], true)) { return (string)($context['level'] ?? ''); }
		// an angle before a record that hangs from another one of the list: nothing at the first level
		if (in_array($word, ['branch', 'branche'], true)) { return ((int)($context['level'] ?? 1) > 1) ? "\u{2514}" : ''; }
		if (in_array($word, ['indent', 'retrait'], true)) { return str_repeat("\u{00A0}\u{00A0}\u{00A0}\u{00A0}", max(0, (int)($context['level'] ?? 1) - 1)); }

		[$table, $id] = $this->target($spec, $context);
		// a field the screens hide from the user stays empty in the document
		if (!$this->readable($spec, $context)) { return ''; }
		$value = caProcessTemplateForIDs(self::template($spec), $table, [$id], ['returnAsArray' => false, 'delimiter' => ', ', 'requireLinkTags' => true]);
		// a date typed as YYYY-MM-DD comes back as typed: one date format in the document
		return (string)preg_replace_callback('/\b\d{4}-\d{2}-\d{2}\b/', fn($m) => (($time = strtotime($m[0])) !== false) ? date($this->date_format, $time) : $m[0], $this->text((string)$value));
	}
	# -------------------------------------------------------
	public function rows(string $spec) : array {
		$parsed = DocxMerger::options($spec);
		$table = (string)($parsed['words'][0] ?? '');
		if (!Datamodel::tableExists($table)) { return []; }
		$o = $parsed['options'];
		$list = fn($key) => strlen($o[$key] ?? '') ? array_values(array_filter(array_map('trim', explode(',', $o[$key])))) : null;
		$main = $this->record->tableName(); $main_pk = $this->record->primaryKey();
		if (!empty($o['descendants']) && ($table === $main) && $this->record->hasField('parent_id')) { return $this->descendants($list('type'), (int)($o['depth'] ?? 0)); }
		$options = ['returnAs' => 'array'];
		if ($types = $list('type')) { $options['restrictToTypes'] = $types; }
		if ($relations = $list('relation')) { $options['restrictToRelationshipTypes'] = $relations; }
		if ($sort = $list('sort')) { $options['sort'] = $sort; $options['sortDirection'] = (strtolower($o['direction'] ?? 'asc') === 'desc') ? 'DESC' : 'ASC'; }
		// children=1: the records under the main one count too (the objects of the rooms of an exhibition);
		// each row remembers the record it hangs from, which the tags naming the main table then read
		$holders = [(int)$this->record->getPrimaryKey()];
		if (!empty($o['children']) && $this->record->hasField('parent_id')) {
			$o_db = new Db(); $level = $holders;
			for($depth = 0; ($depth < 5) && sizeof($level); $depth++) {
				$qr = $o_db->query("SELECT {$main_pk} FROM {$main} WHERE parent_id IN (?)".($this->record->hasField('deleted') ? ' AND deleted = 0' : '')." ORDER BY ".($this->record->hasField('idno_sort') ? 'idno_sort, ' : '').$main_pk, [$level]);
				$level = [];
				while($qr->nextRow()) { $level[] = (int)$qr->get($main_pk); }
				$holders = array_merge($holders, $level);
			}
		}
		$related = [];
		foreach(array_values(array_unique($holders)) as $holder_id) {
			$t_holder = ($holder_id === (int)$this->record->getPrimaryKey()) ? $this->record : Datamodel::getInstance($main, false);
			if (($t_holder !== $this->record) && !$t_holder->load($holder_id)) { continue; }
			$items = $t_holder->getRelatedItems($table, $options);
			foreach(is_array($items) ? $items : [] as $item) { $item['_holder'] = $holder_id; $related[] = $item; }
		}
		$relation_table = (string)$this->record->getRelationshipTableName($table);
		$pk = Datamodel::primaryKey($table);
		$where = null;
		if (strlen($o['where'] ?? '') && (strpos($o['where'], ':') !== false)) { $where = array_map('trim', explode(':', $o['where'], 2)); }
		$rows = [];
		foreach($related as $item) {
			if (!($id = (int)($item[$pk] ?? 0))) { continue; }
			// records of a type the user has no access to stay out of the document, as they stay out of the lists
			if ($this->user && !empty($item['item_type_id']) && method_exists($this->user, 'getTypeAccessLevel')
				&& ((int)$this->user->getTypeAccessLevel($table, (int)$item['item_type_id']) < __CA_BUNDLE_ACCESS_READONLY__)) { continue; }
			if ($where) {
				$t_related = Datamodel::getInstance($table, false);
				if (!$t_related->load($id)) { continue; }
				$values = array_map('trim', explode(';', (string)$t_related->get($table.'.'.$where[0], ['convertCodesToIdno' => true, 'delimiter' => ';'])));
				if (!in_array($where[1], $values, true)) { continue; }
			}
			$rows[] = ['table' => $table, 'id' => $id, 'relation_table' => $relation_table, 'relation_id' => (int)($item['relation_id'] ?? 0), 'holder' => (int)$item['_holder']];
		}
		return $rows;
	}
	# -------------------------------------------------------
	/**
	 * Records under the main one, in the order of the tree: a record, then what hangs from it. Siblings
	 * follow their rank, then their identifier. A record the user may not read is left out with what hangs from it.
	 */
	private function descendants(?array $types, int $max_depth) : array {
		$table = $this->record->tableName(); $pk = $this->record->primaryKey();
		$max_depth = ($max_depth > 0) ? min($max_depth, 20) : 20;
		$type_ids = null;
		if ($types && method_exists($this->record, 'getTypeIDForCode')) { $type_ids = array_values(array_filter(array_map(fn($code) => (int)$this->record->getTypeIDForCode($code), $types))); }
		$o_db = new Db(); $rows = [];
		$order = ($this->record->hasField('rank') ? '`rank`, ' : '').($this->record->hasField('idno_sort') ? 'idno_sort, ' : '').$pk;
		$type_field = method_exists($this->record, 'getTypeFieldName') ? (string)$this->record->getTypeFieldName() : '';
		$walk = function(int $parent_id, int $level) use (&$walk, &$rows, $o_db, $table, $pk, $order, $type_field, $type_ids, $max_depth) {
			if ($level > $max_depth) { return; }
			$qr = $o_db->query("SELECT {$pk}".($type_field ? ", {$type_field}" : '')." FROM {$table} WHERE parent_id = ?".($this->record->hasField('deleted') ? ' AND deleted = 0' : '')." ORDER BY {$order}", [$parent_id]);
			$children = [];
			while($qr->nextRow()) { $children[] = [(int)$qr->get($pk), $type_field ? (int)$qr->get($type_field) : 0]; }
			foreach($children as [$id, $type_id]) {
				if ($this->user && $type_id && method_exists($this->user, 'getTypeAccessLevel') && ((int)$this->user->getTypeAccessLevel($table, $type_id) < __CA_BUNDLE_ACCESS_READONLY__)) { continue; }
				if (!is_array($type_ids) || in_array($type_id, $type_ids, true)) {
					$rows[] = ['table' => $table, 'id' => $id, 'relation_table' => '', 'relation_id' => 0, 'holder' => $parent_id, 'level' => $level];
				}
				$walk($id, $level + 1);
			}
		};
		$walk((int)$this->record->getPrimaryKey(), 1);
		return $rows;
	}
	# -------------------------------------------------------
	public function image(string $spec, ?array $context) : ?array {
		$parsed = DocxMerger::options($spec);
		$version = (string)($parsed['words'][0] ?? 'medium');
		// {{image logo width=4cm}}: the logo of the reports of the application (branding > report of app.conf)
		if (mb_strtolower($version) === 'logo') {
			$path = function_exists('caGetReportLogo') ? (string)caGetReportLogo(['name' => 'report', 'absolute' => true, 'returnAsPath' => true]) : '';
			return (($path !== '') && is_readable($path) && preg_match('!\.(png|jpe?g|gif)$!i', $path)) ? ['path' => $path] : null;
		}
		$t_record = $this->record;
		if ($context) {
			$t_record = Datamodel::getInstance($context['table'], false);
			if (!$t_record || !$t_record->load((int)$context['id'])) { return null; }
		}
		if (!method_exists($t_record, 'getPrimaryRepresentation')) { return null; }
		$representation = $t_record->getPrimaryRepresentation([$version]);
		$path = (string)($representation['paths'][$version] ?? '');
		return is_readable($path) ? ['path' => $path] : null;
	}
	# -------------------------------------------------------
	/**
	 * Checks the tags of a template against the data model, for the "test my template" list.
	 * Returns the tags with a 'problem' key: '' when recognised, a short code otherwise.
	 */
	public static function check(array $tags, string $main_table, array $follows=[]) : array {
		$t_main = Datamodel::getInstance($main_table, true);
		$access = new DocumentTemplatesAccess(null, $follows);
		foreach($tags as $i => $tag) {
			$problem = '';
			if ($tag['kind'] === 'repeat') {
				$table = (string)(DocxMerger::options($tag['spec'])['words'][0] ?? '');
				if (!Datamodel::tableExists($table)) { $problem = 'unknown_table'; }
				elseif (!$t_main->getRelationshipTableName($table) && ($table !== $main_table)) { $problem = 'not_related'; }
				else {
					// relationship types and record types the part is narrowed to must exist
					$options = DocxMerger::options($tag['spec'])['options'];
					$list = fn($key) => strlen($options[$key] ?? '') ? array_values(array_filter(array_map('trim', explode(',', $options[$key])))) : [];
					if (sizeof($relations = $list('relation'))) {
						$known = [];
						if (($relation_table = (string)$t_main->getRelationshipTableName($table)) && ($t_relation = Datamodel::getInstance($relation_table, true))) {
							$qr = (new Db())->query("SELECT type_code FROM ca_relationship_types WHERE table_num = ?", [(int)$t_relation->tableNum()]);
							while($qr->nextRow()) { $known[] = (string)$qr->get('type_code'); }
						}
						if (sizeof(array_diff($relations, $known))) { $problem = 'unknown_relation'; }
					}
					$t_related = Datamodel::getInstance($table, true);
					if (!$problem && sizeof($types = $list('type')) && method_exists($t_related, 'getTypeIDForCode')) {
						foreach($types as $code) { if (!(int)$t_related->getTypeIDForCode($code)) { $problem = 'unknown_type'; break; } }
					}
				}
			} elseif ($tag['kind'] === 'field') {
				if (in_array(mb_strtolower($tag['spec']), ['today', 'aujourdhui', "aujourd'hui", 'user', 'utilisateur', 'base', 'system', 'systeme', 'système'], true)) { $tags[$i]['problem'] = ''; continue; }
				if (in_array(mb_strtolower($tag['spec']), ['position', 'level', 'niveau', 'indent', 'retrait', 'branch', 'branche'], true)) { $tags[$i]['problem'] = $tag['repeat'] ? '' : 'outside_repeat'; continue; }
				preg_match_all('/\^?(ca_[a-z_]+)\.([A-Za-z0-9_]+)/', self::template($tag['spec']), $matches, PREG_SET_ORDER);
				if (!sizeof($matches)) { $problem = 'unknown_field'; }
				foreach($matches as $m) {
					if (!Datamodel::tableExists($m[1])) { $problem = 'unknown_table'; break; }
					$t_instance = Datamodel::getInstance($m[1], true);
					$known = $t_instance->hasField($m[2]) || in_array($m[2], ['preferred_labels', 'nonpreferred_labels', 'parent', 'children', 'hierarchy', 'related', 'created', 'lastModified', 'media', 'siblings'], true)
						|| (method_exists($t_instance, 'hasElement') ? $t_instance->hasElement($m[2], null, true) : (bool)ca_metadata_elements::getElementID($m[2]));
					if (!$known) { $problem = 'unknown_field'; break; }
				}
				// roles the field will stay empty for: not a fault of the template, but worth knowing
				if (!$problem) {
					$without = [];
					foreach($matches as $m) {
						list($table, $field) = $access->followed($m[1], $m[2]);
						$without = array_merge($without, DocumentTemplatesAccess::rolesWithout($table, $field));
					}
					if (sizeof($without = array_values(array_unique($without)))) { $tags[$i]['empty_for'] = $without; }
				}
			} elseif (($tag['kind'] === 'image') && (mb_strtolower((string)(DocxMerger::options($tag['spec'])['words'][0] ?? '')) === 'logo')) {
				$problem = '';	// the logo of the application belongs to no record
			} elseif ($tag['kind'] === 'image') {
				$t_holder = $tag['repeat'] ? Datamodel::getInstance((string)(DocxMerger::options($tag['repeat'])['words'][0] ?? ''), true) : $t_main;
				if (!$t_holder || !method_exists($t_holder, 'getPrimaryRepresentation')) { $problem = 'no_images'; }
			}
			$tags[$i]['problem'] = $problem;
		}
		return $tags;
	}
	# -------------------------------------------------------
}
