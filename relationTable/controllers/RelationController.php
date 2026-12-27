<?php
/**
 * JSON endpoints for the "relationships as a table" display.
 *
 *   Info   (GET)  what the table needs to know about a relationship table: its interstitial columns
 *   Cells  (GET)  form fields of several existing relationships, rendered by the native bundle code
 *   Create (POST) creates one relationship between two saved records
 *   SetType (POST) changes the type of one existing relationship
 *
 * Saving the fields of a relationship is NOT done here: the theme posts them to the native
 * editor/Interstitial/Save action, so access checks, hooks and change log stay those of the core.
 */
class RelationController extends ActionController {
	# -------------------------------------------------------
	// State-changing action: POST with the session security token only (idc_hosting CA-19)
	const POST_ONLY_ACTIONS = ['Create', 'SetType'];
	/** @var Configuration */
	protected $config;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$this->config = relationTablePlugin::loadConfig(__CA_APP_DIR__.'/plugins/relationTable');
		if (!$this->config->get('enabled')) { throw new ApplicationException(_t('relationTable is not enabled'), 404); }
		if (!$this->request->isLoggedIn()) { throw new ApplicationException(_t('Access denied'), 403); }
	}
	# -------------------------------------------------------
	private function _json(array $data) : void {
		$this->response->setContentType('application/json');
		$this->response->addContent(json_encode($data));
	}
	# -------------------------------------------------------
	/** Loaded relationship model for a relationship table name, or null when the name is not one */
	private function _relInstance(?string $table, ?int $relation_id=null) : ?BaseModel {
		if (!$table || !preg_match('/^ca_[a-z_]+$/', $table)) { return null; }
		$t_rel = Datamodel::getInstanceByTableName($table, true);
		if (!$t_rel || !method_exists($t_rel, 'getLeftTableName') || !$t_rel->hasField('type_id')) { return null; }
		if (array_intersect([$t_rel->getLeftTableName(), $t_rel->getRightTableName()], $this->_excludedTables())) { return null; }
		if ($relation_id && !$t_rel->load($relation_id)) { return null; }
		return $t_rel;
	}
	# -------------------------------------------------------
	private function _excludedTables() : array {
		$list = $this->config->getList('excluded_related_tables');
		return is_array($list) ? $list : [];
	}
	# -------------------------------------------------------
	/** Interstitial editor UI and its default screen for a relationship (the only screen the core shows) */
	private function _interstitialScreen(BaseModel $t_rel) : ?array {
		$t_ui = ca_editor_uis::loadDefaultUI($t_rel->tableName(), $this->request, $t_rel->getTypeID(), ['editorPref' => 'interstitial']);
		if (!$t_ui || !$t_ui->getPrimaryKey()) { return null; }
		$options = [];
		if ($type_id = $t_rel->getTypeID()) { $options['restrictToTypes'][$type_id] = $t_rel->getRelationshipTypeCode(); }
		$nav = $t_ui->getScreensAsNavConfigFragment($this->request, $t_rel->getTypeID(), 'editor', 'Interstitial', 'Form', [], [], false, $options);
		if (!is_array($nav) || !($nav['defaultScreen'] ?? null)) { return null; }
		return ['ui' => $t_ui, 'screen' => $nav['defaultScreen']];
	}
	# -------------------------------------------------------
	/** The user must be allowed to read one of the two related records, and to see its relationships with the other table */
	private function _canReadRelationship(BaseModel $t_rel) : bool {
		$sides = [$t_rel->getLeftTableInstance(), $t_rel->getRightTableInstance()];
		foreach($sides as $i => $t_side) {
			if (!$t_side || !$t_side->getPrimaryKey() || (method_exists($t_side, 'isReadable') && !$t_side->isReadable($this->request))) { continue; }
			$t_other = $sides[1 - $i];
			if ($t_other && ($this->request->user->getBundleAccessLevel($t_side->tableName(), $t_other->tableName()) >= __CA_BUNDLE_ACCESS_READONLY__)) { return true; }
		}
		return false;
	}
	# -------------------------------------------------------
	/**
	 * Placements of the interstitial screen shown as columns. The "columns" setting can keep some of them
	 * only, in an order of its own, for the editor screen the table is shown on (the request names it by
	 * the placement of the relationships bundle): a simple screen shows fewer columns than an advanced one.
	 */
	private function _columns(array $screen, BaseModel $t_rel) : array {
		$placements = $screen['ui']->getScreenBundlePlacements($screen['screen']);
		$placements = is_array($placements) ? array_values($placements) : [];
		$placements = $this->_applicableToBundle($placements, $t_rel);
		$wanted = $this->_wantedColumns($t_rel->tableName());
		if (!is_array($wanted)) { return $this->_wideLast($placements, $t_rel); }
		$by_code = [];
		foreach($placements as $placement) { $by_code[preg_replace('/^ca_attribute_/', '', (string)preg_replace('/^ca_[a-z_]+\./', '', (string)$placement['bundle_name']))] = $placement; }
		$kept = [];
		foreach($wanted as $code) { if (isset($by_code[(string)$code])) { $kept[] = $by_code[(string)$code]; } }
		return $this->_wideLast($kept, $t_rel);
	}
	# -------------------------------------------------------
	/**
	 * Fields set to take a line of their own (application variable relationTable_wide_columns:
	 * [relationship table => [field codes]], written by the setup screen of profileSetup) are flagged
	 * and come last, after the fields that share the line.
	 */
	private function _wideLast(array $placements, BaseModel $t_rel) : array {
		static $wide = null;
		if (is_null($wide)) { $wide = (new ApplicationVars())->getVar('relationTable_wide_columns'); if (!is_array($wide)) { $wide = []; } }
		$codes = (array)($wide[$t_rel->tableName()] ?? []);
		if (!sizeof($codes)) { return $placements; }
		$line = $own = [];
		foreach($placements as $placement) {
			$code = preg_replace('/^ca_attribute_/', '', (string)preg_replace('/^ca_[a-z_]+\./', '', (string)$placement['bundle_name']));
			if (in_array($code, $codes, true)) { $placement['idc_wide'] = true; $own[] = $placement; } else { $line[] = $placement; }
		}
		return array_merge($line, $own);
	}
	# -------------------------------------------------------
	/**
	 * A relationships bundle limited to some relationship types only shows the fields that apply to one
	 * of them at least: a field made for the translators of a book says nothing in the "author" block of
	 * a museum object. A bundle open to every type keeps the fields of every type, and those of the types the
	 * record is related through.
	 */
	private function _applicableToBundle(array $placements, BaseModel $t_rel) : array {
		static $cache = [];
		$placement_id = (int)$this->request->getParameter('placement_id', pInteger);
		if (!$placement_id) { return $placements; }
		$key = $placement_id.'/'.$t_rel->tableName().'/'.(int)$this->request->getParameter('primary_id', pInteger);
		if (!array_key_exists($key, $cache)) {
			$cache[$key] = null;
			$qr = (new Db())->query("SELECT settings FROM ca_editor_ui_bundle_placements WHERE placement_id = ?", [$placement_id]);
			$settings = $qr->nextRow() ? caUnserializeForDatabase($qr->get('settings', ['binary' => true])) : null;
			$types = array_values(array_filter(array_map('intval', (array)($settings['restrict_to_relationship_types'] ?? []))));
			// A bundle open to every relationship type: the fields that belong to some types only are kept when
			// the record has a relationship of one of these types (the rank of a responsibility has no place
			// under the creator of an archive fonds), the fields of every type are always kept.
			$primary = preg_replace('/[^a-z_]/', '', (string)$this->request->getParameter('primary', pString));
			$primary_id = (int)$this->request->getParameter('primary_id', pInteger);
			$universal = null;
			if (!sizeof($types) && $primary && $primary_id) {
				$o_db = new Db(); $universal = [];
				$qr = $o_db->query("SELECT e.element_code FROM ca_metadata_type_restrictions r INNER JOIN ca_metadata_elements e ON e.element_id = r.element_id WHERE r.table_num = ? AND r.type_id IS NULL", [(int)$t_rel->tableNum()]);
				while($qr->nextRow()) { $universal[(string)$qr->get('element_code')] = true; }
				$sides = [];
				if ($t_rel->getLeftTableName() === $primary) { $sides[] = $t_rel->getLeftTableFieldName(); }
				if ($t_rel->getRightTableName() === $primary) { $sides[] = $t_rel->getRightTableFieldName(); }
				foreach($sides as $field) {
					$qr = $o_db->query("SELECT DISTINCT type_id FROM ".$t_rel->tableName()." WHERE {$field} = ?", [$primary_id]);
					while($qr->nextRow()) { $types[] = (int)$qr->get('type_id'); }
				}
			}
			if (sizeof($types) || is_array($universal)) {
				$codes = is_array($universal) ? $universal : [];
				foreach(array_unique($types) as $type_id) { foreach((array)$t_rel->getApplicableElementCodes($type_id, false, false) as $code) { $codes[$code] = true; } }
				$cache[$key] = $codes;
			}
		}
		if (!is_array($cache[$key])) { return $placements; }
		return array_values(array_filter($placements, function($placement) use ($cache, $key, $t_rel) {
			$code = preg_replace('/^ca_attribute_/', '', (string)preg_replace('/^ca_[a-z_]+\./', '', (string)$placement['bundle_name']));
			return isset($cache[$key][$code]) || $t_rel->hasField($code);
		}));
	}
	# -------------------------------------------------------
	/** Columns the settings ask for on the screen of the request, null when they say nothing */
	private function _wantedColumns(string $rel_table) : ?array {
		static $cache = [];
		$placement_id = (int)$this->request->getParameter('placement_id', pInteger);
		$key = $placement_id.'/'.$rel_table;
		if (array_key_exists($key, $cache)) { return $cache[$key]; }
		$columns = $this->config->getAssoc('columns');
		if (!$placement_id || !is_array($columns) || !sizeof($columns)) { return $cache[$key] = null; }
		$qr = (new Db())->query("SELECT s.idno FROM ca_editor_ui_bundle_placements p INNER JOIN ca_editor_ui_screens s ON s.screen_id = p.screen_id WHERE p.placement_id = ?", [$placement_id]);
		$idno = $qr->nextRow() ? (string)$qr->get('idno') : '';
		$wanted = $columns[$idno][$rel_table] ?? null;
		return $cache[$key] = (is_array($wanted) ? array_values(array_filter($wanted, 'strlen')) : null);
	}
	# -------------------------------------------------------
	/** The user must be allowed to save one of the two related records, and to edit its relationships with the other table */
	private function _canSaveRelationship(BaseModel $t_rel) : bool {
		$sides = [$t_rel->getLeftTableInstance(), $t_rel->getRightTableInstance()];
		foreach($sides as $i => $t_side) {
			if (!$t_side || !$t_side->getPrimaryKey() || (method_exists($t_side, 'isSaveable') && !$t_side->isSaveable($this->request))) { continue; }
			// and, as for a creation, the relationships bundle of that record must be open to the user for editing
			$t_other = $sides[1 - $i];
			if ($t_other && ($this->request->user->getBundleAccessLevel($t_side->tableName(), $t_other->tableName()) == __CA_BUNDLE_ACCESS_EDIT__)) { return true; }
		}
		return false;
	}
	# -------------------------------------------------------
	/**
	 * Columns carried by a relationship table.
	 * Parameters: t = relationship table name
	 * Returns: { ok, table, columns: [{ bundle, label }] } ; no columns means no interstitial fields are configured.
	 */
	/**
	 * A writing action runs on POST, with the security token of the session. The dispatcher of the
	 * IdéesCulture fork already refuses anything else (POST_ONLY_ACTIONS); checked here too, so that the
	 * plugin does not depend on it.
	 */
	private function requirePost() : void {
		if ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !caValidateCSRFToken($this->request)) {
			throw new ApplicationException(_t('Access denied'), 403);
		}
	}
	# -------------------------------------------------------
	public function Info() {
		if (!($t_rel = $this->_relInstance($this->request->getParameter('t', pString)))) { return $this->_json(['ok' => false, 'columns' => []]); }
		$columns = [];
		if ($screen = $this->_interstitialScreen($t_rel)) {
			foreach($this->_columns($screen, $t_rel) as $placement) {
				$bundle = $placement['bundle_name'];
				// type and effective dates are relationship intrinsics; everything else is a field of the relationship
				$label = $t_rel->getDisplayLabel($t_rel->tableName().'.'.preg_replace('/^ca_attribute_/', '', $bundle));
				$columns[] = ['bundle' => $bundle, 'label' => $label ?: $bundle, 'wide' => !empty($placement['idc_wide'])];
			}
		}
		// Names of the record types of both sides, so that a line can say what kind of record it links
		// (an exhibition, a booking...) whatever its title. A table with a single type has nothing to tell.
		// Shown or not table by table: what the establishment chose on the setup screen of profileSetup
		// (application variable relationTable_item_type_shown), else the default of the configuration.
		$item_types = [];
		$chosen = (new ApplicationVars())->getVar('relationTable_item_type_shown'); if (!is_array($chosen)) { $chosen = []; }
		$hidden = $this->config->getList('item_type_hidden_by_default'); if (!is_array($hidden)) { $hidden = []; }
		$off = array_filter(array_unique(array_merge($hidden, array_keys($chosen))), fn($table) => isset($chosen[$table]) ? !$chosen[$table] : true);
		foreach([$t_rel->getLeftTableInstance(), $t_rel->getRightTableInstance()] as $t_side) {
			if (!$t_side || !method_exists($t_side, 'getTypeList') || in_array($t_side->tableName(), $off, true)) { continue; }
			$types = (array)$t_side->getTypeList();
			if (sizeof($types) < 2) { continue; }
			foreach($types as $item_id => $type) { $item_types[(int)$item_id] = (string)($type['name_singular'] ?? ''); }
		}
		$this->_json(['ok' => true, 'table' => $t_rel->tableName(), 'columns' => $columns, 'itemTypes' => $item_types]);
	}
	# -------------------------------------------------------
	/**
	 * Form fields of existing relationships, one HTML fragment per bundle.
	 * Parameters: t = relationship table name ; ids = relation_ids separated by commas ;
	 *             placement_id, primary, primary_id = as passed to the native interstitial form
	 * Returns: { ok, rows: { relation_id: { formName, cells: [{ bundle, html }], hidden: { name: value } } } }
	 */
	public function Cells() {
		$table = $this->request->getParameter('t', pString);
		$ids = array_slice(array_filter(array_map('intval', explode(',', (string)$this->request->getParameter('ids', pString)))), 0, max(1, (int)$this->config->get('max_rows_per_request')));
		$rows = [];
		foreach($ids as $relation_id) {
			if (!($t_rel = $this->_relInstance($table, $relation_id))) { continue; }
			if (!($screen = $this->_interstitialScreen($t_rel))) { continue; }
			if ($this->request->getParameter('readonly', pInteger) || !$this->_canSaveRelationship($t_rel)) {
				// a reader, or a screen opened read-only, sees the values of the relationship as text, and nothing to type in
				if (!$this->_canReadRelationship($t_rel)) { continue; }
				$cells = [];
				foreach($this->_columns($screen, $t_rel) as $placement) {
					$code = preg_replace('/^ca_attribute_/', '', (string)preg_replace('/^ca_[a-z_]+\./', '', (string)$placement['bundle_name']));
					$applies = in_array($code, (array)$t_rel->getApplicableElementCodes($t_rel->get('type_id'), false, false), true) || $t_rel->hasField($code);
					$cells[] = ['bundle' => $placement['bundle_name'], 'text' => $applies ? trim(strip_tags((string)$t_rel->get($t_rel->tableName().'.'.$code, ['convertCodesToDisplayText' => true, 'delimiter' => ' ; ']))) : null];
				}
				$rows[$relation_id] = ['readonly' => true, 'cells' => $cells];
				continue;
			}
			$form_name = 'idcRelationTable'.$t_rel->tableNum().'_'.$relation_id;
			$elements = $t_rel->getBundleFormHTMLForScreen($screen['screen'], [
				'request' => $this->request,
				'formName' => $form_name,
				'restrictToTypes' => [$t_rel->get('type_id')],
				'dontAllowBundleShowHide' => true
			]);
			if (!is_array($elements)) { continue; }
			$cells = [];
			// One cell per column announced by Info, in the same order: a field that does not apply to the type
			// of this relationship comes back empty instead of shifting the fields that follow it
			foreach($this->_columns($screen, $t_rel) as $placement) {
				$cells[] = ['bundle' => $placement['bundle_name'], 'html' => (string)($elements[$placement['placement_code']] ?? '')];
			}
			$rows[$relation_id] = [
				'formName' => $form_name,
				'cells' => $cells,
				// fields the native Interstitial/Save action expects alongside the bundles
				'hidden' => [
					'_formName' => $form_name,
					'screen' => $screen['screen'],
					't' => $t_rel->tableName(),
					'relation_id' => $relation_id,
					'primary' => preg_replace('/[^a-z_]/', '', (string)$this->request->getParameter('primary', pString)),
					'primary_id' => (int)$this->request->getParameter('primary_id', pInteger),
					'type_id' => (int)$t_rel->get('type_id'),
					'placement_id' => (int)$this->request->getParameter('placement_id', pInteger),
					'n' => $relation_id
				]
			];
		}
		$this->_json(['ok' => true, 'rows' => $rows]);
	}
	# -------------------------------------------------------
	/**
	 * Creates one relationship.
	 * Parameters: subject = table of the record being edited ; subject_id ; related = table of the linked record ;
	 *             related_id ; type_id = relationship type, optionally prefixed with a direction ("ltor_12") for self-relationships
	 * Returns: { ok, relation_id } or { ok: false, errors: [...] }
	 */
	public function Create() {
		$this->requirePost();
		$subject = $this->request->getParameter('subject', pString);
		$related = $this->request->getParameter('related', pString);
		$subject_id = (int)$this->request->getParameter('subject_id', pInteger);
		$related_id = (int)$this->request->getParameter('related_id', pInteger);
		$type = (string)$this->request->getParameter('type_id', pString);

		$direction = null;
		if (preg_match('/^(ltor|rtol)_(\d+)$/', $type, $m)) { $direction = $m[1]; $type = $m[2]; }
		$type_id = (int)$type;

		foreach([$subject, $related] as $table) {
			if (!$table || !preg_match('/^ca_[a-z_]+$/', $table) || in_array($table, $this->_excludedTables(), true)) {
				return $this->_json(['ok' => false, 'errors' => [_t('Invalid table %1', $table)]]);
			}
		}
		// two separate instances: with the shared one, a relationship between two records of the same table
		// loaded the related record over the subject and linked the record to itself
		$t_subject = Datamodel::getInstanceByTableName($subject, false);
		$t_related = Datamodel::getInstanceByTableName($related, false);
		if (!$t_subject || !$t_related || !$subject_id || !$related_id || !$type_id || !$t_subject->load($subject_id) || !$t_related->load($related_id)) {
			return $this->_json(['ok' => false, 'errors' => [_t('Invalid parameters')]]);
		}
		// Same gates as the editor that would otherwise create the relationship on save
		if ((method_exists($t_subject, 'isSaveable') && !$t_subject->isSaveable($this->request))
			|| ($this->request->user->getBundleAccessLevel($subject, $related) != __CA_BUNDLE_ACCESS_EDIT__)
			|| (method_exists($t_related, 'isReadable') && !$t_related->isReadable($this->request))) {
			throw new ApplicationException(_t('Access denied'), 403);
		}
		if ($t_subject->relationshipExists($related, $related_id, $type_id, null, $direction)) {
			return $this->_json(['ok' => false, 'errors' => [_t('This relationship already exists')]]);
		}
		$t_rel = $t_subject->addRelationship($related, $related_id, $type_id, null, null, $direction);
		if (!$t_rel || $t_subject->numErrors()) {
			return $this->_json(['ok' => false, 'errors' => $t_subject->getErrors() ?: [_t('Could not create relationship')]]);
		}
		$this->_json(['ok' => true, 'relation_id' => (int)$t_rel->getPrimaryKey(), 'table' => $t_rel->tableName()]);
	}
	# -------------------------------------------------------
	/**
	 * Changes the type of an existing relationship.
	 * Parameters: t = relationship table name ; relation_id ; type_id = new type, optionally prefixed with a direction
	 *             ("ltor_12") for self-relationships ; primary_id = id of the record being edited (self-relationships only)
	 * Returns: { ok } or { ok: false, errors: [...] }
	 */
	public function SetType() {
		$this->requirePost();
		$type = (string)$this->request->getParameter('type_id', pString);
		$direction = null;
		if (preg_match('/^(ltor|rtol)_(\d+)$/', $type, $m)) { $direction = $m[1]; $type = $m[2]; }
		$type_id = (int)$type;
		$t_rel = $this->_relInstance($this->request->getParameter('t', pString), (int)$this->request->getParameter('relation_id', pInteger));
		if (!$t_rel || !$type_id) { return $this->_json(['ok' => false, 'errors' => [_t('Invalid parameters')]]); }
		if (!$this->_canSaveRelationship($t_rel)) { throw new ApplicationException(_t('Access denied'), 403); }

		// The type must belong to this relationship table
		$t_type = new ca_relationship_types($type_id);
		if (!$t_type->getPrimaryKey() || ((int)$t_type->get('table_num') !== (int)$t_rel->tableNum())) {
			return $this->_json(['ok' => false, 'errors' => [_t('Invalid relationship type')]]);
		}
		$t_rel->set('type_id', $type_id);
		// Self-relationship read the other way round: the two ends swap
		if ($direction && method_exists($t_rel, 'isSelfRelationship') && $t_rel->isSelfRelationship()) {
			$left = $t_rel->getLeftTableFieldName(); $right = $t_rel->getRightTableFieldName();
			$primary_id = (int)$this->request->getParameter('primary_id', pInteger);
			$current = ((int)$t_rel->get($left) === $primary_id) ? 'ltor' : 'rtol';
			if ($primary_id && ($current !== $direction)) {
				$left_id = $t_rel->get($left); $t_rel->set($left, $t_rel->get($right)); $t_rel->set($right, $left_id);
			}
		}
		$t_rel->update();
		if ($t_rel->numErrors()) { return $this->_json(['ok' => false, 'errors' => $t_rel->getErrors()]); }
		$this->_json(['ok' => true, 'relation_id' => (int)$t_rel->getPrimaryKey(), 'type_id' => $type_id]);
	}
	# -------------------------------------------------------
}
