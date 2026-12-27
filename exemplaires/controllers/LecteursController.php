<?php
/**
 * Readers of the library (Tools > Library > Readers)
 *   Index (GET)   list, with a search on card number, name or e-mail
 *   Edit (GET)    form of a reader (id) or of a new one
 *   Save (POST)   creates or changes a reader
 *   Remove (POST) removes a reader who has nothing out
 */
class LecteursController extends ActionController {
	# -------------------------------------------------------
	const ROWS = 100;
	protected $settings;
	/** @var Readers */
	protected $readers;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/exemplaires';
		$this->settings = exemplairesPlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('exemplaires is not enabled'), 404); }
		exemplairesPlugin::loadTranslations($plugin_path);
		require_once($plugin_path.'/lib/Readers.php');
		$this->readers = new Readers($this->settings);
	}
	# -------------------------------------------------------
	/** False when the user lacks the right: the usual "access denied" screen is shown, the action stops there */
	private function allowed(bool $post=false) : bool {
		if (!$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_manage_readers')) {
			$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
			return false;
		}
		if ($post && ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !caValidateCSRFToken($this->request))) { throw new ApplicationException(_t('Access denied'), 403); }
		$this->readers->ensureTable();
		MetaTagManager::addLink('stylesheet', __CA_URL_ROOT__.'/app/plugins/exemplaires/assets/css/exemplaires.css', 'text/css');
		return true;
	}
	# -------------------------------------------------------
	public function Index() {
		if (!$this->allowed()) { return; }
		$q = trim((string)$this->request->getParameter('q', pString)); $page = max(1, (int)$this->request->getParameter('page', pInteger));
		$found = $this->readers->rows($q, self::ROWS, ($page - 1) * self::ROWS);
		$this->view->setVar('rows', $found['rows']);
		$this->view->setVar('total', $found['total']);
		$this->view->setVar('q', $q); $this->view->setVar('page', $page); $this->view->setVar('per_page', self::ROWS);
		$this->view->setVar('categories', $this->readers->categories());
		return $this->render('lecteurs_index_html.php');
	}
	# -------------------------------------------------------
	public function Edit() {
		if (!$this->allowed()) { return; }
		$id = (int)$this->request->getParameter('id', pInteger);
		if ($id && !($reader = $this->readers->get($id))) { $this->notification->addNotification(IdC::_t('This reader does not exist.'), __NOTIFICATION_TYPE_ERROR__); $this->response->setRedirect(caNavUrl($this->request, 'exemplaires', 'Lecteurs', 'Index')); return; }
		$this->form($id, $id ? ['card' => $reader['user_name'], 'lname' => $reader['lname'], 'fname' => $reader['fname'], 'email' => preg_match('/@lecteur\.invalid$/', (string)$reader['email']) ? '' : $reader['email'],
			'category' => $reader['category'], 'registered_on' => $reader['registered_on'], 'subscribed_until' => $reader['subscribed_until'], 'blocked' => (int)$reader['blocked'], 'block_reason' => $reader['block_reason'], 'note' => $reader['note']] : ['card' => $this->readers->nextCardNumber(), 'registered_on' => date('Y-m-d')], []);
	}
	# -------------------------------------------------------
	private function form(int $id, array $values, array $errors) {
		$this->view->setVar('id', $id); $this->view->setVar('values', $values); $this->view->setVar('errors', $errors);
		$this->view->setVar('categories', $this->readers->categories());
		$this->view->setVar('warnings', $id ? $this->readers->warnings($id) : []);
		$this->view->setVar('loans_out', $id ? (int)($this->readers->get($id)['loans_out'] ?? 0) : 0);
		return $this->render('lecteurs_edit_html.php');
	}
	# -------------------------------------------------------
	public function Save() {
		if (!$this->allowed(true)) { return; }
		$id = (int)$this->request->getParameter('id', pInteger);
		$values = [];
		foreach(['card', 'lname', 'fname', 'email', 'category', 'registered_on', 'subscribed_until', 'block_reason', 'note'] as $key) { $values[$key] = (string)$this->request->getParameter($key, pString); }
		$values['blocked'] = (int)$this->request->getParameter('blocked', pInteger);
		[$saved_id, $errors] = $this->readers->save($id, $values);
		if (!$saved_id) { $this->notification->addNotification(IdC::_t('The reader was not saved: see the fields in red.'), __NOTIFICATION_TYPE_ERROR__); return $this->form($id, $values, $errors); }
		$this->notification->addNotification($id ? IdC::_t('Reader saved.') : IdC::_t('Reader registered, card number %1.', (string)$this->readers->get($saved_id)['user_name']), __NOTIFICATION_TYPE_INFO__);
		$this->response->setRedirect(caNavUrl($this->request, 'exemplaires', 'Lecteurs', 'Edit', ['id' => $saved_id]));
	}
	# -------------------------------------------------------
	public function Remove() {
		if (!$this->allowed(true)) { return; }
		$id = (int)$this->request->getParameter('id', pInteger);
		$error = $this->readers->remove($id);
		if ($error !== '') { $this->notification->addNotification($error, __NOTIFICATION_TYPE_ERROR__); $this->response->setRedirect(caNavUrl($this->request, 'exemplaires', 'Lecteurs', 'Edit', ['id' => $id])); return; }
		$this->notification->addNotification(IdC::_t('Reader removed. His past loans are kept, without his name.'), __NOTIFICATION_TYPE_INFO__);
		$this->response->setRedirect(caNavUrl($this->request, 'exemplaires', 'Lecteurs', 'Index'));
	}
	# -------------------------------------------------------
	/** Left column of the screen: the picture of the plugin */
	public function Info($pa_parameters) {
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
}
