<?php
/**
 * Rich text of a record edited in a panel. Needs CKEditor 4 (assets/ck, Providence up to 2.0.9): later
 * versions edit rich text in the field itself, and the button of the panel is not shown there.
 * Index  (GET)   the panel
 * Update (POST)  saves the text
 * The element written is the one the configuration gives for the type of the record: never a request parameter.
 */
class EtatDesCollectionsController extends ActionController {
	# -------------------------------------------------------
	protected $settings;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/exemplaires';
		$this->settings = exemplairesPlugin::settings($plugin_path);
		if (!$this->settings['enabled']) { throw new ApplicationException(_t('exemplaires is not enabled'), 404); }
		if (!file_exists(__CA_BASE_DIR__.'/assets/ck/ckeditor.js')) { throw new ApplicationException(_t('The rich text panel needs CKEditor 4, which this version of Providence does not ship'), 404); }
		exemplairesPlugin::loadTranslations($plugin_path);
	}
	# -------------------------------------------------------
	/** The record and the element to edit, or an error text */
	private function _target(bool $for_write) : array {
		$t_object = new ca_objects($this->request->getParameter('id', pInteger));
		if (!$this->request->isLoggedIn() || !$t_object->getPrimaryKey() || !$t_object->isReadable($this->request)) { return [null, null, IdC::_t('Record not found.')]; }
		$element = $this->settings['rich_text_elements'][(string)$t_object->getTypeCode()] ?? null;
		if (!$element || !ca_metadata_elements::getElementID($element)) { return [null, null, IdC::_t('Record not found.')]; }
		if ($for_write && !$t_object->isSaveable($this->request)) { return [null, null, IdC::_t('You may not edit this record.')]; }
		return [$t_object, $element, null];
	}
	# -------------------------------------------------------
	public function Index() {
		[$t_object, $element, $error] = $this->_target(false);
		$this->view->setVar('error', $error);
		$this->view->setVar('t_object', $t_object);
		$this->view->setVar('element', $element);
		return $this->render('etat_des_collections_popup_html.php');
	}
	# -------------------------------------------------------
	public function Update() {
		// Data was sent but $_POST is empty: post_max_size exceeded, or PHP could not buffer the request
		// (temporary directory out of reach). A real error is returned instead of a silent success.
		if (empty($_POST) && ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0)) {
			caLogEvent('ERR', 'exemplaires: empty POST, CONTENT_LENGTH='.(int)$_SERVER['CONTENT_LENGTH'].', post_max_size='.ini_get('post_max_size'), 'EtatDesCollectionsController::Update');
			return $this->_fail(500, IdC::_t('Nothing was received by the server: the content is too large, or the temporary directory of PHP cannot be reached. Contact the administrator.'));
		}
		if ($this->request->getRequestMethod() !== 'POST') { return $this->_fail(405, IdC::_t('Save failed')); }
		[$t_object, $element, $error] = $this->_target(true);
		if ($error) { return $this->_fail(403, $error); }
		$value = (string)$this->request->getParameter('value', pString, null, ['purify' => true]);
		if ((string)$t_object->get('ca_objects.'.$element) !== $value) {
			$t_object->removeAttributes($element);
			if ($value !== '') { $t_object->addAttribute([$element => $value], $element); }
			$t_object->update();
			if ($t_object->numErrors() > 0) { return $this->_fail(500, IdC::_t('Save failed').' : '.join('; ', $t_object->getErrors())); }
		}
		return $this->render('etat_collections_revue_updated_html.php');
	}
	# -------------------------------------------------------
	private function _fail(int $code, string $message) {
		$this->response->setHTTPResponseCode($code, 'Error');
		$this->view->setVar('message', $message);
		return $this->render('etat_collections_revue_updated_html.php');
	}
	# -------------------------------------------------------
}
