<?php
/**
 * Index (GET)   every view with its count
 * Show (GET)    one view as a table
 * Calendar (GET) the due dates of every view, month by month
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
			$views[$code] = ['label' => (string)($view['label'] ?? $code), 'comment' => (string)($view['comment'] ?? '').($this->engine->needsPerson((string)$code) ? ' '.IdC::_t('No person is attached to your user account: nothing can be listed for you.') : '')] + $this->engine->count((string)$code);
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
		$this->view->setVar('needs_person', $this->engine->needsPerson($code));
		$this->render('show_html.php');
	}
	# -------------------------------------------------------
	public function Calendar() {
		$month = (string)$this->request->getParameter('month', pString);
		if (!preg_match('/^(\d{4})-(\d{2})$/', $month, $m) || !checkdate((int)$m[2], 1, (int)$m[1])) { $m = [null, date('Y'), date('m')]; }
		$from = mktime(0, 0, 0, (int)$m[2], 1, (int)$m[1]);
		$to = mktime(0, 0, 0, (int)$m[2] + 1, 1, (int)$m[1]);
		$days = []; $legend = []; $n = 0;
		foreach($this->engine->views() as $code => $view) {
			// a view that only repeats the late rows of another one would show every date twice
			if (!is_array($view) || !is_array($view['due'] ?? null) || !empty($view['late_only']) || (isset($view['calendar']) && !$view['calendar'])) { continue; }
			$table = $this->engine->table((string)$code, null, $from, $to);
			$color = ['1b6f7a', 'ef6c00', '5c6bc0', '2e7d32', 'ad1457', '6d4c41'][$n++ % 6];
			$legend[$code] = ['label' => (string)($view['label'] ?? $code), 'color' => $color, 'count' => $table ? sizeof($table['lines']) : 0];
			foreach(($table['lines'] ?? []) as $line) {
				$days[(int)date('j', $line['due'])][] = ['text' => (string)($line['cells'][0] ?? ''), 'view' => (string)$code, 'color' => $color, 'late' => $line['late'], 'table' => $line['related_table'] ?: $line['table'], 'id' => $line['related_id'] ?: $line['id']];
			}
		}
		$this->view->setVar('from', $from);
		$this->view->setVar('days', $days);
		$this->view->setVar('legend', $legend);
		$this->view->setVar('previous', date('Y-m', mktime(0, 0, 0, (int)$m[2] - 1, 1, (int)$m[1])));
		$this->view->setVar('next', date('Y-m', $to));
		$this->render('calendar_html.php');
	}
	# -------------------------------------------------------
	/** A cell a spreadsheet would read as a formula (it starts with = + - @) is written as text */
	private static function csvCell($value) {
		return (is_string($value) && !is_numeric($value) && preg_match('/^[=+\\-@\t\r]/', $value)) ? "'".$value : $value;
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
			fputcsv($out, array_map([self::class, 'csvCell'], $cells), ';');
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
