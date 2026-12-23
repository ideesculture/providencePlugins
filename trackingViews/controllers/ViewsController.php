<?php
/**
 * Index (GET)   every view with its count
 * Show (GET)    one view as a table
 * Csv (GET)     one view as a CSV file, every row
 */
class ViewsController extends ActionController {
	# -------------------------------------------------------
	/** @var TrackingViewsConfig */
	protected $config;
	/** @var TrackingViewsEngine */
	protected $engine;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/trackingViews';
		$this->config = TrackingViewsConfig::instance($plugin_path);
		if (!$this->config->enabled()) { throw new ApplicationException(_t('trackingViews is not enabled'), 404); }
		if (!$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_use_tracking_views')) { throw new ApplicationException(_t('Access denied'), 403); }
		trackingViewsPlugin::loadTranslations($plugin_path);
		$this->engine = new TrackingViewsEngine($this->config->views(), $this->request->user);
	}
	# -------------------------------------------------------
	public function Index() {
		$views = [];
		foreach($this->engine->views() as $code => $view) {
			if (!is_array($view)) { continue; }
			$views[$code] = ['label' => (string)($view['label'] ?? $code), 'comment' => (string)($view['comment'] ?? '')] + $this->engine->count((string)$code);
		}
		$this->view->setVar('views', $views);
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	public function Show() {
		$code = (string)$this->request->getParameter('view', pString);
		$views = $this->engine->views();
		$table = isset($views[$code]) ? $this->engine->table($code, (int)($this->config->get('max_rows') ?: 300)) : null;
		if (!$table) {
			$this->notification->addNotification(IdC::_t('This view does not exist or is badly declared.'), __NOTIFICATION_TYPE_ERROR__);
			$this->response->setRedirect(caNavUrl($this->request, 'trackingViews', 'Views', 'Index'));
			return;
		}
		$this->view->setVar('code', $code);
		$this->view->setVar('definition', $views[$code]);
		$this->view->setVar('table', $table);
		$this->render('show_html.php');
	}
	# -------------------------------------------------------
	public function Csv() {
		$code = (string)$this->request->getParameter('view', pString);
		$views = $this->engine->views();
		$table = isset($views[$code]) ? $this->engine->table($code) : null;
		if (!$table) { throw new ApplicationException(_t('Access denied'), 403); }
		$out = fopen('php://temp', 'w+');
		fwrite($out, "\xEF\xBB\xBF");
		$header = $table['columns'];
		if ($table['kind'] === 'group') { $header[] = IdC::_t('Number'); } elseif ($table['has_due']) { $header[] = IdC::_t('Days late'); }
		fputcsv($out, $header, ';');
		foreach($table['lines'] as $line) {
			$cells = $line['cells'];
			if ($table['kind'] === 'group') { $cells[] = $line['count']; } elseif ($table['has_due']) { $cells[] = $line['days'] ?? ''; }
			fputcsv($out, $cells, ';');
		}
		rewind($out);
		$this->response->addHeader('Content-Type', 'text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition', 'attachment; filename="'.preg_replace('/[^a-z0-9_]+/i', '_', $code).'_'.date('Y-m-d').'.csv"');
		$this->response->sendHeaders();
		print stream_get_contents($out);
		exit;
	}
	# -------------------------------------------------------
}
