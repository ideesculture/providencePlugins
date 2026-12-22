<?php
/**
 * Recompute (POST) recomputes the situation of a slice of the objects and says where to resume.
 * Meant for administrators, after the plugin is switched on or its rules are changed: the periodic
 * task would otherwise take several runs to go through a large collection.
 *
 *   after  id of the last object already processed (0 to start)
 * Returns { ok, processed, changed, errors, next } ; next is 0 once every object has been looked at.
 */
class SituationController extends ActionController {
	# -------------------------------------------------------
	// State-changing action: POST with the session security token only (idc_hosting CA-19)
	const POST_ONLY_ACTIONS = ['Recompute'];
	/** @var Configuration */
	protected $config;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$this->config = objectSituationPlugin::loadConfig(__CA_APP_DIR__.'/plugins/objectSituation');
		if (!$this->config->get('enabled')) { throw new ApplicationException(_t('objectSituation is not enabled'), 404); }
	}
	# -------------------------------------------------------
	public function Recompute() {
		$this->response->setContentType('application/json');
		if (!$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_recompute_object_situations')) {
			$this->response->setHTTPResponseCode(403, 'Forbidden');
			$this->response->addContent(json_encode(['ok' => false, 'errors' => [_t('Access denied')]]));
			return;
		}
		$count = max(1, min(500, (int)$this->config->get('objects_per_periodic_run') ?: 200));
		$o_situation = new ObjectSituation($this->config);
		$result = $o_situation->updateSlice(max(0, (int)$this->request->getParameter('after', pInteger)), $count);
		$this->response->addContent(json_encode(['ok' => true, 'processed' => $result['processed'], 'changed' => $result['changed'], 'errors' => $result['errors'], 'next' => $result['last_id']]));
	}
	# -------------------------------------------------------
}
