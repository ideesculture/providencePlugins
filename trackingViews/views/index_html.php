<?php
/** Follow-up: every view as a tile with its count */
$views = $this->getVar('views');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?>
<style><?= file_get_contents(__DIR__.'/trackingViews.css'); ?></style>
<div class="tvPage">
	<h1><?= $e(IdC::_t('Follow-up')); ?></h1>
	<div class="tvBar"><a class="tvButton" href="<?= $e(caNavUrl($this->request, 'trackingViews', 'Views', 'Calendar')); ?>"><?= $e(IdC::_t('Calendar of due dates')); ?></a></div>
	<div class="tvTiles">
<?php foreach($views as $code => $view) { ?>
		<a class="tvTile<?= $view['late'] ? ' tvTileLate' : ''; ?>" href="<?= $e(caNavUrl($this->request, 'trackingViews', 'Views', 'Show', ['view' => $code])); ?>">
			<span class="tvCount"><?= $view['ok'] ? (int)$view['rows'] : '?'; ?></span>
			<span class="tvLabel"><?= $e($view['label']); ?></span>
			<span class="tvComment"><?= $e($view['comment']); ?></span>
<?php 	if ($view['late']) { ?><span class="tvLate"><?= $e(IdC::_t('%1 late', (int)$view['late'])); ?></span><?php } ?>
<?php 	if (!$view['ok']) { ?><span class="tvLate"><?= $e(IdC::_t('Badly declared')); ?></span><?php } ?>
		</a>
<?php } ?>
	</div>
</div>
