<?php
/**
 * Index (GET)  every universe with its reports
 * Show (GET)   one report: its parameters, a chart and a table
 * Csv (GET)    one report as a CSV file
 * Info         left column of these screens
 */
class StatisticsController extends ActionController {
	# -------------------------------------------------------
	/** @var StatisticsViewerConfig */
	protected $config;
	/** @var StatisticsViewerCatalog */
	protected $catalog;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/statisticsViewer';
		$this->config = StatisticsViewerConfig::instance($plugin_path);
		if (!$this->config->enabled()) { throw new ApplicationException(_t('statisticsViewer is not enabled'), 404); }
		if (!$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_use_statistics_viewer_plugin')) { throw new ApplicationException(_t('Access denied'), 403); }
		statisticsViewerPlugin::loadTranslations($plugin_path);
		$this->catalog = new StatisticsViewerCatalog($this->config->reportFolders(), $this->config->getList('universes'));
	}
	# -------------------------------------------------------
	/** Reports written in PHP for one site, listed by the configuration: [label => "Controller/Action"] */
	private function clientReports() : array {
		$reports = [];
		foreach($this->config->getAssoc('client_reports') as $label => $target) {
			if (preg_match('!^([A-Za-z0-9]+)/([A-Za-z0-9]+)$!', (string)$target, $m)) { $reports[(string)$label] = caNavUrl($this->request, 'statisticsViewer', $m[1], $m[2]); }
		}
		return $reports;
	}
	# -------------------------------------------------------
	public function Index() {
		$this->view->setVar('universes', $this->catalog->universes());
		$this->view->setVar('client_reports', $this->clientReports());
		$this->render('index_html.php');
	}
	# -------------------------------------------------------
	/** The report named by the request, run with the parameters of the request */
	private function runReport() : ?array {
		$report = $this->catalog->report((string)$this->request->getParameter('universe', pString), (string)$this->request->getParameter('id', pString));
		if (!$report) { return null; }
		$query = new StatisticsViewerQuery($report, (int)($this->config->get('max_rows') ?: 5000));
		foreach($report['parameters'] as $name => $parameter) {
			$query->setParameter($name, $this->request->getParameter('p_'.$name, pString));
		}
		return ['report' => $report, 'values' => $query->parameterValues(), 'result' => $query->run(), 'error' => $query->error()];
	}
	# -------------------------------------------------------
	public function Show() {
		if (!($run = $this->runReport())) {
			$this->notification->addNotification(IdC::_t('This report does not exist.'), __NOTIFICATION_TYPE_ERROR__);
			$this->response->setRedirect(caNavUrl($this->request, 'statisticsViewer', 'Statistics', 'Index'));
			return;
		}
		$chart = $run['report']['chart'] ?: (string)($this->config->get('default_chart_type') ?: 'column');
		$this->view->setVar('run', $run);
		$this->view->setVar('chart', in_array($chart, StatisticsViewerCatalog::CHART_TYPES, true) ? $chart : 'column');
		$this->render('show_html.php');
	}
	# -------------------------------------------------------
	public function Csv() {
		$run = $this->runReport();
		if (!$run || !$run['result']) { throw new ApplicationException(IdC::_t('This report does not exist.'), 404); }
		$name = preg_replace('![^A-Za-z0-9_\-]+!', '_', $run['report']['universe'].'_'.$run['report']['id']).'_'.date('Y-m-d').'.csv';
		$separator = (string)($this->config->get('csv_separator') ?: ';');
		$out = fopen('php://temp', 'r+');
		fputcsv($out, $run['result']['columns'], $separator, '"', '');
		foreach($run['result']['rows'] as $line) {
			// a cell that a spreadsheet would read as a formula is neutralised
			fputcsv($out, array_map(fn($v) => (is_string($v) && preg_match('!^[=+\-@\t\r]!', $v) && !is_numeric($v)) ? "'".$v : $v, $line), $separator, '"', '');
		}
		rewind($out);
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="'.$name.'"');
		print "\xEF\xBB\xBF".stream_get_contents($out);
		fclose($out);
		exit;
	}
	# -------------------------------------------------------
	/**
	 * Addresses of the former menu entries: a menu kept in the cache of a session still points
	 * to them. They lead to the home page.
	 */
	public function NbFichesCataloguees() { $this->response->setRedirect(caNavUrl($this->request, 'statisticsViewer', 'Statistics', 'Index')); }
	public function NbContributions() { $this->response->setRedirect(caNavUrl($this->request, 'statisticsViewer', 'Statistics', 'Index')); }
	# -------------------------------------------------------
	public function Info($pa_parameters) {
		$this->view->setVar('universes', $this->catalog->universes());
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
}
