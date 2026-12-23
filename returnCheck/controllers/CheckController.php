<?php
/**
 * Index (GET)    the objects of a file, to tick
 * Apply (POST)   writes the returns
 */
require_once(__CA_APP_DIR__.'/plugins/returnCheck/lib/ReturnCheck.php');

class CheckController extends ActionController {
	# -------------------------------------------------------
	// State-changing actions: POST with the session security token only (idc_hosting CA-19)
	const POST_ONLY_ACTIONS = ['Apply'];
	/** @var array */
	protected $settings;
	/** @var ReturnCheck */
	protected $check;
	/** @var BaseModel the file */
	protected $record;
	/** @var array definition of the file */
	protected $file;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/returnCheck';
		$this->settings = returnCheckPlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('returnCheck is not enabled'), 404); }
		if (!$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_check_returns')) { throw new ApplicationException(_t('Access denied'), 403); }
		returnCheckPlugin::loadTranslations($plugin_path);
		$this->check = new ReturnCheck($this->settings);
		$table = (string)$this->request->getParameter('table', pString);
		$known = array_unique(array_map(fn($file) => (string)($file['table'] ?? ''), $this->settings['files']));
		$this->record = in_array($table, $known, true) ? Datamodel::getInstance($table, false) : null;
		if (!$this->record || !$this->record->load((int)$this->request->getParameter('id', pInteger)) || $this->record->get('deleted')
			|| !($this->file = $this->check->fileFor($this->record))
			|| (method_exists($this->record, 'isSaveable') && !$this->record->isSaveable($this->request))) {
			throw new ApplicationException(_t('Access denied'), 403);
		}
	}
	# -------------------------------------------------------
	private function chainAvailable() : bool {
		return !empty($this->file['chain']) && class_exists('recordChainPlugin') && $this->request->user->canDoAction('can_use_record_chains');
	}
	# -------------------------------------------------------
	private function back() : void {
		$this->response->setRedirect(caNavUrl($this->request, 'returnCheck', 'Check', 'Index', ['table' => $this->record->tableName(), 'id' => (int)$this->record->getPrimaryKey()]));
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
		$table = $this->record->tableName();
		$this->view->setVar('record', $this->record);
		$this->view->setVar('record_label', trim((string)$this->record->getLabelForDisplay().' ('.(string)$this->record->get("{$table}.idno").')'));
		$this->view->setVar('record_url', caEditorUrl($this->request, $table, (int)$this->record->getPrimaryKey()));
		$this->view->setVar('file', $this->file);
		$this->view->setVar('rows', $this->check->rows($this->record, $this->file));
		$movements = $this->check->movementsFollowed($this->record);
		$this->view->setVar('movements', $movements);
		$this->view->setVar('locations', $movements ? $this->check->locations() : []);
		$this->view->setVar('chain', $this->chainAvailable());
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	/** Left column: how many works are back, how many are late, and how to check them in */
	public function Info($pa_parameters) {
		$rows = $this->check->rows($this->record, $this->file);
		$this->view->setVar('total', sizeof($rows));
		$this->view->setVar('back', sizeof(array_filter($rows, fn($r) => !is_null($r['returned']))));
		$this->view->setVar('late', sizeof(array_filter($rows, fn($r) => !empty($r['late']))));
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
	public function Apply() {
		$this->requirePost();
		global $g_ui_locale_id;
		$o_notification = new NotificationManager($this->request);
		$rows = $this->check->rows($this->record, $this->file);
		$movements = $this->check->movementsFollowed($this->record);
		$locations = $movements ? $this->check->locations() : [];
		$rel_table = ReturnCheck::linkTable($this->record->tableName());
		$ticked = $this->request->getParameter('back', pArray) ?: [];
		$dates = $this->request->getParameter('date', pArray) ?: [];
		$chosen = $this->request->getParameter('location', pArray) ?: [];
		$states = $this->request->getParameter('state', pArray) ?: [];
		$set_home = (bool)$this->request->getParameter('set_home', pInteger);
		$o_tep = new TimeExpressionParser();
		$done = []; $placed = []; $errors = []; $last_date = '';

		foreach($ticked as $relation_id => $on) {
			$relation_id = (int)$relation_id;
			if (!$on || !isset($rows[$relation_id]) || !is_null($rows[$relation_id]['returned'])) { continue; }		// only objects of this file still away
			$row = $rows[$relation_id];
			$name = trim($row['label'].' ('.$row['idno'].')');
			$date = trim((string)($dates[$relation_id] ?? ''));
			if (!strlen($date) || !$o_tep->parse($date)) { $errors[] = IdC::_t('%1: the date is not understood.', $name); continue; }
			$location_id = (int)($chosen[$relation_id] ?? 0);
			if ($movements && !isset($locations[$location_id])) { $errors[] = IdC::_t('%1: the location is required.', $name); continue; }

			$t_rel = Datamodel::getInstance($rel_table, false);
			if (!$t_rel->load($relation_id)) { continue; }
			$t_rel->replaceAttribute(['locale_id' => $g_ui_locale_id, (string)$this->file['return_element'] => $date], (string)$this->file['return_element']);
			if ((($states[$relation_id] ?? '') === 'check') && !empty($this->file['note_element'])) {
				$note_element = (string)$this->file['note_element'];
				$note = trim((string)$t_rel->get("{$rel_table}.{$note_element}"));
				$t_rel->replaceAttribute(['locale_id' => $g_ui_locale_id, $note_element => trim($note."\n".IdC::_t('To examine on return (%1)', $date))], $note_element);
			}
			$t_rel->update();
			if ($t_rel->numErrors()) { $errors[] = IdC::_t('%1: not saved (%2).', $name, join('; ', $t_rel->getErrors())); continue; }
			$done[] = $row['object_id']; $last_date = $date;

			if ($movements) {
				$t_object = new ca_objects($row['object_id']);
				if ($t_object->getPrimaryKey() && (!method_exists($t_object, 'isSaveable') || $t_object->isSaveable($this->request))) {
					$t_object->addRelationship('ca_storage_locations', $location_id, $this->settings['location_relationship'], $date);
					if ($set_home && $t_object->hasField('home_location_id') && $this->request->user->canDoAction('can_set_home_location_ca_objects')) {
						$t_object->set('home_location_id', $location_id);
						$t_object->update();
					}
					if ($t_object->numErrors()) { $errors[] = IdC::_t('%1: not saved (%2).', $name, join('; ', $t_object->getErrors())); } else { $placed[$row['object_id']] = $location_id; }
				}
			}
		}

		if (!sizeof($done) && !sizeof($errors)) {
			$o_notification->addNotification(IdC::_t('Nothing was ticked.'), __NOTIFICATION_TYPE_INFO__);
			$this->back(); return;
		}
		$messages = [];
		if (sizeof($done)) { $messages[] = IdC::_t('%1 return(s) recorded.', sizeof($done)); }
		if ($movements && sizeof($placed)) {
			// re-read: the shared instance may have been touched while the objects were saved
			$t_file = Datamodel::getInstance($this->record->tableName(), false);
			$t_file->load((int)$this->record->getPrimaryKey());
			if ($label = $this->check->createMovement($t_file, $this->file, $placed, $last_date, $errors)) { $messages[] = IdC::_t('Movement created: %1.', $label); }
		}
		if (sizeof($done) && $this->request->getParameter('reports', pInteger) && $this->chainAvailable()) {
			try {
				$config = recordChainPlugin::loadConfig(__CA_APP_DIR__.'/plugins/recordChain');
				$chains = $config->getAssoc('chains');
				$chain = $chains[(string)$this->file['chain']] ?? null;
				if ((bool)$config->get('enabled') && is_array($chain)) {
					$t_file = Datamodel::getInstance($this->record->tableName(), false);
					$t_file->load((int)$this->record->getPrimaryKey());
					$o_chain = new RecordChain($config);
					$result = $o_chain->run($t_file, $chain, $done);
					if (sizeof($result['created'])) { $messages[] = IdC::_t('%1 condition report(s) prepared.', sizeof($result['created'])); }
					$errors = array_merge($errors, $result['errors']);
				}
			} catch (Throwable $e) {
				$errors[] = $e->getMessage();
			}
		}
		if (sizeof($messages)) { $o_notification->addNotification(join(' ', $messages), __NOTIFICATION_TYPE_INFO__); }
		if (sizeof($errors)) { $o_notification->addNotification(join(' ', $errors), __NOTIFICATION_TYPE_ERROR__); }
		$this->back();
	}
	# -------------------------------------------------------
}
