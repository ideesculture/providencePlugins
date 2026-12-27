<?php
/**
 * Guided tour
 *   Index (GET)   the lessons, by group
 *   Jouer (GET)   the player page of a lesson (lecon = its code): a page of its own, around the application
 */
class VisiteController extends ActionController {
	# -------------------------------------------------------
	private $plugin_path;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$this->plugin_path = __CA_APP_DIR__.'/plugins/visiteGuidee';
		if (!visiteGuideePlugin::settings($this->plugin_path)['enabled']) { throw new ApplicationException(_t('visiteGuidee is not enabled'), 404); }
		visiteGuideePlugin::loadTranslations($this->plugin_path);
	}
	# -------------------------------------------------------
	private function allowed() : bool {
		if ($this->request->isLoggedIn() && $this->request->user->canDoAction('can_use_visite_guidee')) { return true; }
		$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
		return false;
	}
	# -------------------------------------------------------
	public function Index() {
		if (!$this->allowed()) { return; }
		$this->view->setVar('lessons', visiteGuideePlugin::lessons($this->plugin_path));
		$this->view->setVar('groups', visiteGuideePlugin::settings($this->plugin_path)['groups']);
		return $this->render('index_html.php');
	}
	# -------------------------------------------------------
	public function Jouer() {
		if (!$this->allowed()) { return; }
		$lessons = visiteGuideePlugin::lessons($this->plugin_path);
		$code = (string)$this->request->getParameter('lecon', pString);
		if (!isset($lessons[$code])) {
			$this->notification->addNotification(IdC::_t('This lesson does not exist.'), __NOTIFICATION_TYPE_ERROR__);
			$this->response->setRedirect(caNavUrl($this->request, 'visiteGuidee', 'Visite', 'Index'));
			return;
		}
		// a page of its own: nothing of the application layout around it
		$this->request->isDownload(true);
		$this->view->setVar('lesson', $lessons[$code]);
		$this->view->setVar('version', (string)max(filemtime($this->plugin_path.'/assets/visite.js'), filemtime($this->plugin_path.'/assets/visite.css')));
		$this->response->addHeader('Content-Type', 'text/html; charset=utf-8', true);
		$this->response->addHeader('Cache-Control', 'no-store', true);
		$this->response->addContent($this->render('lecteur_html.php', true));
	}
	# -------------------------------------------------------
}
