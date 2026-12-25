<?php
/** Left column of the screens of the plugin: its icon, then the list of reports */
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$reports = $this->getVar('reports');
?>
<style>
	.svSide { padding: 12px 12px 20px 14px; font-size: 12px; color: #333; }
	#leftNav .svSide h3, .svSide h3 { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #555; margin: 18px 0 8px 0; padding: 0; border: 0; background: none; text-indent: 0; }
	.svSide .svReports { margin: 4px 0 0 0; line-height: 1.4; }
	.svSide .svReports div { margin-bottom: 6px; }
	.svSide .svReports a { color: #1b6f7a; text-decoration: none; }
	.svSide .svReports a:hover { text-decoration: underline; }
</style>
<div class="svSide">
	<img class="sideIcon" src="<?= __CA_URL_ROOT__; ?>/app/plugins/statisticsViewer/assets/img/icon.png" alt="" style="display: block; width: 70%; max-width: 180px; height: auto; margin: 4px auto 16px auto;"/>
	<h3><?= $e(_t('Statistiques')); ?></h3>
	<div class="svReports"><?php /* not a list: the left column hides its lists */ ?>
<?php foreach((is_array($reports) ? $reports : []) as $action => $label) { ?>
		<div><a href="<?= $e(caNavUrl($this->request, 'statisticsViewer', 'Statistics', $action)); ?>"><?= $e($label); ?></a></div>
<?php } ?>
	</div>
</div>
