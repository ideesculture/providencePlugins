<?php
/**
 * Index (GET)    the form: kind of record, field, CSV file
 * Run (POST)     compares the file with the database and shows the five lists
 * Csv (GET)      one list of the last comparison of the user, as a CSV file
 */
class CheckController extends ActionController {
	# -------------------------------------------------------
	// State-changing actions: POST with the session security token only (idc_hosting CA-19)
	const POST_ONLY_ACTIONS = ['Run'];
	const LISTS = ['found', 'missing', 'extra', 'file_duplicates', 'base_duplicates'];
	protected $settings;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/migrationCheck';
		$this->settings = migrationCheckPlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('migrationCheck is not enabled'), 404); }
		if (!$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_check_migration')) { throw new ApplicationException(_t('Access denied'), 403); }
		migrationCheckPlugin::loadTranslations($plugin_path);
	}
	# -------------------------------------------------------
	/** File the last comparison of the user is kept in, for the exports */
	private function store() : string {
		$dir = __CA_APP_DIR__.'/tmp/migrationCheck';
		if (!is_dir($dir)) { @mkdir($dir, 0770, true); }
		return $dir.'/user_'.(int)$this->request->getUserID().'.json';
	}
	# -------------------------------------------------------
	/** Kinds of records offered: [table => ['label' => ..., 'fields' => [...], 'types' => [code => name]]] */
	private function tables() : array {
		$tables = [];
		foreach($this->settings['tables'] as $table => $fields) {
			if (!($t_instance = Datamodel::getInstance($table, true)) || $this->request->config->get($table.'_disable')) { continue; }
			$types = [];
			if (method_exists($t_instance, 'getTypeList')) { foreach(($t_instance->getTypeList() ?: []) as $type) { $types[(string)$type['idno']] = (string)($type['name_singular'] ?? $type['idno']); } }
			// Names in the language of the user: the table name through the native catalogue, each field through its own label
			$field_labels = [];
			$idno_fields = array_filter([(string)$t_instance->getProperty('ID_NUMBERING_ID_FIELD'), 'idno', 'idno_stub']);
			foreach($fields as $field) {
				// The native labels of the identifier fields are uneven from one table to the next: one wording for all
				$field_labels[$field] = in_array($field, $idno_fields, true) ? IdC::_t('Identifier') : (trim((string)$t_instance->getDisplayLabel($table.'.'.$field)) ?: $field);
			}
			$tables[$table] = ['label' => caUcFirstUTF8Safe((string)_t($t_instance->getProperty('NAME_PLURAL'))), 'fields' => $fields, 'field_labels' => $field_labels, 'types' => $types];
		}
		return $tables;
	}
	# -------------------------------------------------------
	/** Spaces and case do not make two identifiers different */
	private static function key(string $value) : string {
		return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)));
	}
	# -------------------------------------------------------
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
	public function Index() {
		$this->view->setVar('tables', $this->tables());
		$this->view->setVar('result', null);
		$this->view->setVar('max_size', $this->settings['max_upload_size']);
		$this->render('check_html.php');
	}
	# -------------------------------------------------------
	/** Left column: how to prepare the file and how to read the result */
	public function Info($pa_parameters) {
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
	public function Run() {
		$this->requirePost();
		$tables = $this->tables();
		$table = (string)$this->request->getParameter('table', pString);
		$field = (string)$this->request->getParameter('field', pString);
		$column = max(1, (int)$this->request->getParameter('column', pInteger));
		$has_header = (bool)$this->request->getParameter('header', pInteger);
		$type_codes = array_values(array_intersect(array_keys($tables[$table]['types'] ?? []), array_map('strval', $this->request->getParameter('types', pArray) ?: [])));
		$upload = $_FILES['csv'] ?? null;
		$fail = function(string $message) { $this->notification->addNotification($message, __NOTIFICATION_TYPE_ERROR__); $this->response->setRedirect(caNavUrl($this->request, 'migrationCheck', 'Check', 'Index')); };
		if (!isset($tables[$table]) || !in_array($field, $tables[$table]['fields'], true)) { $fail(IdC::_t('Choose the kind of record and the field to compare.')); return; }
		if (!$upload || ((int)$upload['error'] !== UPLOAD_ERR_OK) || !is_uploaded_file($upload['tmp_name']) || ($upload['size'] > $this->settings['max_upload_size'] * 1048576)) { $fail(IdC::_t('The file could not be received (too large, or the transfer failed).')); return; }

		// ---- the file: one identifier per line, in the chosen column ----
		$content = (string)file_get_contents($upload['tmp_name']);
		if (substr($content, 0, 3) === "\xEF\xBB\xBF") { $content = substr($content, 3); }
		if (!mb_check_encoding($content, 'UTF-8')) { $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252'); }
		$first = strtok($content, "\n");
		$delimiter = (substr_count((string)$first, ';') >= substr_count((string)$first, ',')) ? ((substr_count((string)$first, "\t") > substr_count((string)$first, ';')) ? "\t" : ';') : ',';
		$stream = fopen('php://temp', 'w+'); fwrite($stream, $content); rewind($stream);
		$file = []; $file_duplicates = []; $lines = 0;
		while((($row = fgetcsv($stream, 0, $delimiter)) !== false) && ($lines < $this->settings['max_lines'])) {
			$lines++;
			if ($has_header && ($lines === 1)) { continue; }
			$value = trim((string)($row[$column - 1] ?? ''));
			if ($value === '') { continue; }
			$key = self::key($value);
			if (isset($file[$key])) { $file_duplicates[$key] = ($file_duplicates[$key] ?? 1) + 1; continue; }
			$file[$key] = $value;
		}
		fclose($stream);
		if (!sizeof($file)) { $fail(IdC::_t('No identifier found in column %1 of this file.', $column)); return; }

		// ---- the database: every record of the table (and types), with the value of the field ----
		$t_instance = Datamodel::getInstance($table, true);
		$pk = $t_instance->primaryKey();
		$o_db = new Db();
		$where = $t_instance->hasField('deleted') ? 't.deleted = 0' : '1';
		if (sizeof($type_codes) && sizeof($type_ids = array_values(array_filter(array_map(fn($code) => (int)$t_instance->getTypeIDForCode($code), $type_codes))))) { $where .= ' AND t.type_id IN ('.join(',', $type_ids).')'; }
		if ($t_instance->hasField($field)) {
			$qr = $o_db->query("SELECT t.$pk AS id, t.$field AS value FROM $table t WHERE $where");
		} elseif ($element_id = (int)ca_metadata_elements::getElementID($field)) {
			$qr = $o_db->query("SELECT t.$pk AS id, v.value_longtext1 AS value FROM $table t INNER JOIN ca_attributes a ON a.table_num = ? AND a.row_id = t.$pk INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = ? WHERE $where", [(int)$t_instance->tableNum(), $element_id]);
		} else { $fail(IdC::_t('Choose the kind of record and the field to compare.')); return; }
		$base = []; $base_duplicates = []; $records = 0;
		while($qr->nextRow()) {
			$value = trim((string)$qr->get('value'));
			if ($value === '') { continue; }
			$records++;
			$key = self::key($value);
			if (isset($base[$key])) { $base_duplicates[$key][] = (int)$qr->get('id'); continue; }
			$base[$key] = ['value' => $value, 'id' => (int)$qr->get('id')];
		}

		$lists = ['found' => [], 'missing' => [], 'extra' => [], 'file_duplicates' => [], 'base_duplicates' => []];
		foreach($file as $key => $value) {
			if (isset($base[$key])) { $lists['found'][] = [$value, $base[$key]['id']]; } else { $lists['missing'][] = [$value, null]; }
		}
		foreach($base as $key => $record) { if (!isset($file[$key])) { $lists['extra'][] = [$record['value'], $record['id']]; } }
		foreach($file_duplicates as $key => $count) { $lists['file_duplicates'][] = [$file[$key].' (×'.$count.')', null]; }
		foreach($base_duplicates as $key => $ids) { $lists['base_duplicates'][] = [$base[$key]['value'].' (×'.(sizeof($ids) + 1).')', $base[$key]['id']]; }

		$result = [
			'table' => $table, 'field' => $field, 'types' => $type_codes, 'file_name' => basename((string)$upload['name']), 'on' => time(),
			'file_count' => sizeof($file), 'base_count' => sizeof($base), 'lines' => $lines, 'records' => $records, 'lists' => $lists
		];
		@file_put_contents($this->store(), json_encode($result, JSON_UNESCAPED_UNICODE));
		$this->view->setVar('tables', $tables);
		$this->view->setVar('result', $result);
		$this->view->setVar('max_rows', $this->settings['max_rows']);
		$this->view->setVar('max_size', $this->settings['max_upload_size']);
		$this->render('check_html.php');
	}
	# -------------------------------------------------------
	/** A cell a spreadsheet would read as a formula (it starts with = + - @) is written as text */
	private static function csvCell($value) {
		return (is_string($value) && !is_numeric($value) && preg_match('/^[=+\\-@\t\r]/', $value)) ? "'".$value : $value;
	}
	# -------------------------------------------------------
	public function Csv() {
		$list = (string)$this->request->getParameter('list', pString);
		$result = json_decode((string)@file_get_contents($this->store()), true);
		if (!is_array($result) || !in_array($list, self::LISTS, true)) { throw new ApplicationException(_t('Access denied'), 403); }
		$out = fopen('php://temp', 'w+');
		fwrite($out, "\xEF\xBB\xBF");
		fputcsv($out, [IdC::_t('Identifier'), IdC::_t('Record number')], ';');
		foreach(($result['lists'][$list] ?? []) as $row) { fputcsv($out, array_map([self::class, 'csvCell'], [$row[0], $row[1] ?? '']), ';'); }
		rewind($out);
		$this->response->addHeader('Content-Type', 'text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition', 'attachment; filename="rapprochement_'.$list.'_'.date('Y-m-d').'.csv"');
		$this->response->sendHeaders();
		print stream_get_contents($out);
		exit;
	}
	# -------------------------------------------------------
}
