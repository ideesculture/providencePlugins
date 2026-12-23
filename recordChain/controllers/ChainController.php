<?php
/**
 * Run (POST) creates the missing records of one chain from one origin record, then returns to the origin.
 *   chain  code of the chain in the configuration
 *   table  table of the origin record
 *   id     primary key of the origin record
 */
class ChainController extends ActionController {
	# -------------------------------------------------------
	// State-changing action: POST with the session security token only (idc_hosting CA-19)
	const POST_ONLY_ACTIONS = ['Run'];
	/** @var Configuration */
	protected $config;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$this->config = recordChainPlugin::loadConfig(__CA_APP_DIR__.'/plugins/recordChain');
		if (!$this->config->get('enabled')) { throw new ApplicationException(_t('recordChain is not enabled'), 404); }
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
	public function Run() {
		$this->requirePost();
		$table = (string)$this->request->getParameter('table', pString);
		$id = (int)$this->request->getParameter('id', pInteger);
		$code = (string)$this->request->getParameter('chain', pString);

		// A fresh instance: the one shared through the data model is reloaded by the core while records of the
		// same table are created and linked, and the origin would silently become another record
		$t_origin = preg_match('/^ca_[a-z_]+$/', $table) ? Datamodel::getInstance($table, false) : null;
		if (!$t_origin || !$t_origin->load($id) || !$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_use_record_chains')
			|| (method_exists($t_origin, 'isSaveable') && !$t_origin->isSaveable($this->request))) {
			throw new ApplicationException(_t('Access denied'), 403);
		}
		$o_chain = new RecordChain($this->config);
		$chains = $o_chain->chainsFor($t_origin, $this->request->user);
		if (!isset($chains[$code])) { throw new ApplicationException(_t('Unknown chain'), 404); }

		$result = $o_chain->run($t_origin, $chains[$code]);
		$label = (string)($chains[$code]['label'] ?? $code);
		if (sizeof($result['created'])) {
			$this->notification->addNotification(recordChainPlugin::message($this->config, 'created', $label, sizeof($result['created'])), __NOTIFICATION_TYPE_INFO__);
		} elseif (!sizeof($result['errors'])) {
			$this->notification->addNotification(recordChainPlugin::message($this->config, 'nothing_created', $label), __NOTIFICATION_TYPE_INFO__);
		}
		foreach(array_slice($result['errors'], 0, 5) as $message) {
			$this->notification->addNotification($label.' : '.$message, __NOTIFICATION_TYPE_ERROR__);
		}
		$this->response->setRedirect(caEditorUrl($this->request, $table, $id));
	}
	# -------------------------------------------------------
}
