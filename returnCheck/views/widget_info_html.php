<?php
/** Left column of the screens of the plugin */
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$total = (int)$this->getVar('total'); $back = (int)$this->getVar('back'); $late = (int)$this->getVar('late');
?>
<style>
	.rcSide { padding: 12px 12px 20px 14px; font-size: 12px; color: #333; }
	#leftNav .rcSide h3, .rcSide h3 { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #555; margin: 18px 0 8px 0; padding: 0; border: 0; background: none; text-indent: 0; }
	#leftNav .rcSide h3:first-child, .rcSide h3:first-child { margin-top: 0; }
	.rcSide p { margin: 6px 0; color: #555; line-height: 1.4; }
	.rcSide .sideBig { font-size: 30px; line-height: 1; font-weight: bold; color: #1b6f7a; }
	.rcSide .sideTrack { display: flex; height: 10px; margin: 6px 0; background: #eceff1; border-radius: 5px; overflow: hidden; }
	.rcSide .sideTrack span { display: block; height: 10px; background: #2e7d32; }
	.rcSide ol { margin: 4px 0 0 0; padding-left: 18px; color: #555; line-height: 1.4; } .rcSide ol li { margin-bottom: 5px; }
	.rcSide .sideLate { color: #b3261e; font-weight: bold; }
</style>
<div class="rcSide">
	<h3><?= $e(IdC::_t('Returns')); ?></h3>
	<div class="sideBig"><?= $back; ?> / <?= $total; ?></div>
	<div class="sideTrack"><span style="width:<?= $total ? round($back * 100 / $total, 1) : 0; ?>%"></span></div>
	<p><?= $e(IdC::_t('work(s) back out of those of this record.')); ?></p>
<?php if ($late) { ?>	<p class="sideLate"><?= $e(IdC::_t('%1 past the planned return date.', $late)); ?></p>
<?php } ?>
	<h3><?= $e(IdC::_t('How to check returns in')); ?></h3>
	<ol>
		<li><?= $e(IdC::_t('Scan or type the number of an object, then Enter: its line is ticked.')); ?></li>
		<li><?= $e(IdC::_t('Check the date and choose where each object is put away.')); ?></li>
		<li><?= $e(IdC::_t('Validate: the return dates are written, a movement is created, and the return reports are prepared when asked.')); ?></li>
	</ol>
</div>
