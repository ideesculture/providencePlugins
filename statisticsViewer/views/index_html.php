<?php
/** Home of the statistics: every universe with its groups of reports */
$universes = $this->getVar('universes');
$client_reports = $this->getVar('client_reports');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?>
<style><?= file_get_contents(__DIR__.'/statisticsViewer.css'); ?></style>
<div class="svPage">
	<h1><?= $e(IdC::_t('Statistics')); ?></h1>
	<p class="svIntro"><?= $e(IdC::_t('Ready-made reports on the content of the database. Each one is a table, with a chart and a CSV export.')); ?></p>
<?php if (!sizeof($universes) && !sizeof($client_reports)) { ?>
	<p class="svNote"><?= $e(IdC::_t('No report is declared.')); ?></p>
<?php } ?>
<?php foreach($universes as $code => $universe) { ?>
	<h2 id="sv_<?= $e($code); ?>"><?= $e($universe['title']); ?></h2>
<?php 	if ($universe['error']) { ?>
	<div class="svError"><?= $e(IdC::_t('This file could not be read.')); ?> (<?= $e($code); ?>.xml)</div>
<?php 	} ?>
<?php 	foreach($universe['groups'] as $group) { ?>
<?php 		if ($group['title'] !== '') { ?><h3><?= $e($group['title']); ?></h3><?php } ?>
	<div class="svTiles">
<?php 		foreach($group['reports'] as $id => $report) { ?>
		<a class="svTile" href="<?= $e(caNavUrl($this->request, 'statisticsViewer', 'Statistics', 'Show', ['universe' => $code, 'id' => $id])); ?>">
			<span class="svTileTitle"><?= $e($report['title']); ?></span>
			<span class="svTileComment"><?= $e($report['comment']); ?></span>
		</a>
<?php 		} ?>
	</div>
<?php 	} ?>
<?php } ?>
<?php if (sizeof($client_reports)) { ?>
	<h2><?= $e(IdC::_t('Other reports')); ?></h2>
	<div class="svTiles">
<?php 	foreach($client_reports as $label => $url) { ?>
		<a class="svTile" href="<?= $e($url); ?>"><span class="svTileTitle"><?= $e($label); ?></span></a>
<?php 	} ?>
	</div>
<?php } ?>
</div>
