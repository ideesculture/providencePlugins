<?php
/** One report: parameters, chart, table */
$run = $this->getVar('run');
$report = $run['report'];
$result = $run['result'];
$chart = $this->getVar('chart');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$base = __CA_URL_ROOT__.'/app/plugins/statisticsViewer/assets';
$url_params = ['universe' => $report['universe'], 'id' => $report['id']];
foreach($run['values'] as $name => $value) { $url_params['p_'.$name] = $value; }

$errors = [
	'not_read_only' => IdC::_t('This report is badly declared: its query is not a single reading query.'),
	'unknown_marker' => IdC::_t('This report is badly declared: its query uses a marker that is not declared.'),
	'sql_error' => IdC::_t('The query of this report failed. Its SQL is to be corrected in the report file.')
];
$chart_labels = ['pie' => IdC::_t('Pie'), 'column' => IdC::_t('Columns'), 'bar' => IdC::_t('Bars'), 'line' => IdC::_t('Line'), 'area' => IdC::_t('Area'), 'step' => IdC::_t('Steps'), 'none' => IdC::_t('None')];

// columns of the chart: the first one names the marks, the others are measured
$numeric = [];
$label_index = 0; $value_indexes = [];
if ($result && sizeof($result['columns'])) {
	foreach($result['columns'] as $i => $column) {
		$numeric[$i] = sizeof($result['rows']) > 0;
		foreach($result['rows'] as $line) { if (($line[$i] !== null) && ($line[$i] !== '') && !is_numeric($line[$i])) { $numeric[$i] = false; break; } }
	}
	$wanted = $report['chart_columns'];
	if (sizeof($wanted) >= 2) {
		if (($i = array_search($wanted[0], $result['columns'], true)) !== false) { $label_index = $i; }
		foreach(array_slice($wanted, 1) as $name) { if ((($i = array_search($name, $result['columns'], true)) !== false) && $numeric[$i]) { $value_indexes[] = $i; } }
	}
	if (!sizeof($value_indexes)) { foreach($numeric as $i => $is_numeric) { if ($is_numeric && ($i !== $label_index)) { $value_indexes[] = $i; } } }
}
$has_chart = $result && sizeof($result['rows']) && sizeof($value_indexes);
$data = null;
if ($has_chart) {
	$data = ['labels' => [], 'series' => [], 'type' => $chart, 'other' => IdC::_t('Other'), 'title' => IdC::_t('Chart of the report: %1', $report['title'])];
	foreach($result['rows'] as $line) { $data['labels'][] = (string)$line[$label_index]; }
	foreach($value_indexes as $i) {
		$data['series'][] = ['name' => $result['columns'][$i], 'values' => array_map(fn($line) => is_numeric($line[$i]) ? $line[$i] + 0 : null, $result['rows'])];
	}
}
$format = function($value, bool $is_numeric) use ($e) {
	if ($is_numeric && is_numeric($value)) {
		$decimals = ((float)$value == (int)$value) ? 0 : 2;
		return number_format((float)$value, $decimals, ',', "\u{202F}");
	}
	return $e($value);
};
?>
<style><?= file_get_contents(__DIR__.'/statisticsViewer.css'); ?></style>
<link rel="stylesheet" href="<?= $base; ?>/datatables/dataTables.dataTables.min.css">
<div class="svPage">
	<p class="svCrumb"><a href="<?= $e(caNavUrl($this->request, 'statisticsViewer', 'Statistics', 'Index')); ?>"><?= $e(IdC::_t('Statistics')); ?></a> › <?= $e($report['universe_title']); ?><?= ($report['group_title'] !== '') ? ' › '.$e($report['group_title']) : ''; ?></p>
	<h1><?= $e($report['title']); ?></h1>
<?php if ($report['comment'] !== '') { ?><p class="svComment"><?= $e($report['comment']); ?></p><?php } ?>

	<div class="svBar">
<?php if (sizeof($report['parameters'])) { ?>
		<form method="get" action="<?= $e(caNavUrl($this->request, 'statisticsViewer', 'Statistics', 'Show', ['universe' => $report['universe'], 'id' => $report['id']])); ?>">
<?php 	foreach($report['parameters'] as $name => $parameter) {
			$type = ['year' => 'number', 'integer' => 'number', 'date' => 'date'][$parameter['type']] ?? 'text'; ?>
			<label><?= $e($parameter['label']); ?>
				<input type="<?= $type; ?>" name="p_<?= $e($name); ?>" value="<?= $e($run['values'][$name]); ?>"<?= ($parameter['type'] === 'year') ? ' min="1000" max="9999" step="1"' : ''; ?>/>
			</label>
<?php 	} ?>
			<button type="submit" class="svButton"><?= $e(IdC::_t('Show')); ?></button>
		</form>
<?php } ?>
<?php if ($has_chart) { ?>
		<div class="svSwitch" role="group" aria-label="<?= $e(IdC::_t('Chart')); ?>"><?= $e(IdC::_t('Chart')); ?>
			<div>
<?php 	foreach($chart_labels as $type => $label) { ?>
				<button type="button" data-sv-chart="<?= $type; ?>" aria-pressed="<?= ($type === $chart) ? 'true' : 'false'; ?>"><?= $e($label); ?></button>
<?php 	} ?>
			</div>
		</div>
<?php } ?>
		<span class="svSpacer"></span>
<?php if ($result) { ?>
		<a class="svButton svButtonLight" href="<?= $e(caNavUrl($this->request, 'statisticsViewer', 'Statistics', 'Csv', $url_params)); ?>"><?= $e(IdC::_t('Export (CSV)')); ?></a>
<?php } ?>
	</div>

<?php if (!$result) { ?>
	<div class="svError"><?= $e($errors[$run['error']] ?? $errors['sql_error']); ?></div>
<?php } elseif (!sizeof($result['rows'])) { ?>
	<p class="svNote"><?= $e(IdC::_t('No data for this report.')); ?></p>
<?php } else { ?>
<?php 	if ($has_chart) { ?>
	<div class="svChart" id="svChart"<?= ($chart === 'none') ? ' hidden' : ''; ?>><canvas id="svCanvas" role="img" aria-label="<?= $e($data['title']); ?>"></canvas></div>
	<script type="application/json" id="svData"><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
<?php 	} ?>
<?php 	if ($result['truncated']) { ?><p class="svNote"><?= $e(IdC::_t('Only the first %1 rows are shown.', sizeof($result['rows']))); ?></p><?php } ?>
	<table class="svTable" id="svTable" data-rows="<?= sizeof($result['rows']); ?>">
		<thead><tr>
<?php 	foreach($result['columns'] as $i => $column) { ?>
			<th<?= $numeric[$i] ? ' class="svNum"' : ''; ?>><?= $e($column); ?></th>
<?php 	} ?>
		</tr></thead>
		<tbody>
<?php 	foreach($result['rows'] as $line) { ?>
			<tr><?php foreach($line as $i => $value) { ?><td<?= $numeric[$i] ? ' class="svNum" data-order="'.$e(is_numeric($value) ? $value : '').'"' : ''; ?>><?= $format($value, $numeric[$i]); ?></td><?php } ?></tr>
<?php 	} ?>
		</tbody>
<?php 	if (sizeof($result['totals'])) { ?>
		<tfoot><tr>
<?php 		foreach($result['columns'] as $i => $column) { ?>
			<th<?= $numeric[$i] ? ' class="svNum"' : ''; ?>><?= isset($result['totals'][$column]) ? $format($result['totals'][$column], true) : (($i === 0) ? $e(IdC::_t('Total')) : ''); ?></th>
<?php 		} ?>
		</tr></tfoot>
<?php 	} ?>
	</table>
<?php } ?>
</div>
<script src="<?= $base; ?>/datatables/dataTables.min.js"></script>
<script src="<?= $base; ?>/datatables/options.js"></script>
<script src="<?= $base; ?>/chartjs/chart.umd.min.js"></script>
<script src="<?= $base; ?>/statisticsViewer.js"></script>
