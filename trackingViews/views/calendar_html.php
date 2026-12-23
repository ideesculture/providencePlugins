<?php
/** Calendar of the follow-up: one month, the due dates of every view on their day */
$from = (int)$this->getVar('from'); $days = $this->getVar('days'); $legend = $this->getVar('legend');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$months = array_combine(range(1, 12), array_map(fn($m) => IdC::_t($m), ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']));
$week = array_map(fn($d) => IdC::_t($d), ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']);
$count = (int)date('t', $from); $offset = ((int)date('N', $from)) - 1;
$today = (date('Y-m') === date('Y-m', $from)) ? (int)date('j') : 0;
$url = fn($month) => caNavUrl($this->request, 'trackingViews', 'Views', 'Calendar', ['month' => $month]);
?>
<style><?= file_get_contents(__DIR__.'/trackingViews.css'); ?></style>
<div class="tvPage">
	<div class="tvCrumb"><a href="<?= $e(caNavUrl($this->request, 'trackingViews', 'Views', 'Index')); ?>">← <?= $e(IdC::_t('Follow-up')); ?></a></div>
	<div class="tvCalHead">
		<a class="tvButton" href="<?= $e($url($this->getVar('previous'))); ?>">‹</a>
		<h1><?= $e(ucfirst($months[(int)date('n', $from)]).' '.date('Y', $from)); ?></h1>
		<a class="tvButton" href="<?= $e($url($this->getVar('next'))); ?>">›</a>
		<a class="tvCalToday" href="<?= $e($url(date('Y-m'))); ?>"><?= $e(IdC::_t('This month')); ?></a>
	</div>
	<div class="tvLegend">
<?php foreach($legend as $code => $item) { ?>
		<a href="<?= $e(caNavUrl($this->request, 'trackingViews', 'Views', 'Show', ['view' => $code])); ?>"><span style="background:#<?= $e($item['color']); ?>"></span><?= $e($item['label']); ?> (<?= (int)$item['count']; ?>)</a>
<?php } ?>
	</div>
	<div class="tvCal">
<?php foreach($week as $name) { ?><div class="tvCalDayName"><?= $e($name); ?></div><?php } ?>
<?php for($i = 0; $i < $offset; $i++) { ?><div class="tvCalCell tvCalOut"></div><?php } ?>
<?php for($day = 1; $day <= $count; $day++) { ?>
		<div class="tvCalCell<?= ($day === $today) ? ' tvCalNow' : ''; ?>">
			<div class="tvCalNum"><?= $day; ?></div>
<?php 	foreach(($days[$day] ?? []) as $item) { ?>
			<a class="tvCalItem<?= $item['late'] ? ' tvCalLate' : ''; ?>" style="border-left-color:#<?= $e($item['color']); ?>" title="<?= $e($legend[$item['view']]['label'].' : '.$item['text']); ?>" href="<?= ($item['table'] && $item['id']) ? $e(caEditorUrl($this->request, $item['table'], $item['id'])) : '#'; ?>"><?= $e($item['text']); ?></a>
<?php 	} ?>
		</div>
<?php } ?>
	</div>
</div>
