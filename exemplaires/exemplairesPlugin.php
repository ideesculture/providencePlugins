<?php
/**
 * exemplaires: copies of library records, holdings of journals, issues and articles.
 * Buttons of the left column create the child record of the right type; a summary shows the copies
 * and how many are available; a set of records can be turned into the set of their copies, and back.
 */
class exemplairesPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $ops_plugin_path;
	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Library copies, holdings, issues and articles');
		parent::__construct();
		self::loadTranslations($ps_plugin_path);
	}
	# -------------------------------------------------------
	/** Address of the stylesheet, with its date: a browser never keeps showing a page with the rules of an older version */
	public static function cssUrl() : string {
		return __CA_URL_ROOT__.'/app/plugins/exemplaires/assets/css/exemplaires.css?v='.(int)@filemtime(__DIR__.'/assets/css/exemplaires.css');
	}
	# -------------------------------------------------------
	public static function loadTranslations(string $plugin_path) : void {
		if (!class_exists('IdC', false)) { require_once($plugin_path.'/lib/IdC.php'); }
		if (!IdC::registered('exemplaires')) { IdC::registerFile('exemplaires', $plugin_path.'/conf/exemplaires_translations.conf'); }
	}
	# -------------------------------------------------------
	/** Settings: conf/local/exemplaires.conf overrides conf/exemplaires.conf key by key, lists and tables as a whole */
	public static function settings(?string $plugin_path=null) : array {
		static $settings = [];
		$path = rtrim($plugin_path ?: __DIR__, '/');
		if (isset($settings[$path])) { return $settings[$path]; }
		$base = Configuration::load($path.'/conf/exemplaires.conf');
		$local = file_exists($path.'/conf/local/exemplaires.conf') ? Configuration::load($path.'/conf/local/exemplaires.conf') : null;
		$scalar = fn($key) => trim((string)(($local && in_array($key, $local->getScalarKeys() ?: [], true)) ? $local->get($key) : $base->get($key)));
		// a list is written [a, b]; the first version of the plugin wrote {a, b}, still read from a local file
		$read = function($conf, $key) {
			if (is_array($v = $conf->getList($key)) && sizeof($v)) { return array_values(array_map('strval', $v)); }
			if (is_array($v = $conf->getAssoc($key)) && sizeof($v)) { return array_values(array_map('strval', array_keys($v) === range(0, sizeof($v) - 1) ? $v : array_keys($v))); }
			return [];
		};
		$list = function($key, $legacy=null) use ($local, $base, $read) {
			foreach(array_filter([$key, $legacy]) as $k) { if ($local && sizeof($v = $read($local, $k))) { return $v; } }
			return $read($base, $key);
		};
		$assoc = fn($key) => ($local && is_array($v = $local->getAssoc($key)) && sizeof($v)) ? $v : ($base->getAssoc($key) ?: []);
		$mode = $scalar('mode');
		return $settings[$path] = [
			'enabled' => (bool)$scalar('enabled'),
			'mode' => in_array($mode, ['exemplaire', 'unique'], true) ? $mode : 'exemplaire',
			'copy_type' => $scalar('copy_type'), 'holdings_type' => $scalar('holdings_type'), 'issue_type' => $scalar('issue_type'), 'article_type' => $scalar('article_type'),
			// the two keys of the first version of the plugin are still read from a local file
			'types_with_copies' => $list('types_with_copies', 'TypesNoticesAvecExemplaires'),
			'types_with_holdings' => $list('types_with_holdings', 'TypesNoticesAvecEtatDesCollections'),
			'types_with_issues' => $list('types_with_issues'), 'types_with_articles' => $list('types_with_articles'),
			'availability_element' => $scalar('availability_element'), 'availability_available' => $scalar('availability_available'),
			'reader_categories' => array_filter($assoc('reader_categories'), 'is_array'), 'reader_card_prefix' => $scalar('reader_card_prefix'), 'reader_card_digits' => (int)$scalar('reader_card_digits'),
			'reader_warn_at_checkout' => (bool)$scalar('reader_warn_at_checkout'),
			'isbn_element' => $scalar('isbn_element'), 'isbn_compact_element' => $scalar('isbn_compact_element'),
			'call_number_element' => $scalar('call_number_element'), 'condition_element' => $scalar('condition_element'), 'location_relationship_type' => $scalar('location_relationship_type'),
			'rich_text_elements' => array_map('strval', array_filter($assoc('rich_text_elements'), 'is_scalar')),
			'control_limit' => max(1, (int)$scalar('control_limit') ?: 500),
			'anonymise_loans_after_days' => max(0, (int)$scalar('anonymise_loans_after_days')), 'anonymous_user_name' => $scalar('anonymous_user_name')
		];
	}
	# -------------------------------------------------------
	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => self::settings($this->ops_plugin_path)['enabled']];
	}
	# -------------------------------------------------------
	/** item_id of an object type code, null when the instance has no such type */
	public static function typeID(string $code) : ?int {
		if ($code === '') { return null; }
		$t_list = new ca_lists();
		return ($id = (int)$t_list->getItemIDFromList('object_types', $code)) ? $id : null;
	}
	# -------------------------------------------------------
	/** Ids of the copies of the records given, by record */
	public static function copiesOf(array $record_ids, array $settings) : array {
		$record_ids = array_values(array_filter(array_map('intval', $record_ids)));
		if (!sizeof($record_ids) || !($type_id = self::typeID($settings['copy_type']))) { return []; }
		$o_db = new Db(); $out = [];
		$qr = $o_db->query("SELECT object_id, parent_id FROM ca_objects WHERE parent_id IN (?) AND type_id = ? AND deleted = 0 ORDER BY idno_sort, object_id", [$record_ids, $type_id]);
		while($qr->nextRow()) { $out[(int)$qr->get('parent_id')][] = (int)$qr->get('object_id'); }
		return $out;
	}
	# -------------------------------------------------------
	/** Left column of a library record: buttons that create the child records, summary of the copies, rich text panel. Added to what other plugins put there. */
	public function hookAppendToEditorInspector(array $pa_params = []) {
		$t_item = $pa_params['t_item'] ?? null;
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || !($t_item instanceof BaseModel) || !($id = (int)$t_item->getPrimaryKey())) { return $pa_params; }
		if (!($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_params; }
		try {
			$buf = '';
			if ($t_item->tableName() === 'ca_objects') { $buf = $this->_objectInspector($o_request, $t_item, $id, $settings); }
			elseif (($t_item->tableName() === 'ca_sets') && ((int)$t_item->get('table_num') === (int)Datamodel::getTableNum('ca_objects')) && $o_request->user->canDoAction('can_use_exemplaires_tools')) {
				foreach(['ToCopies' => 'Set of the copies of these records', 'ToRecords' => 'Set of the records of these copies', 'Batch' => 'Edit the copies of this set'] as $action => $text) {
					$buf .= "<div class='exButton'><a href='".htmlspecialchars(caNavUrl($o_request, 'exemplaires', 'Listes', $action, ['id' => $id]), ENT_QUOTES)."'>".htmlspecialchars(IdC::_t($text))."</a></div>";
				}
			}
			if ($buf !== '') {
				MetaTagManager::addLink('stylesheet', exemplairesPlugin::cssUrl(), 'text/css');
				$pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '').$buf;
			}
		} catch (Throwable $e) {
			caLogEvent('ERR', 'exemplaires: '.$e->getMessage(), 'exemplairesPlugin::hookAppendToEditorInspector');
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	private function _objectInspector($o_request, $t_item, int $id, array $settings) : string {
		$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
		$code = (string)$t_item->getTypeCode(); $buf = '';
		$with_copies = ($settings['mode'] === 'exemplaire') && in_array($code, $settings['types_with_copies'], true);
		// One line per kind of record filed under this one, as the other tools of the left column: its name and a
		// short count on the left, a small "Add" button on the right
		$row = function(string $label, string $detail, ?string $type_code, string $title, string $class) use ($e, $o_request, $t_item, $id) {
			$button = '';
			if ($type_code && $t_item->isSaveable($o_request) && ($type_id = self::typeID($type_code))) {
				$button = "<a class='exAdd {$class}' href='".$e(caNavUrl($o_request, 'editor/objects', 'ObjectEditor', 'Edit', ['type_id' => $type_id, 'parent_id' => $id]))."' title='".$e(IdC::_t($title))."'>".$e(IdC::_t('Add'))."</a>";
			}
			// the count goes under the line, on the whole width of the column: beside the button it would wrap
			return "<div class='exRow'><span>".$e(IdC::_t($label))."</span>".$button."</div>".(($detail !== '') ? "<div class='exDetail'>".$e($detail)."</div>" : '');
		};
		if ($with_copies) {
			$copies = self::copiesOf([$id], $settings)[$id] ?? [];
			$detail = ''; $lines = '';
			if (sizeof($copies)) {
				$available = 0;
				$t_checkout = Configuration::load()->get('enable_object_checkout') ? new ca_object_checkouts() : null;
				$qr = caMakeSearchResult('ca_objects', $copies);
				while($qr && $qr->nextHit()) {
					$state_code = $settings['availability_element'] ? (string)$qr->get('ca_objects.'.$settings['availability_element'], ['convertCodesToIdno' => true]) : '';
					$state = $settings['availability_element'] ? (string)$qr->get('ca_objects.'.$settings['availability_element'], ['convertCodesToDisplayText' => true]) : '';
					// a copy out on loan is not available, whatever its availability says
					$out = $t_checkout ? $t_checkout->objectIsOut((int)$qr->get('ca_objects.object_id')) : null;
					if (is_array($out)) { $state = IdC::_t('On loan until %1', caGetLocalizedDate($out['due_date'], ['dateFormat' => 'delimited', 'timeOmit' => true])); }
					elseif ($state_code === $settings['availability_available']) { $available++; }
					// an empty availability is not shown
					$lines .= "<div><a href='".$e(caEditorUrl($o_request, 'ca_objects', (int)$qr->get('ca_objects.object_id')))."'>".$e($qr->get('ca_objects.idno') ?: '#'.$qr->get('ca_objects.object_id'))."</a>".(($state !== '') ? ' · '.$e($state) : '')."</div>";
				}
				$detail = IdC::_t((sizeof($copies) === 1) ? '%1 copy' : '%1 copies', sizeof($copies)).' ('.IdC::_t(($available === 1) ? '%1 available (one)' : '%1 available (several)', $available).')';
			} else {
				$detail = IdC::_t('none');
			}
			// the count opens the list of the copies, each a link to its record: closed, it takes one line
			$buf .= "<div class='exSummary'>".$row('Copies', ($lines !== '') ? '' : $detail, $settings['copy_type'], 'Add a copy', 'exAddCopy')
				.(($lines !== '') ? "<details class='exCopies'><summary>".$e($detail)."</summary>".$lines."</details>" : '')."</div>";
		}
		if (in_array($code, $settings['types_with_holdings'], true)) { $buf .= $row('Holdings', '', $settings['holdings_type'], 'Add holdings', 'exAddHoldings'); }
		if (in_array($code, $settings['types_with_issues'], true)) { $buf .= $row('Issues', '', $settings['issue_type'], 'Add an issue', 'exAddIssue'); }
		if (in_array($code, $settings['types_with_articles'], true)) { $buf .= $row('Articles', '', $settings['article_type'], 'Add an article', 'exAddArticle'); }
		if ($t_item->isSaveable($o_request)) {
			// the panel needs CKEditor 4 (Providence up to 2.0.9); later versions edit rich text in the field itself
			if (isset($settings['rich_text_elements'][$code]) && file_exists(__CA_BASE_DIR__.'/assets/ck/ckeditor.js')) {
				$url = caNavUrl($o_request, 'exemplaires', 'EtatDesCollections', 'Index', ['id' => $id]);
				$buf .= "<div class='exButton'><a href='#' onclick='caMediaPanel.showPanel(".$e(json_encode($url))."); return false;'>".$e(IdC::_t('Edit the rich text'))."</a></div>";
			}
		}
		return $buf;
	}
	# -------------------------------------------------------
	/** A copy created without a designation takes the title of its record, and is available by default */
	public function hookSaveItem(array $pa_params = []) {
		$t_item = $pa_params['instance'] ?? null;
		$settings = self::settings($this->ops_plugin_path);
		if ($settings['enabled'] && ($t_item instanceof ca_objects)) { self::storeCompactIsbn($t_item, $settings); $this->warnOfSameIsbn($t_item); }
		if (!$settings['enabled'] || empty($pa_params['is_insert']) || !($t_item instanceof ca_objects) || ($t_item->getTypeCode() !== $settings['copy_type'])) { return $pa_params; }
		try {
			$label = trim((string)$t_item->get('ca_objects.preferred_labels.name'));
			$parent_id = (int)$t_item->get('parent_id');
			if ($parent_id && (($label === '') || ($label === '['.caGetBlankLabelText('ca_objects').']') || ($label === caGetBlankLabelText('ca_objects')))) {
				$t_parent = new ca_objects($parent_id);
				if (($title = trim((string)$t_parent->get('ca_objects.preferred_labels.name'))) !== '') {
					$t_item->removeAllLabels(__CA_LABEL_TYPE_PREFERRED__);
					$t_item->addLabel(['name' => $title], ca_locales::getDefaultCataloguingLocaleID(), null, true);
				}
			}
			// a new copy is available unless the form said otherwise (the editor opens the list on its empty value)
			if (($element = $settings['availability_element']) && ($settings['availability_available'] !== '') && ((string)$t_item->get('ca_objects.'.$element) === '')) {
				$t_item->removeAttributes($element);
				$t_item->addAttribute([$element => $settings['availability_available']], $element);
				$t_item->update();
			}
		} catch (Throwable $e) {
			caLogEvent('ERR', 'exemplaires: '.$e->getMessage(), 'exemplairesPlugin::hookSaveItem');
		}
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Forms under which one ISBN may have been typed, hyphens and spaces left out: its 13 and its 10 digit forms */
	public static function isbnForms(string $isbn) : array {
		$compact = strtoupper(preg_replace('/[^0-9Xx]/', '', $isbn));
		if (!in_array(strlen($compact), [10, 13], true)) { return ($compact !== '') ? [$compact] : []; }
		$forms = [$compact];
		if ((strlen($compact) === 13) && (strpos($compact, '978') === 0)) {
			$core = substr($compact, 3, 9); $sum = 0;
			for ($i = 0; $i < 9; $i++) { $sum += (10 - $i) * (int)$core[$i]; }
			$check = (11 - ($sum % 11)) % 11;
			$forms[] = $core.(($check === 10) ? 'X' : (string)$check);
		} elseif (strlen($compact) === 10) {
			$core = '978'.substr($compact, 0, 9); $sum = 0;
			for ($i = 0; $i < 12; $i++) { $sum += (int)$core[$i] * (($i % 2) ? 3 : 1); }
			$forms[] = $core.(string)((10 - ($sum % 10)) % 10);
		}
		return $forms;
	}
	# -------------------------------------------------------
	/** The ISBNs a record carries, in every form they may be searched under */
	private static function isbnFormsOf(ca_objects $t_item, string $element) : array {
		$forms = [];
		// a field may hold several numbers ("13 digits ; 10 digits")
		foreach((array)$t_item->get('ca_objects.'.$element, ['returnAsArray' => true]) as $value) {
			foreach(preg_split('/[;,\/]+/', (string)$value) as $isbn) { if (in_array(strlen(preg_replace('/[^0-9Xx]/', '', $isbn)), [10, 13], true)) { $forms = array_merge($forms, self::isbnForms($isbn)); } }
		}
		return array_values(array_unique($forms));
	}
	# -------------------------------------------------------
	/**
	 * The ISBN is kept as the cataloguer typed it. Its forms without hyphens, in 10 and 13 digits, are written
	 * beside it in a technical element no editor screen shows, so that a search finds the record whichever way
	 * the number is typed. Returns true when the element was rewritten.
	 */
	public static function storeCompactIsbn(ca_objects $t_item, array $settings) : bool {
		try {
			$element = (string)($settings['isbn_element'] ?? ''); $compact = (string)($settings['isbn_compact_element'] ?? '');
			if (($element === '') || ($compact === '') || !ca_metadata_elements::getElementID($element) || !ca_metadata_elements::getElementID($compact)) { return false; }
			$forms = self::isbnFormsOf($t_item, $element);
			$stored = array_values(array_filter(array_map('strval', (array)$t_item->get('ca_objects.'.$compact, ['returnAsArray' => true])), 'strlen'));
			$a = $forms; $b = $stored; sort($a); sort($b);
			if ($a === $b) { return false; }
			$t_item->setMode(ACCESS_WRITE);
			$t_item->removeAttributes($compact);
			foreach($forms as $form) { $t_item->addAttribute([$compact => $form], $compact); }
			$t_item->update();
			return !$t_item->numErrors();
		} catch (Throwable $e) {
			caLogEvent('ERR', 'exemplaires: '.$e->getMessage(), 'exemplairesPlugin::storeCompactIsbn');
			return false;
		}
	}
	# -------------------------------------------------------
	/**
	 * A record saved with an ISBN another record already carries (with or without hyphens, in 10 or 13 digits)
	 * is saved all the same: the cataloguer is told, with the other records named. Nothing is blocked.
	 */
	private function warnOfSameIsbn(ca_objects $t_item) : void {
		try {
			$settings = self::settings($this->ops_plugin_path);
			if ((($element = (string)($settings['isbn_element'] ?? '')) === '') || !($element_id = (int)ca_metadata_elements::getElementID($element))) { return; }
			if (!sizeof($forms = array_slice(self::isbnFormsOf($t_item, $element), 0, 8))) { return; }
			$likes = join(' OR ', array_fill(0, sizeof($forms), "UPPER(REPLACE(REPLACE(v.value_longtext1, '-', ''), ' ', '')) LIKE ?"));
			$o_db = new Db();
			$qr = $o_db->query("SELECT DISTINCT o.object_id, o.idno FROM ca_attribute_values v
				INNER JOIN ca_attributes a ON a.attribute_id = v.attribute_id INNER JOIN ca_objects o ON o.object_id = a.row_id
				WHERE v.element_id = ? AND a.table_num = ? AND o.deleted = 0 AND o.object_id <> ?
				AND ({$likes}) LIMIT 5", array_merge([$element_id, (int)$t_item->tableNum(), (int)$t_item->getPrimaryKey()], array_map(fn($f) => '%'.$f.'%', $forms)));
			$others = [];
			while($qr->nextRow()) {
				$t_other = new ca_objects((int)$qr->get('object_id'));
				$others[] = '<a href="'.caEditorUrl($this->getRequest(), 'ca_objects', (int)$qr->get('object_id')).'">'.htmlspecialchars(trim((string)$t_other->get('ca_objects.preferred_labels.name').' ('.(string)$qr->get('idno').')'), ENT_QUOTES, 'UTF-8').'</a>';
			}
			if (!sizeof($others)) { return; }
			$o_notification = new NotificationManager($this->getRequest());
			$o_notification->addNotification(IdC::_t('This ISBN is already carried by: %1. Check that this record is not a duplicate.', join(', ', $others)), __NOTIFICATION_TYPE_WARNING__);
		} catch (Throwable $e) {
			caLogEvent('ERR', 'exemplaires: '.$e->getMessage(), 'exemplairesPlugin::warnOfSameIsbn');
		}
	}
	# -------------------------------------------------------
	/** Account the loans made anonymous are given to; 0 when it cannot be had */
	public static function anonymousUserId(array $settings) : int {
		if ($settings['anonymous_user_name'] === '') { return 0; }
		$t_user = new ca_users();
		if (!$t_user->load(['user_name' => $settings['anonymous_user_name']])) {
			// a public account nobody can log in with: inactive, random password
			$t_user->set(['user_name' => $settings['anonymous_user_name'], 'password' => bin2hex(random_bytes(24)), 'fname' => '', 'lname' => IdC::_t('Anonymous reader'), 'email' => $settings['anonymous_user_name'].'@invalid.invalid', 'active' => 0, 'userclass' => 1]);
			$t_user->insert();
			if ($t_user->numErrors()) { caLogEvent('ERR', 'exemplaires: '.join('; ', $t_user->getErrors()), 'exemplairesPlugin::anonymousUserId'); return 0; }
		}
		return (int)$t_user->getPrimaryKey();
	}
	# -------------------------------------------------------
	/**
	 * The lending desk refuses an account that was closed or disabled, and is told, when it opens the loans of a
	 * reader, what stands in the way: reader blocked, subscription ended, limit of loans reached. Registered once
	 * the application controller exists (see batchGuard).
	 */
	public function hookAddDomainSecurityPolicy($pa_params=null) {
		static $registered = false;
		$settings = self::settings($this->ops_plugin_path);
		if (!$registered && (php_sapi_name() !== 'cli') && $settings['enabled'] && class_exists('AppController', false) && AppController::instanceExists()) {
			$registered = true;
			require_once(__CA_LIB_DIR__.'/Controller/AppController/AppControllerPlugin.php');
			require_once($this->ops_plugin_path.'/lib/ReadersDeskPlugin.php');
			AppController::getInstance()->registerPlugin(new ReadersDeskPlugin($this->ops_plugin_path));
		}
		// a hook that returns an empty value stops the chain: the plugins loaded after this one would never be called
		return is_array($pa_params) ? $pa_params : true;
	}
	# -------------------------------------------------------
	/**
	 * Loans returned for longer than the configured number of days are detached from their reader: they are
	 * given to the anonymous account and their notes are emptied. Counts and dates stay for the statistics.
	 * A loan that is still out is never touched. Returns the number of loans made anonymous.
	 */
	public static function anonymiseLoans(array $settings) : int {
		if (($settings['anonymise_loans_after_days'] <= 0) || ($settings['anonymous_user_name'] === '')) { return 0; }
		if (!($anonymous_id = self::anonymousUserId($settings))) { return 0; }
		$limit = time() - ($settings['anonymise_loans_after_days'] * 86400);
		$o_db = new Db();
		$qr = $o_db->query("SELECT count(*) c FROM ca_object_checkouts WHERE return_date IS NOT NULL AND return_date < ? AND user_id <> ? AND deleted = 0", [$limit, $anonymous_id]);
		$count = $qr->nextRow() ? (int)$qr->get('c') : 0;
		if ($count) {
			$o_db->query("UPDATE ca_object_checkouts SET user_id = ?, checkout_notes = '', return_notes = '' WHERE return_date IS NOT NULL AND return_date < ? AND user_id <> ? AND deleted = 0", [$anonymous_id, $limit, $anonymous_id]);
			caLogEvent('INFO', "exemplaires: $count loan(s) made anonymous", 'exemplairesPlugin::anonymiseLoans');
		}
		return $count;
	}
	# -------------------------------------------------------
	public function hookPeriodicTask(&$pa_params) {
		$settings = self::settings($this->ops_plugin_path);
		if ($settings['enabled']) { try { self::anonymiseLoans($settings); } catch (Throwable $e) { caLogEvent('ERR', 'exemplaires: '.$e->getMessage(), 'exemplairesPlugin::hookPeriodicTask'); } }
		return $pa_params;
	}
	# -------------------------------------------------------
	/** Entry of the shared menu "Outils" (created by the first plugin that needs it) */
	public function hookRenderMenuBar($pa_menu_bar) {
		$settings = self::settings($this->ops_plugin_path);
		if (!$settings['enabled'] || ($settings['mode'] !== 'exemplaire') || !($o_request = $this->getRequest()) || !$o_request->isLoggedIn()) { return $pa_menu_bar; }
		$tools = $o_request->user->canDoAction('can_use_exemplaires_tools'); $manages_readers = $o_request->user->canDoAction('can_manage_readers');
		if (!$tools && !$manages_readers) { return $pa_menu_bar; }
		if (!isset($pa_menu_bar['idc_tools'])) { $pa_menu_bar['idc_tools'] = ['displayName' => IdC::_t('Tools'), 'navigation' => []]; }
		if (!is_array($pa_menu_bar['idc_tools']['navigation'] ?? null)) { $pa_menu_bar['idc_tools']['navigation'] = []; }
		$entry = ['displayName' => IdC::_t('Records without copy'), 'default' => ['module' => 'exemplaires', 'controller' => 'Controle', 'action' => 'Index'], 'is_enabled' => 1];
		// With the "Bibliothèque" entry of the lending (navigation file of the instance) and the right to lend,
		// the list joins its sub-menu; otherwise it stays a line of "Outils".
		$o_config = Configuration::load();
		$lends = $o_config->get('enable_library_services') && $o_config->get('enable_object_checkout') && ($o_request->user->canDoAction('can_do_library_checkout') || $o_request->user->canDoAction('can_do_library_checkin'));
		$readers = ['displayName' => IdC::_t('Readers'), 'default' => ['module' => 'exemplaires', 'controller' => 'Lecteurs', 'action' => 'Index'], 'is_enabled' => 1];
		if ($lends && is_array($pa_menu_bar['idc_tools']['navigation']['idc_library']['submenu']['navigation'] ?? null)) {
			if ($manages_readers) { $pa_menu_bar['idc_tools']['navigation']['idc_library']['submenu']['navigation']['exemplaires_lecteurs'] = $readers; }
			if ($tools) { $pa_menu_bar['idc_tools']['navigation']['idc_library']['submenu']['navigation']['exemplaires'] = $entry; }
		} else {
			if ($manages_readers) { $pa_menu_bar['idc_tools']['navigation']['exemplaires_lecteurs'] = $readers; }
			if ($tools) { $pa_menu_bar['idc_tools']['navigation']['exemplaires'] = $entry; }
		}
		return $pa_menu_bar;
	}
	# -------------------------------------------------------
	static function getRoleActionList() {
		self::loadTranslations(__DIR__);
		return [
			'can_use_exemplaires_tools' => ['label' => IdC::_t('Can use the tools of the library copies'), 'description' => IdC::_t('User can list the records without copy and turn a set of records into the set of their copies, and back.')],
			'can_manage_readers' => ['label' => IdC::_t('Can manage the readers of the library'), 'description' => IdC::_t('User can register readers, change their card, category, subscription and blocking, and remove them.')]
		];
	}
	# -------------------------------------------------------
	/** Left column of the screens of the plugin (action Info of their controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		$pa_widgets_config['exemplairesInfo'] = [
			'domain' => ['module' => 'exemplaires', 'controller' => 'Controle'],
			'handler' => ['module' => 'exemplaires', 'controller' => 'Controle', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		$pa_widgets_config['exemplairesLecteursInfo'] = [
			'domain' => ['module' => 'exemplaires', 'controller' => 'Lecteurs'],
			'handler' => ['module' => 'exemplaires', 'controller' => 'Lecteurs', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
}
