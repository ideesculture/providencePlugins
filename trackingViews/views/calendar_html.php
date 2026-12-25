<?php
/** Calendar of the follow-up: the due dates of every view, by month, by week, as a list or over a year */
$mode = (string)$this->getVar('mode'); $from = (int)$this->getVar('from'); $to = (int)$this->getVar('to');
$items = $this->getVar('items') ?: []; $legend = $this->getVar('legend') ?: [];
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$months = array_combine(range(1, 12), array_map(fn($m) => IdC::_t($m), ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']));
$week = array_map(fn($d) => IdC::_t($d), ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']);
$url = fn($a_mode, $date) => caNavUrl($this->request, 'trackingViews', 'Views', 'Calendar', ['mode' => $a_mode, 'date' => $date]);
$link = fn($item) => ($item['table'] && $item['id']) ? caEditorUrl($this->request, $item['table'], $item['id']) : '#';
$tip = fn($item) => $legend[$item['view']]['label'].' : '.$item['text'].(strlen($item['more']) ? ' · '.$item['more'] : '').($item['late'] ? ' ('.IdC::_t('late').')' : '');
$day_name = fn($ts) => $week[(int)date('N', $ts) - 1].' '.(int)date('j', $ts).' '.$months[(int)date('n', $ts)];
$closed_days = $this->getVar('closed_days') ?: [];
$by_day = [];
foreach($items as $item) { $by_day[date('Y-m-d', $item['due'])][] = $item; }
$today = date('Y-m-d');
$titles = [
	'month' => ucfirst($months[(int)date('n', $from)]).' '.date('Y', $from),
	'week' => IdC::_t('Week of %1', $day_name($from).' '.date('Y', $from)),
	'list' => IdC::_t('From %1 to %2', (int)date('j', $from).' '.$months[(int)date('n', $from)].' '.date('Y', $from), (int)date('j', $to - 86400).' '.$months[(int)date('n', $to - 86400)].' '.date('Y', $to - 86400)),
	'year' => date('Y', $from)
];
$modes = ['month' => IdC::_t('Month'), 'week' => IdC::_t('Week'), 'list' => IdC::_t('List'), 'year' => IdC::_t('Year')];
// the day the other shapes open on: today when it is in the period shown, its first day otherwise
$pivot = (($today >= date('Y-m-d', $from)) && ($today < date('Y-m-d', $to))) ? $today : date('Y-m-d', $from);
?>
<style><?= file_get_contents(__DIR__.'/trackingViews.css'); ?></style>
<div class="tvPage">
	<div class="tvCrumb"><a href="<?= $e(caNavUrl($this->request, 'trackingViews', 'Views', 'Index')); ?>">← <?= $e(IdC::_t('Follow-up')); ?></a></div>
	<div class="tvCalHead">
		<a class="tvButton" href="<?= $e($url($mode, $this->getVar('previous'))); ?>" aria-label="<?= $e(IdC::_t('Previous period')); ?>">‹</a>
		<h1><?= $e($titles[$mode]); ?></h1>
		<a class="tvButton" href="<?= $e($url($mode, $this->getVar('next'))); ?>" aria-label="<?= $e(IdC::_t('Next period')); ?>">›</a>
		<a class="tvCalToday" href="<?= $e($url($mode, $today)); ?>"><?= $e(IdC::_t('Today')); ?></a>
		<span class="tvCalModes" role="tablist">
<?php foreach($modes as $code => $label) { ?>
			<a role="tab" aria-selected="<?= ($code === $mode) ? 'true' : 'false'; ?>" class="<?= ($code === $mode) ? 'tvOn' : ''; ?>" href="<?= $e($url($code, $pivot)); ?>"><?= $e($label); ?></a>
<?php } ?>
		</span>
	</div>
	<div class="tvLegend">
<?php foreach($legend as $code => $item) { ?>
		<a href="<?= $e(caNavUrl($this->request, 'trackingViews', 'Views', 'Show', ['view' => $code])); ?>"><span style="background:#<?= $e($item['color']); ?>"></span><?= $e($item['label']); ?> (<?= (int)$item['count']; ?>)</a>
<?php } ?>
	</div>
<?php if ($mode === 'month') {
	$count = (int)date('t', $from); $offset = ((int)date('N', $from)) - 1; ?>
	<div class="tvCal">
<?php 	foreach($week as $name) { ?><div class="tvCalDayName"><?= $e($name); ?></div><?php } ?>
<?php 	for($i = 0; $i < $offset; $i++) { ?><div class="tvCalCell tvCalOut"></div><?php } ?>
<?php 	for($day = 1; $day <= $count; $day++) { $key = date('Y-m-', $from).str_pad((string)$day, 2, '0', STR_PAD_LEFT); ?>
		<div class="tvCalCell<?= ($key === $today) ? ' tvCalNow' : ''; ?>">
			<div class="tvCalNum"><?= $day; ?></div>
<?php 		foreach(($by_day[$key] ?? []) as $item) { ?>
			<a class="tvCalItem<?= $item['late'] ? ' tvCalLate' : ''; ?>" style="border-left-color:#<?= $e($item['color']); ?>" title="<?= $e($tip($item)); ?>" href="<?= $e($link($item)); ?>"><?= $e($item['text']); ?></a>
<?php 		} ?>
		</div>
<?php 	} ?>
	</div>
<?php } elseif ($mode === 'week') { ?>
	<div class="tvCal tvCalWeek">
<?php 	for($i = 0; $i < 7; $i++) { $ts = strtotime("+{$i} days", $from); $key = date('Y-m-d', $ts); ?>
		<div class="tvCalCell<?= ($key === $today) ? ' tvCalNow' : ''; ?>">
			<div class="tvCalWeekDay"><?= $e($day_name($ts)); ?></div>
<?php 		foreach(($by_day[$key] ?? []) as $item) { ?>
			<a class="tvCalItem tvCalItemFull<?= $item['late'] ? ' tvCalLate' : ''; ?>" style="border-left-color:#<?= $e($item['color']); ?>" title="<?= $e($tip($item)); ?>" href="<?= $e($link($item)); ?>"><b><?= $e($legend[$item['view']]['label']); ?></b><?= $e($item['text']); ?><?php if (strlen($item['more'])) { ?><small><?= $e($item['more']); ?></small><?php } ?></a>
<?php 		} ?>
		</div>
<?php 	} ?>
	</div>
<?php } elseif ($mode === 'list') { ?>
<?php 	if (!sizeof($items)) { ?><p class="tvEmpty"><?= $e(IdC::_t('Nothing is due in this period.')); ?></p><?php } ?>
	<table class="tvTable tvCalList">
<?php 	foreach($by_day as $key => $day_items) { $ts = strtotime($key); ?>
		<tr class="tvCalListDay<?= ($key === $today) ? ' tvCalNow' : ''; ?>"><th colspan="3"><?= $e($day_name($ts).' '.date('Y', $ts)); ?><?php if ($key < $today) { ?> <span class="tvLate"><?= $e(IdC::_t('late')); ?></span><?php } ?></th></tr>
<?php 		foreach($day_items as $item) { ?>
		<tr<?= $item['late'] ? ' class="tvRowLate"' : ''; ?>>
			<td><span class="tvDot" style="background:#<?= $e($item['color']); ?>"></span><?= $e($legend[$item['view']]['label']); ?></td>
			<td><a href="<?= $e($link($item)); ?>"><?= $e($item['text']); ?></a></td>
			<td><?= $e($item['more']); ?></td>
		</tr>
<?php 		} ?>
<?php 	} ?>
	</table>
<?php } else { ?>
	<div class="tvYear">
		<div class="tvYearRow tvYearHead"><span class="tvYearMonth"></span><?php for($d = 1; $d <= 31; $d++) { ?><span class="tvYearNum"><?= ($d % 5 === 0 || $d === 1) ? $d : ''; ?></span><?php } ?></div>
<?php 	for($mo = 1; $mo <= 12; $mo++) { $count = (int)date('t', mktime(0, 0, 0, $mo, 1, (int)date('Y', $from))); ?>
		<div class="tvYearRow">
			<a class="tvYearMonth" href="<?= $e($url('month', date('Y', $from).'-'.str_pad((string)$mo, 2, '0', STR_PAD_LEFT).'-01')); ?>"><?= $e(ucfirst($months[$mo])); ?></a>
<?php 		for($d = 1; $d <= 31; $d++) {
			if ($d > $count) { ?><span class="tvYearCell tvYearNone"></span><?php continue; }
			$key = date('Y', $from).'-'.str_pad((string)$mo, 2, '0', STR_PAD_LEFT).'-'.str_pad((string)$d, 2, '0', STR_PAD_LEFT);
			$day_items = $by_day[$key] ?? [];
			$weekday = (int)date('N', strtotime($key));
			$weekend = in_array($weekday, $closed_days, true);
			// thin frame around each week, Monday to Sunday: a week cut by the month starts or ends with the month
			$week = ' tvYearWeek'.((($weekday === 1) || ($d === 1)) ? ' tvYearWeekStart' : '').((($weekday === 7) || ($d === $count)) ? ' tvYearWeekEnd' : '');
			if (!sizeof($day_items)) { ?><span class="tvYearCell<?= $week; ?><?= $weekend ? ' tvYearWeekend' : ''; ?><?= ($key === $today) ? ' tvYearNow' : ''; ?>" title="<?= $e($day_name(strtotime($key))); ?>"></span><?php continue; }
			$colors = array_values(array_unique(array_column($day_items, 'color')));
			$late = sizeof(array_filter($day_items, fn($it) => $it['late'])) > 0;
			// one colour per view due that day, side by side in the cell
			$stops = []; foreach($colors as $k => $c) { $stops[] = '#'.$c.' '.round($k * 100 / sizeof($colors)).'% '.round(($k + 1) * 100 / sizeof($colors)).'%'; }
			$title = $day_name(strtotime($key))." :\n".join("\n", array_map($tip, $day_items)); ?>
			<a class="tvYearCell tvYearFull<?= $week; ?><?= $late ? ' tvYearLate' : ''; ?><?= ($key === $today) ? ' tvYearNow' : ''; ?>" style="background:linear-gradient(90deg, <?= $e(join(', ', $stops)); ?>)" title="<?= $e($title); ?>" href="<?= $e($url('week', $key)); ?>"><?= (sizeof($day_items) > 1) ? sizeof($day_items) : ''; ?></a>
<?php 		} ?>
		</div>
<?php 	} ?>
		<p class="tvYearHelp"><?= $e(IdC::_t('One square per day: its colour is the view that has a due date that day, its number how many. A red border marks a late one. Hover a square to read it, click it to open its week.')); ?></p>
	</div>
<?php } ?>
</div>
