<?php
/**
 * Index (GET)      the desk: new request, requests to decide, documents to take out, documents in the reading room
 * Register (GET)   consultations given back or refused, newest first
 * Lookup (GET)     documents that can be consulted, as JSON, for the request form
 * Create, Grant, Refuse, Out, GiveBack (POST)   the steps of a consultation
 */
require_once(__CA_APP_DIR__.'/plugins/consultation/lib/Consultation.php');
require_once(__CA_APP_DIR__.'/plugins/consultation/lib/ConsultationView.php');

class ConsultationController extends ActionController {
	# -------------------------------------------------------
	/** @var array */
	protected $settings;
	/** @var Consultation */
	protected $engine;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/consultation';
		$this->settings = consultationPlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('consultation is not enabled'), 404); }
		consultationPlugin::loadTranslations($plugin_path);
		if (!Consultation::installed()) { Consultation::install(); }
		$this->engine = new Consultation($this->settings);
	}
	# -------------------------------------------------------
	private function can(string $what) : bool {
		if (!$this->request->isLoggedIn()) { return false; }
		$manage = $this->request->user->canDoAction('can_manage_consultations');
		return ($what === 'manage') ? $manage : ($manage || $this->request->user->canDoAction('can_view_consultations'));
	}
	# -------------------------------------------------------
	/** False when the user lacks the right: the usual "access denied" screen is shown, the action stops there */
	private function allowed(string $what) : bool {
		if ($this->can($what)) { return true; }
		$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
		return false;
	}
	# -------------------------------------------------------
	/** State-changing action: right to run the reading room, POST with the session security token only */
	private function posting() : bool {
		if (!$this->allowed('manage')) { return false; }
		if ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !caValidateCSRFToken($this->request)) { throw new ApplicationException(_t('Access denied'), 403); }
		return true;
	}
	# -------------------------------------------------------
	private function notify(string $message, bool $error=false) : void {
		(new NotificationManager($this->request))->addNotification($message, $error ? __NOTIFICATION_TYPE_ERROR__ : __NOTIFICATION_TYPE_INFO__);
	}
	# -------------------------------------------------------
	private function toDesk() : void {
		$this->response->setRedirect(caNavUrl($this->request, 'consultation', 'Consultation', 'Index'));
	}
	# -------------------------------------------------------
	/** Adds to each row what the desk shows: alerts, and where to fetch the document */
	private function decorate(array $rows, bool $fetch) : array {
		foreach ($rows as &$row) {
			$row['alerts'] = $this->engine->alerts((int)$row['object_id'], (int)$row['consultation_id']);
			$row['fetch'] = $fetch ? $this->engine->whereToFetch((int)$row['object_id']) : '';
		}
		return $rows;
	}
	# -------------------------------------------------------
	public function Index() {
		if (!$this->allowed('view')) { return; }
		// a copy given back at the lending desk closes its consultation before the lists are read
		$this->engine->syncMirrors();
		$this->view->setVar('requested', $this->decorate($this->engine->rows(['requested']), false));
		$this->view->setVar('granted', $this->decorate($this->engine->rows(['granted'], 200, 0, '', 'decided_on'), true));
		$this->view->setVar('out', $this->decorate($this->engine->rows(['out'], 200, 0, '', 'out_on'), true));
		$this->view->setVar('can_manage', $this->can('manage'));
		$this->view->setVar('engine', $this->engine);
		MetaTagManager::setWindowTitle(IdC::_t('Reading room'));
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	public function Register() {
		if (!$this->allowed('view')) { return; }
		$limit = (int)$this->settings['register_limit'];
		$search = trim((string)$this->request->getParameter('search', pString));
		$total = $this->engine->countRows(['returned', 'refused'], $search);
		$page = max(1, min((int)$this->request->getParameter('page', pInteger) ?: 1, max(1, (int)ceil($total / $limit))));
		$this->view->setVar('rows', $this->engine->rows(['returned', 'refused'], $limit, ($page - 1) * $limit, $search, 'consultation_id', true));
		$this->view->setVar('total', $total);
		$this->view->setVar('page', $page);
		$this->view->setVar('pages', max(1, (int)ceil($total / $limit)));
		$this->view->setVar('search', $search);
		MetaTagManager::setWindowTitle(IdC::_t('Register of the reading room'));
		$this->render('register_html.php');
	}
	# -------------------------------------------------------
	public function Lookup() {
		if (!$this->can('manage')) { throw new ApplicationException(_t('Access denied'), 403); }
		$items = [];
		foreach ($this->engine->findDocuments((string)$this->request->getParameter('term', pString)) as $doc) {
			$t_object = new ca_objects($doc['object_id']);
			if (!$t_object->isReadable($this->request)) { continue; }
			$alerts = array_map(fn($a) => $a['text'], $this->engine->alerts($doc['object_id']));
			$items[] = ['id' => $doc['object_id'], 'label' => trim($doc['idno'].' · '.$doc['name']), 'value' => trim($doc['idno'].' · '.$doc['name']), 'alerts' => join(' · ', $alerts)];
		}
		$this->response->setContentType('application/json');
		$this->response->addContent(json_encode($items));
	}
	# -------------------------------------------------------
	public function Create() {
		if (!$this->posting()) { return; }
		$reader_id = (int)$this->request->getParameter('reader_id', pInteger);
		$object_ids = array_filter(array_map('intval', (array)$this->request->getParameter('object_ids', pArray)));
		$planned = trim((string)$this->request->getParameter('planned_on', pString));
		$planned_on = ($planned !== '' && ($ts = caDateToUnixTimestamp($planned))) ? (int)$ts : null;
		$readable = [];
		foreach ($object_ids as $object_id) {
			$t_object = new ca_objects($object_id);
			if ($t_object->getPrimaryKey() && $t_object->isReadable($this->request)) { $readable[] = $object_id; }
		}
		if (!$reader_id) { $this->notify(IdC::_t('Choose the reader in the list.'), true); $this->toDesk(); return; }
		if (!sizeof($readable)) { $this->notify(IdC::_t('Add at least one document.'), true); $this->toDesk(); return; }
		try {
			$count = $this->engine->create($reader_id, $readable, $planned_on, trim((string)$this->request->getParameter('notes', pString)), (int)$this->request->getUserID());
			$this->notify(IdC::_t('Request recorded for %1 document(s).', $count), !$count);
		} catch (Throwable $e) {
			$this->notify($e->getMessage(), true);
		}
		$this->toDesk();
	}
	# -------------------------------------------------------
	public function Grant() {
		if (!$this->posting()) { return; }
		$done = $this->engine->grant((int)$this->request->getParameter('id', pInteger), (int)$this->request->getUserID());
		$this->notify($done ? IdC::_t('Request granted.') : IdC::_t('This request is no longer waiting.'), !$done);
		$this->toDesk();
	}
	# -------------------------------------------------------
	public function Refuse() {
		if (!$this->posting()) { return; }
		$done = $this->engine->refuse((int)$this->request->getParameter('id', pInteger), (int)$this->request->getUserID(), trim((string)$this->request->getParameter('reason', pString)));
		$this->notify($done ? IdC::_t('Request refused.') : IdC::_t('This request can no longer be refused.'), !$done);
		$this->toDesk();
	}
	# -------------------------------------------------------
	public function Out() {
		if (!$this->posting()) { return; }
		try {
			$this->engine->takeOut((int)$this->request->getParameter('id', pInteger), (int)$this->request->getUserID(), $this->request);
			$this->notify(IdC::_t('Document taken out to the reader.'));
		} catch (Throwable $e) {
			$this->notify(IdC::_t('The document was not taken out: %1', $e->getMessage()), true);
		}
		$this->toDesk();
	}
	# -------------------------------------------------------
	public function GiveBack() {
		if (!$this->posting()) { return; }
		$done = $this->engine->giveBack((int)$this->request->getParameter('id', pInteger), (int)$this->request->getUserID(), $this->request);
		$this->notify($done ? IdC::_t('Document taken back.') : IdC::_t('This document is not in the reading room.'), !$done);
		$this->toDesk();
	}
	# -------------------------------------------------------
	/** Left column of the screens: the counts of the desk */
	public function Info($pa_parameters) {
		if (!$this->can('view')) { return ''; }
		$this->view->setVar('counts', $this->engine->counts());
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
}
