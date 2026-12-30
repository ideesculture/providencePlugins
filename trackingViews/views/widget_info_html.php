<?php
/** Left column of the follow-up screens: late rows view by view, next due dates */
$bars = $this->getVar('bars') ?: []; $largest = max(1, (int)$this->getVar('largest'));
$next = $this->getVar('next') ?: []; $legend = $this->getVar('legend') ?: [];
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$late_total = (int)$this->getVar('late_total');
?>
<style>
	.tvSide { padding: 12px 12px 20px 14px; font-size: 12px; color: #333; }
	#leftNav .tvSide h3, .tvSide h3 { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #555; margin: 18px 0 8px 0; padding: 0; border: 0; background: none; text-indent: 0; }
	#leftNav .tvSide h3:first-child, .tvSide h3:first-child { margin-top: 0; }
	.tvSide .tvSideBig { font-size: 30px; line-height: 1; font-weight: bold; color: #b3261e; }
	.tvSide .tvSideBig.tvNone { color: #2e7d32; }
	.tvSide .tvSideBar { margin: 0 0 9px 0; }
	.tvSide .tvSideBar a { color: #222; text-decoration: none; display: flex; justify-content: space-between; gap: 6px; }
	.tvSide .tvSideBar a:hover { text-decoration: underline; }
	.tvSide .tvSideTrack { display: flex; height: 8px; margin-top: 3px; background: #eceff1; border-radius: 4px; overflow: hidden; }
	.tvSide .tvSideTrack span { display: block; height: 8px; }
	.tvSide .tvSideOk { background: #1b6f7a; }
	.tvSide .tvSideLate { background: #b3261e; }
	.tvSide .tvSideKey { color: #666; margin-top: 4px; }
	.tvSide .tvSideKey i { display: inline-block; width: 9px; height: 9px; border-radius: 2px; margin: 0 4px 0 0; vertical-align: middle; }
	.tvSide .tvSideNext { margin: 0 0 8px 0; padding-left: 8px; border-left: 3px solid #1b6f7a; }
	.tvSide .tvSideNext b { display: block; font-weight: normal; color: #666; }
	.tvSide .tvSideNext a { color: #17525b; }
	.tvSide p { margin: 6px 0; color: #555; line-height: 1.4; }
</style>
<div class="tvSide">
	<?php // picture of the plugin, as the other tools of the menu have ?>
	<img class="sideIcon" src="<?= __CA_URL_ROOT__; ?>/app/plugins/trackingViews/assets/img/icon.png" alt="" style="display: block; width: 70%; max-width: 180px; height: auto; margin: 4px auto 16px auto;"/>
	<h3><?= $e(IdC::_t('Late today')); ?></h3>
	<div class="tvSideBig<?= $late_total ? '' : ' tvNone'; ?>"><?= $late_total; ?></div>
	<p><?= $e($late_total ? IdC::_t('row(s) past their due date, all views together.') : IdC::_t('Nothing is past its due date.')); ?></p>

	<h3><?= $e(IdC::_t('View by view')); ?></h3>
<?php foreach($bars as $code => $bar) { $ok = $bar['rows'] - $bar['late']; ?>
	<div class="tvSideBar">
		<a href="<?= $e(caNavUrl($this->request, 'trackingViews', 'Views', 'Show', ['view' => $code])); ?>"><span><?= $e($bar['label']); ?></span><span><?= (int)$bar['rows']; ?></span></a>
		<div class="tvSideTrack" title="<?= $e(IdC::_t('%1 on time, %2 late', $ok, $bar['late'])); ?>"><span class="tvSideOk" style="width:<?= round($ok * 100 / $largest, 1); ?>%"></span><span class="tvSideLate" style="width:<?= round($bar['late'] * 100 / $largest, 1); ?>%"></span></div>
	</div>
<?php } ?>
	<div class="tvSideKey"><i class="tvSideOk"></i><?= $e(IdC::_t('on time')); ?> &nbsp; <i class="tvSideLate"></i><?= $e(IdC::_t('late')); ?></div>

	<h3><?= $e(IdC::_t('In the next 30 days')); ?></h3>
<?php if (!sizeof($next)) { ?><p><?= $e(IdC::_t('Nothing is due in this period.')); ?></p><?php } ?>
<?php foreach($next as $item) { ?>
	<div class="tvSideNext" style="border-left-color:#<?= $e($item['color']); ?>">
		<b><?= $e(caGetLocalizedDate($item['due'], ['dateFormat' => 'delimited', 'timeOmit' => true])); ?> · <?= $e($legend[$item['view']]['label'] ?? ''); ?></b>
		<a href="<?= ($item['table'] && $item['id']) ? $e(caEditorUrl($this->request, $item['table'], $item['id'])) : '#'; ?>"><?= $e($item['text']); ?></a>
	</div>
<?php } ?>
<?php if ((int)$this->getVar('next_total') > sizeof($next)) { ?>
	<p><a href="<?= $e(caNavUrl($this->request, 'trackingViews', 'Views', 'Calendar', ['mode' => 'list'])); ?>"><?= $e(IdC::_t('All %1 due dates', (int)$this->getVar('next_total'))); ?> ›</a></p>
<?php } ?>

	<h3><?= $e(IdC::_t('How to read it')); ?></h3>
	<p><?= $e(IdC::_t('A view is a question asked every day. A row is late when its due date is past. Late rows of some views also arrive in the notification inbox of the dashboard.')); ?></p>
</div>
