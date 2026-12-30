<?php
/**
 * Index (GET)   every view with its count
 * Show (GET)    one view as a table
 * Calendar (GET) the due dates of every view: by month, by week, as a list or over a year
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
	/** Due dates of the views that have one, over a period: ['items' => [...], 'legend' => [code => [label, color, count]]] */
	private function dueItems(int $from, int $to) : array {
		$items = []; $legend = []; $n = 0;
		foreach($this->engine->views() as $code => $view) {
			// a view that only repeats the late rows of another one would show every date twice
			if (!is_array($view) || !is_array($view['due'] ?? null) || !empty($view['late_only']) || (isset($view['calendar']) && !$view['calendar'])) { continue; }
			$table = $this->engine->table((string)$code, null, $from, $to);
			$color = ['1b6f7a', 'ef6c00', '5c6bc0', '2e7d32', 'ad1457', '6d4c41'][$n++ % 6];
			$legend[$code] = ['label' => (string)($view['label'] ?? $code), 'color' => $color, 'count' => $table ? sizeof($table['lines']) : 0];
			foreach(($table['lines'] ?? []) as $line) {
				$items[] = ['due' => (int)$line['due'], 'text' => (string)($line['cells'][0] ?? ''), 'more' => (string)($line['cells'][1] ?? ''), 'view' => (string)$code, 'color' => $color, 'late' => $line['late'], 'table' => $line['related_table'] ?: $line['table'], 'id' => $line['related_id'] ?: $line['id']];
			}
		}
		usort($items, fn($a, $b) => $a['due'] <=> $b['due']);
		return ['items' => $items, 'legend' => $legend];
	}
	# -------------------------------------------------------
	/**
	 * The calendar, in four shapes: mode = month (default) | week | list | year, around the day "date"
	 * (Y-m-d; the older "month" parameter, Y-m, is still read).
	 */
	public function Calendar() {
		$mode = (string)$this->request->getParameter('mode', pString);
		if (!in_array($mode, ['month', 'week', 'list', 'year'], true)) { $mode = 'month'; }
		$date = (string)$this->request->getParameter('date', pString);
		$month = (string)$this->request->getParameter('month', pString);
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) { $anchor = mktime(0, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]); }
		elseif (preg_match('/^(\d{4})-(\d{2})$/', $month, $m) && checkdate((int)$m[2], 1, (int)$m[1])) { $anchor = mktime(0, 0, 0, (int)$m[2], 1, (int)$m[1]); }
		else { $anchor = mktime(0, 0, 0); }
		[$y, $mo, $d] = [(int)date('Y', $anchor), (int)date('n', $anchor), (int)date('j', $anchor)];
		switch($mode) {
			case 'week':
				$from = mktime(0, 0, 0, $mo, $d - ((int)date('N', $anchor) - 1), $y);
				$to = strtotime('+7 days', $from); $previous = strtotime('-7 days', $from); $next = $to;
				break;
			case 'list':
				// what is coming: three months from the day asked for
				$from = $anchor; $to = mktime(0, 0, 0, $mo + 3, $d, $y);
				$previous = mktime(0, 0, 0, $mo - 3, $d, $y); $next = $to;
				break;
			case 'year':
				$from = mktime(0, 0, 0, 1, 1, $y); $to = mktime(0, 0, 0, 1, 1, $y + 1);
				$previous = mktime(0, 0, 0, 1, 1, $y - 1); $next = $to;
				break;
			default:
				$from = mktime(0, 0, 0, $mo, 1, $y); $to = mktime(0, 0, 0, $mo + 1, 1, $y);
				$previous = mktime(0, 0, 0, $mo - 1, 1, $y); $next = $to;
		}
		$due = $this->dueItems($from, $to);
		$this->view->setVar('mode', $mode);
		// days of the week shown darker in the year view (ISO numbers: 1 = Monday ... 7 = Sunday)
		$this->view->setVar('closed_days', array_values(array_unique(array_filter(array_map('intval', $this->config->getList('calendar_closed_days')), fn($day) => ($day >= 1) && ($day <= 7)))));
		$this->view->setVar('from', $from);
		$this->view->setVar('to', $to);
		$this->view->setVar('items', $due['items']);
		$this->view->setVar('legend', $due['legend']);
		$this->view->setVar('previous', date('Y-m-d', $previous));
		$this->view->setVar('next', date('Y-m-d', $next));
		$this->render('calendar_html.php');
	}
	# -------------------------------------------------------
	/** A cell a spreadsheet would read as a formula (it starts with = + - @) is written as text */
	private static function csvCell($value) {
		return (is_string($value) && !is_numeric($value) && preg_match('/^[=+\\-@\t\r]/', $value)) ? "'".$value : $value;
	}
	# -------------------------------------------------------
	/** Left column: what is late view by view, and what is due in the next thirty days */
	public function Info($pa_parameters) {
		$bars = []; $late_total = 0; $largest = 1;
		foreach($this->engine->views() as $code => $view) {
			if (!is_array($view) || !empty($view['late_only']) || (($view['kind'] ?? '') === 'group')) { continue; }
			$count = $this->engine->count((string)$code);
			if (!$count['ok'] || !$count['rows']) { continue; }
			$bars[$code] = ['label' => (string)($view['label'] ?? $code), 'rows' => (int)$count['rows'], 'late' => (int)$count['late']];
			$late_total += (int)$count['late']; $largest = max($largest, (int)$count['rows']);
		}
		$today = mktime(0, 0, 0);
		$due = $this->dueItems($today, strtotime('+30 days', $today));
		$this->view->setVar('bars', $bars);
		$this->view->setVar('largest', $largest);
		$this->view->setVar('late_total', $late_total);
		$this->view->setVar('next', array_slice($due['items'], 0, 6));
		$this->view->setVar('next_total', sizeof($due['items']));
		$this->view->setVar('legend', $due['legend']);
		return $this->render('widget_info_html.php', true);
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
