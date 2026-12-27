<?php
/**
 * Index (GET)       the templates, and the documents the user asked for in the background
 * Form (GET)        a template: its settings, its versions, the test of its tags
 * Save (POST)       creates or updates a template, with a Word file or without
 * Restore (POST)    makes an earlier version the current one again
 * Delete (POST)     removes a template
 * Download (GET)    the Word file of a version
 * Preview (GET)     PDF of the current version filled from a record, shown in the browser
 * Generate (GET)    the document of a record: sent at once, or queued for templates in the background
 * JobFile (GET)     a document produced in the background
 * Install (POST)    creates the tables of the plugin
 *
 * Visual editor, working on a copy of the Word file in use until it is published as a new version:
 * Editor (GET)      the screen
 * DraftFile (GET)   the Word file being edited, rendered by the browser
 * Fields (GET)      fields offered for a kind of record, as JSON
 * Edit (POST)       edits to write in the file being edited
 * Undo (POST)       goes back one edit
 * Publish (POST)    the file being edited becomes the new version in use
 * Discard (POST)    drops the edits
 */
class TemplatesController extends ActionController {
	# -------------------------------------------------------
	// State-changing actions: POST with the session security token only (idc_hosting CA-19)
	const POST_ONLY_ACTIONS = ['Save', 'Restore', 'Delete', 'Install', 'Edit', 'Undo', 'Publish', 'Discard'];
	/** @var DocumentTemplatesConfig */
	protected $config;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/documentTemplates';
		$this->config = DocumentTemplatesConfig::instance($plugin_path);
		if (!$this->config->enabled()) { throw new ApplicationException(_t('documentTemplates is not enabled'), 404); }
		if (!$this->request->isLoggedIn()) { throw new ApplicationException(_t('Access denied'), 403); }
		documentTemplatesPlugin::loadTranslations($plugin_path);
	}
	# -------------------------------------------------------
	private function canUse() : bool { return (bool)$this->request->user->canDoAction('can_use_document_templates'); }
	private function canEdit() : bool { return (bool)$this->request->user->canDoAction('can_edit_document_templates'); }
	# -------------------------------------------------------
	private function back(string $message, bool $ok=true, ?int $template_id=null) : void {
		$this->notification->addNotification($message, $ok ? __NOTIFICATION_TYPE_INFO__ : __NOTIFICATION_TYPE_ERROR__);
		$this->response->setRedirect($template_id
			? caNavUrl($this->request, 'documentTemplates', 'Templates', 'Form', ['template_id' => $template_id])
			: caNavUrl($this->request, 'documentTemplates', 'Templates', 'Index'));
	}
	# -------------------------------------------------------
	/** Tables a template can be made for: [table name => plural name] */
	private function tables() : array {
		$tables = [];
		foreach(['ca_objects', 'ca_object_lots', 'ca_loans', 'ca_occurrences', 'ca_movements', 'ca_collections', 'ca_entities', 'ca_storage_locations', 'ca_places'] as $table) {
			if (($t_instance = Datamodel::getInstance($table, true)) && !$this->request->config->get($table.'_disable')) { $tables[$table] = (string)_t((string)$t_instance->getProperty('NAME_PLURAL')); }	// the property may have been read before the language was known: translated again here
		}
		return $tables;
	}
	# -------------------------------------------------------
	/** Record types of a table: [code => name] */
	private function types(string $table) : array {
		$t_instance = Datamodel::getInstance($table, true);
		$types = [];
		if (!$t_instance || !method_exists($t_instance, 'getTypeList')) { return $types; }
		foreach(($t_instance->getTypeList() ?: []) as $type) { $types[(string)$type['idno']] = (string)($type['name_singular'] ?? $type['idno']); }
		return $types;
	}
	# -------------------------------------------------------
	/** The record named by the request for a template, when the user may read it */
	private function record(array $template, string $parameter='id') : ?BaseModel {
		$t_record = Datamodel::getInstance((int)$template['table_num'], false);
		$value = trim((string)$this->request->getParameter($parameter, pString));
		if (!$t_record || ($value === '')) { return null; }
		// an identifier typed by the user is accepted as well as a record number
		if (!(ctype_digit($value) && $t_record->load((int)$value)) && !($t_record->hasField('idno') && $t_record->load(['idno' => $value, 'deleted' => 0]))) { return null; }
		if ($t_record->hasField('deleted') && $t_record->get('deleted')) { return null; }
		if (method_exists($t_record, 'isReadable') && !$t_record->isReadable($this->request)) { return null; }
		return $t_record;
	}
	# -------------------------------------------------------
	private function send(string $path, string $name, string $mime, bool $inline=false) : void {
		$this->response->addHeader('Content-Type', $mime);
		$this->response->addHeader('Content-Disposition', ($inline ? 'inline' : 'attachment').'; filename="'.str_replace('"', '', $name).'"; filename*=UTF-8\'\''.rawurlencode($name));
		$this->response->addHeader('Content-Length', (string)filesize($path));
		$this->response->addHeader('Cache-Control', 'private, no-store');
		$this->response->sendHeaders();
		readfile($path);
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
		if (!$this->canUse() && !$this->canEdit()) { throw new ApplicationException(_t('Access denied'), 403); }
		$this->view->setVar('installed', DocumentTemplatesStore::installed());
		$this->view->setVar('templates', DocumentTemplatesStore::templates());
		$this->view->setVar('tables', $tables = $this->tables());
		$type_names = [];
		foreach(array_keys($tables) as $table) { $type_names[$table] = $this->types($table); }
		$this->view->setVar('type_names', $type_names);
		$this->view->setVar('can_edit', $this->canEdit());
		$this->view->setVar('jobs', DocumentTemplatesStore::jobsOf((int)$this->request->getUserID()));
		$this->view->setVar('keep_hours', (int)($this->config->get('keep_results_hours') ?: 48));
		$this->view->setVar('soffice', DocumentTemplatesConverter::binary((string)$this->config->get('soffice_path')));
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	/** Left column of the templates screens: figures, and how a field is written in the Word file */
	public function Info($pa_parameters) {
		if (!DocumentTemplatesStore::installed()) { return ''; }
		$tables = $this->tables();
		$per_table = [];
		foreach(DocumentTemplatesStore::templates() as $template) {
			$table = Datamodel::getTableName((int)$template['table_num']);
			$per_table[$table] = ($per_table[$table] ?? 0) + 1;
		}
		arsort($per_table);
		$this->view->setVar('per_table', $per_table);
		$this->view->setVar('tables', $tables);
		$this->view->setVar('can_edit', $this->canEdit());
		$this->view->setVar('jobs', sizeof(DocumentTemplatesStore::jobsOf((int)$this->request->getUserID())));
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
	public function Form() {
		if (!$this->canEdit() || !DocumentTemplatesStore::installed()) { throw new ApplicationException(_t('Access denied'), 403); }
		$template_id = (int)$this->request->getParameter('template_id', pInteger);
		$template = $template_id ? DocumentTemplatesStore::template($template_id) : null;
		if ($template_id && !$template) { $this->back(IdC::_t('This template no longer exists.'), false); return; }
		$tables = $this->tables();
		$table = $template ? Datamodel::getTableName((int)$template['table_num']) : (string)$this->request->getParameter('table', pString);
		if (!isset($tables[$table])) { $table = (string)array_key_first($tables); }

		$tags = []; $errors = []; $samples = [];
		if ($template && $template['version_id'] && ($version = DocumentTemplatesStore::version($template_id))) {
			$file = tempnam($this->config->workDirectory(), 'scan');
			file_put_contents($file, $version['content']);
			$merger = new DocxMerger($file);
			$tags = DocumentTemplatesResolver::check($merger->scan(), $table, is_array($follows = $this->config->get('field_access_follows')) ? $follows : []);
			$errors = $merger->errors();
			@unlink($file);
			foreach(DocumentTemplatesConverter::missingFonts((string)$version['content']) as $font => $used) {
				$errors[] = ['part' => '', 'error' => IdC::_t('The font %1 is not on the server: the PDF will use %2 instead, and its layout may differ from the Word file.', $font, $used), 'tag' => ''];
			}
			// latest records of the template's types, offered for the preview
			$t_instance = Datamodel::getInstance($table, true);
			$criteria = $t_instance->hasField('deleted') ? ['deleted' => 0] : [];
			$type_ids = array_values(array_filter(array_map(fn($code) => (int)$t_instance->getTypeIDForCode($code), $template['type_codes'])));
			if (sizeof($type_ids)) { $criteria['type_id'] = ['IN', $type_ids]; }
			$qr = call_user_func([$table, 'find'], sizeof($criteria) ? $criteria : '*', ['returnAs' => 'searchResult', 'sort' => $table.'.'.$t_instance->primaryKey(), 'sortDirection' => 'desc', 'limit' => 8]);
			while($qr && $qr->nextHit()) {
				$samples[(int)$qr->get($table.'.'.$t_instance->primaryKey())] = trim((string)$qr->get($table.'.idno').' – '.(string)$qr->get($table.'.preferred_labels'), ' –');
				if (sizeof($samples) >= 8) { break; }
			}
		}
		$this->view->setVar('template', $template);
		$this->view->setVar('table', $table);
		$this->view->setVar('tables', $tables);
		$this->view->setVar('types', $this->types($table));
		$this->view->setVar('versions', $template ? DocumentTemplatesStore::versions($template_id) : []);
		$this->view->setVar('tags', $tags);
		$this->view->setVar('errors', $errors);
		$this->view->setVar('samples', $samples);
		$this->view->setVar('max_size', (int)($this->config->get('max_upload_size') ?: 20));
		$this->render('form_html.php');
	}
	# -------------------------------------------------------
	public function Save() {
		$this->requirePost();
		if (!$this->canEdit() || !DocumentTemplatesStore::installed()) { throw new ApplicationException(_t('Access denied'), 403); }
		$template_id = (int)$this->request->getParameter('template_id', pInteger) ?: null;
		$template = $template_id ? DocumentTemplatesStore::template($template_id) : null;
		if ($template_id && !$template) { $this->back(IdC::_t('This template no longer exists.'), false); return; }
		$tables = $this->tables();
		$table = $template ? Datamodel::getTableName((int)$template['table_num']) : (string)$this->request->getParameter('table', pString);
		if (!isset($tables[$table])) { $this->back(IdC::_t('Choose the kind of record the template is for.'), false); return; }
		$name = trim((string)$this->request->getParameter('name', pString));
		if ($name === '') { $this->back(IdC::_t('Give the template a name.'), false, $template_id); return; }

		$types = array_keys($this->types($table));
		$wanted_types = $this->request->getParameter('type_codes', pArray) ?: [];
		$formats = array_values(array_intersect(['pdf', 'docx'], $this->request->getParameter('formats', pArray) ?: []));
		if (!sizeof($formats)) { $formats = ['pdf']; }

		// the Word file, when one is sent
		$content = null; $filename = '';
		$upload = $_FILES['docx'] ?? null;
		if ($upload && (int)$upload['error'] !== UPLOAD_ERR_NO_FILE) {
			$max = (int)($this->config->get('max_upload_size') ?: 20) * 1048576;
			if (((int)$upload['error'] !== UPLOAD_ERR_OK) || !is_uploaded_file($upload['tmp_name']) || ($upload['size'] > $max)) {
				$this->back(IdC::_t('The file could not be received (too large, or the transfer failed).'), false, $template_id); return;
			}
			$zip = new ZipArchive();
			if (($zip->open($upload['tmp_name']) !== true) || ($zip->locateName('word/document.xml') === false)) {
				$this->back(IdC::_t('This file is not a Word document (.docx).'), false, $template_id); return;
			}
			$zip->close();
			$content = file_get_contents($upload['tmp_name']);
			$filename = basename((string)$upload['name']);
		}
		if (!$template_id && is_null($content)) { $this->back(IdC::_t('Choose the Word file of the template.'), false); return; }

		$template_id = DocumentTemplatesStore::saveTemplate($template_id, [
			'name' => mb_substr($name, 0, 255), 'table_num' => (int)Datamodel::getTableNum($table),
			'type_codes' => array_values(array_intersect($types, array_map('strval', $wanted_types))),
			'formats' => $formats, 'background' => (bool)$this->request->getParameter('background', pInteger)
		], (int)$this->request->getUserID());
		$dropped = false;
		if (!is_null($content)) {
			// a draft of the visual editor was started from the former file: publishing it would bring that file back
			$dropped = (bool)DocumentTemplatesStore::draft($template_id);
			DocumentTemplatesStore::addVersion($template_id, $filename, $content, (int)$this->request->getUserID(), trim((string)$this->request->getParameter('note', pString)));
			DocumentTemplatesStore::clearDraft($template_id);
		}
		$message = is_null($content) ? IdC::_t('Template saved.') : IdC::_t('Template saved with its new Word file. Check the list of fields below.');
		if ($dropped) { $message .= ' '.IdC::_t('The changes in progress in the visual editor were dropped: they started from the former file.'); }
		$this->back($message, true, $template_id);
	}
	# -------------------------------------------------------
	public function Restore() {
		$this->requirePost();
		if (!$this->canEdit()) { throw new ApplicationException(_t('Access denied'), 403); }
		$template_id = (int)$this->request->getParameter('template_id', pInteger);
		$ok = DocumentTemplatesStore::template($template_id) && DocumentTemplatesStore::restore($template_id, (int)$this->request->getParameter('version_id', pInteger));
		if ($ok) { DocumentTemplatesStore::clearDraft($template_id); }		// the draft started from another version
		$this->back($ok ? IdC::_t('This version is the one in use again.') : IdC::_t('This version no longer exists.'), $ok, $template_id);
	}
	# -------------------------------------------------------
	public function Delete() {
		$this->requirePost();
		if (!$this->canEdit()) { throw new ApplicationException(_t('Access denied'), 403); }
		$template_id = (int)$this->request->getParameter('template_id', pInteger);
		if (DocumentTemplatesStore::template($template_id)) { DocumentTemplatesStore::deleteTemplate($template_id); }
		$this->back(IdC::_t('Template deleted.'));
	}
	# -------------------------------------------------------
	public function Download() {
		if (!$this->canEdit()) { throw new ApplicationException(_t('Access denied'), 403); }
		$template_id = (int)$this->request->getParameter('template_id', pInteger);
		$version = DocumentTemplatesStore::version($template_id, (int)$this->request->getParameter('version_id', pInteger) ?: null);
		if (!DocumentTemplatesStore::template($template_id) || !$version) { $this->back(IdC::_t('This version no longer exists.'), false); return; }
		$file = tempnam($this->config->workDirectory(), 'dl');
		file_put_contents($file, $version['content']);
		$this->send($file, $version['filename'] ?: 'template.docx', DocumentTemplatesGenerator::MIME['docx']);
		@unlink($file);
		exit;
	}
	# -------------------------------------------------------
	/** Produces and sends a document; $inline shows it in the browser */
	private function produce(array $template, BaseModel $t_record, string $format, bool $inline, ?string $draft=null) : bool {
		$version = is_null($draft) ? DocumentTemplatesStore::version((int)$template['template_id']) : ['content' => $draft];
		if (!$version) { return false; }
		$result = DocumentTemplatesGenerator::generate($this->config, $template, $version, $t_record, $format, $this->request->user);
		if (!$result['ok']) {
			$this->notification->addNotification(IdC::_t('The document could not be produced: %1', $result['error']), __NOTIFICATION_TYPE_ERROR__);
			return false;
		}
		$this->send($result['path'], $result['name'], $result['mime'], $inline);
		DocumentTemplatesConverter::removeDirectory($result['dir']);
		exit;
	}
	# -------------------------------------------------------
	public function Preview() {
		if (!$this->canEdit()) { throw new ApplicationException(_t('Access denied'), 403); }
		$template = DocumentTemplatesStore::template((int)$this->request->getParameter('template_id', pInteger));
		if (!$template) { $this->back(IdC::_t('This template no longer exists.'), false); return; }
		if (!($t_record = $this->record($template, 'record'))) { $this->back(IdC::_t('No record found with this identifier.'), false, (int)$template['template_id']); return; }
		$draft = $this->request->getParameter('draft', pInteger) ? DocumentTemplatesStore::draft((int)$template['template_id']) : null;
		$this->produce($template, $t_record, 'pdf', true, $draft ? (string)$draft['content'] : null);
		$this->response->setRedirect(caNavUrl($this->request, 'documentTemplates', 'Templates', 'Form', ['template_id' => (int)$template['template_id']]));
	}
	# -------------------------------------------------------
	public function Generate() {
		if (!$this->canUse()) { throw new ApplicationException(_t('Access denied'), 403); }
		$template = DocumentTemplatesStore::template((int)$this->request->getParameter('template_id', pInteger));
		$t_record = $template ? $this->record($template) : null;
		if (!$template || !$t_record || !isset(DocumentTemplatesStore::templatesFor($t_record)[(int)$template['template_id']])) { throw new ApplicationException(_t('Access denied'), 403); }
		$format = (string)$this->request->getParameter('format', pString);
		if (!in_array($format, $template['formats'], true)) { $format = (string)$template['formats'][0]; }
		if (($format === 'pdf') && !DocumentTemplatesGenerator::pdfAllowed($this->config, $template, $t_record)) {
			$this->notification->addNotification(IdC::_t('No PDF: more than %1 records under this one.', (int)$this->config->get('pdf_max_descendants')), __NOTIFICATION_TYPE_ERROR__);
			$this->response->setRedirect(caEditorUrl($this->request, $t_record->tableName(), $t_record->getPrimaryKey()));
			return;
		}
		if ($template['background']) {
			$this->requirePost();	// the request is written in the database
			DocumentTemplatesStore::addJob($template, (int)$t_record->tableNum(), (int)$t_record->getPrimaryKey(), $format, (int)$this->request->getUserID());
			$this->notification->addNotification(IdC::_t('The document is being prepared. It will be available in a few minutes in Document templates, under "My documents".'), __NOTIFICATION_TYPE_INFO__);
			$this->response->setRedirect(caEditorUrl($this->request, $t_record->tableName(), $t_record->getPrimaryKey()));
			return;
		}
		$this->produce($template, $t_record, $format, $format === 'pdf');
		$this->response->setRedirect(caEditorUrl($this->request, $t_record->tableName(), $t_record->getPrimaryKey()));
	}
	# -------------------------------------------------------
	public function JobFile() {
		if (!$this->canUse()) { throw new ApplicationException(_t('Access denied'), 403); }
		$job = DocumentTemplatesStore::job((int)$this->request->getParameter('job_id', pInteger));
		$path = $job ? realpath((string)$job['result_path']) : false;
		$work = realpath($this->config->workDirectory());
		if (!$job || ((int)$job['user_id'] !== (int)$this->request->getUserID()) || ($job['status'] !== 'done') || !$path || !$work || (strpos($path, $work.'/') !== 0)) {
			$this->back(IdC::_t('This document is no longer available.'), false); return;
		}
		$this->send($path, (string)$job['result_name'], DocumentTemplatesGenerator::MIME[$job['format']] ?? 'application/octet-stream');
		exit;
	}
	# -------------------------------------------------------
	private function json(array $data, int $code=200) : void {
		$this->response->setContentType('application/json');
		if ($code !== 200) { $this->response->setHTTPResponseCode($code, ''); }
		$this->response->addContent(json_encode($data, JSON_UNESCAPED_UNICODE));
	}
	# -------------------------------------------------------
	/** The template named by the request, for who may manage templates */
	private function edited() : array {
		if (!$this->canEdit() || !DocumentTemplatesStore::installed()) { throw new ApplicationException(_t('Access denied'), 403); }
		$template = DocumentTemplatesStore::template((int)$this->request->getParameter('template_id', pInteger));
		if (!$template || !$template['version_id']) { throw new ApplicationException(_t('Access denied'), 403); }
		return $template;
	}
	# -------------------------------------------------------
	/** The file being edited; started from the version in use when nothing is in progress */
	private function draftOf(array $template) : array {
		$template_id = (int)$template['template_id'];
		if ($draft = DocumentTemplatesStore::draft($template_id)) { return $draft; }
		$version = DocumentTemplatesStore::version($template_id);
		// brought to the form the editor works on: every tag held by one run
		$content = DocxEditor::apply((string)$version['content'], [], $this->config->workDirectory()) ?? (string)$version['content'];
		DocumentTemplatesStore::setDraft($template_id, $content, (int)$this->request->getUserID(), false);
		return DocumentTemplatesStore::draft($template_id);
	}
	# -------------------------------------------------------
	public function Editor() {
		$template = $this->edited();
		$draft = $this->draftOf($template);
		$table = Datamodel::getTableName((int)$template['table_num']);
		$t_instance = Datamodel::getInstance($table, true);
		$samples = [];
		$criteria = $t_instance->hasField('deleted') ? ['deleted' => 0] : [];
		$type_ids = array_values(array_filter(array_map(fn($code) => (int)$t_instance->getTypeIDForCode($code), $template['type_codes'])));
		if (sizeof($type_ids)) { $criteria['type_id'] = ['IN', $type_ids]; }
		$qr = call_user_func([$table, 'find'], sizeof($criteria) ? $criteria : '*', ['returnAs' => 'searchResult', 'sort' => $table.'.'.$t_instance->primaryKey(), 'sortDirection' => 'desc', 'limit' => 12]);
		while($qr && $qr->nextHit() && (sizeof($samples) < 12)) {
			$samples[(int)$qr->get($table.'.'.$t_instance->primaryKey())] = trim((string)$qr->get($table.'.idno').' – '.(string)$qr->get($table.'.preferred_labels'), ' –');
		}
		$this->view->setVar('template', $template);
		$this->view->setVar('table', $table);
		$this->view->setVar('changes', (int)$draft['changes']);
		$this->view->setVar('can_undo', DocumentTemplatesStore::undoSteps((int)$template['template_id']) > 0);
		$this->view->setVar('samples', $samples);
		$this->view->setVar('catalogue', DocumentTemplatesFields::catalogue($table, null, $template['type_codes']));
		$this->view->setVar('plugin_url', __CA_URL_ROOT__.'/app/plugins/documentTemplates');
		$this->render('editor_html.php');
	}
	# -------------------------------------------------------
	public function DraftFile() {
		$template = $this->edited();
		$draft = $this->draftOf($template);
		$this->response->addHeader('Content-Type', DocumentTemplatesGenerator::MIME['docx']);
		$this->response->addHeader('Content-Length', (string)strlen($draft['content']));
		$this->response->addHeader('Cache-Control', 'private, no-store');
		$this->response->sendHeaders();
		print $draft['content'];
		exit;
	}
	# -------------------------------------------------------
	public function Fields() {
		$template = $this->edited();
		$table = (string)$this->request->getParameter('table', pString);
		if (!in_array($table, DocumentTemplatesFields::RELATED, true)) { $this->json(['ok' => false], 404); return; }
		$this->json(['ok' => true] + DocumentTemplatesFields::catalogue($table, Datamodel::getTableName((int)$template['table_num'])));
	}
	# -------------------------------------------------------
	public function Edit() {
		$this->requirePost();
		$template = $this->edited();
		$draft = $this->draftOf($template);
		$edits = json_decode((string)($_POST['edits'] ?? ''), true);	// read as sent: the text of the paragraphs must reach the comparison untouched
		$token = caGenerateCSRFToken($this->request);
		if (!is_array($edits) || !sizeof($edits) || (sizeof($edits) > 20)) { $this->json(['ok' => false, 'message' => IdC::_t('Nothing to change.'), 'token' => $token]); return; }
		foreach($edits as $i => $edit) {
			// tags only: the editor never writes free text in the document
			$text = (string)($edit['text'] ?? '');
			if (($text !== '') && !preg_match('/^\{\{[^{}]{1,500}\}\}$/u', $text)) { $this->json(['ok' => false, 'message' => IdC::_t('Nothing to change.'), 'token' => $token]); return; }
			if ((($edit['kind'] ?? 'text') === 'block') && !preg_match('/^ca_[a-z_]+$/', (string)($edit['spec'] ?? ''))) { $this->json(['ok' => false, 'message' => IdC::_t('Nothing to change.'), 'token' => $token]); return; }
		}
		$error = null;
		$content = DocxEditor::apply((string)$draft['content'], $edits, $this->config->workDirectory(), $error);
		if (is_null($content)) {
			$this->json(['ok' => false, 'token' => $token, 'message' => ($error === 'place_not_found')
				? IdC::_t('This place of the document could not be found in the Word file (tabs, page numbers or special characters nearby). Make this change in Word.')
				: IdC::_t('The Word file could not be changed.')]);
			return;
		}
		DocumentTemplatesStore::setDraft((int)$template['template_id'], $content, (int)$this->request->getUserID());
		$this->json(['ok' => true, 'token' => $token]);
	}
	# -------------------------------------------------------
	public function Undo() {
		$this->requirePost();
		$template = $this->edited();
		$ok = DocumentTemplatesStore::undoDraft((int)$template['template_id']);
		$this->json(['ok' => $ok, 'can_undo' => DocumentTemplatesStore::undoSteps((int)$template['template_id']) > 0, 'token' => caGenerateCSRFToken($this->request)]);
	}
	# -------------------------------------------------------
	public function Publish() {
		$this->requirePost();
		$template = $this->edited();
		$template_id = (int)$template['template_id'];
		$draft = DocumentTemplatesStore::draft($template_id);
		if (!$draft || !(int)$draft['changes']) { $this->back(IdC::_t('Nothing was changed.'), true, $template_id); return; }
		$note = trim((string)$this->request->getParameter('note', pString)) ?: IdC::_t('Changed in the visual editor');
		DocumentTemplatesStore::addVersion($template_id, (string)$template['filename'], (string)$draft['content'], (int)$this->request->getUserID(), $note);
		DocumentTemplatesStore::clearDraft($template_id);
		$this->back(IdC::_t('The changes are saved as a new version, now in use.'), true, $template_id);
	}
	# -------------------------------------------------------
	public function Discard() {
		$this->requirePost();
		$template = $this->edited();
		DocumentTemplatesStore::clearDraft((int)$template['template_id']);
		$this->back(IdC::_t('The changes were dropped.'), true, (int)$template['template_id']);
	}
	# -------------------------------------------------------
	public function Install() {
		$this->requirePost();
		if (!$this->canEdit()) { throw new ApplicationException(_t('Access denied'), 403); }
		$this->back(DocumentTemplatesStore::install() ? IdC::_t('The tables of the plugin are in place.') : IdC::_t('The tables could not be created.'));
	}
	# -------------------------------------------------------
}
