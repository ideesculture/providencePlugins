<?php
/**
 * Move (POST)   saves the order of the widgets of every column of the dashboard of the current user
 *               (the stock Dashboard/moveWidgets action only reads the first two columns)
 */
require_once(__CA_LIB_DIR__.'/DashboardManager.php');

class LayoutController extends ActionController {
	# -------------------------------------------------------
	// State-changing action: POST with the session security token only
	const POST_ONLY_ACTIONS = ['Move'];
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		if (!dashboardColumnsPlugin::settings(__CA_APP_DIR__.'/plugins/dashboardColumns')['enabled']) { throw new ApplicationException(_t('dashboardColumns is not enabled'), 404); }
		if (!$this->request->isLoggedIn()) { throw new ApplicationException(_t('Access denied'), 403); }
	}
	# -------------------------------------------------------
	public function Move() {
		$columns = dashboardColumnsPlugin::settings(__CA_APP_DIR__.'/plugins/dashboardColumns')['columns'];
		$order = [];
		for($column = 1; $column <= $columns; $column++) {
			$order[$column] = array_values(array_filter(explode(';', (string)$this->request->getParameter('sort_column'.$column, pString)), 'strlen'));
		}
		$ok = DashboardManager::load($this->request)->moveWidgets($order);
		$this->response->setContentType('application/json');
		$this->response->addContent(json_encode($ok ? ['status' => 'ok'] : ['status' => 'error', 'errors' => ['Could not save the order of the widgets']]));
	}
	# -------------------------------------------------------
}
