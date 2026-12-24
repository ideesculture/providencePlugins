<?php
/** Left column of the screens of the plugin */
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?>
<style>
	.psSide { padding: 12px 12px 20px 14px; font-size: 12px; color: #333; }
	#leftNav .psSide h3, .psSide h3 { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #555; margin: 18px 0 8px 0; padding: 0; border: 0; background: none; text-indent: 0; }
	#leftNav .psSide h3:first-child, .psSide h3:first-child { margin-top: 0; }
	.psSide p { margin: 6px 0; color: #555; line-height: 1.4; }
	.psSide .sideBig { font-size: 30px; line-height: 1; font-weight: bold; color: #1b6f7a; }
	.psSide .sideTrack { display: flex; height: 10px; margin: 6px 0; background: #eceff1; border-radius: 5px; overflow: hidden; }
	.psSide .sideTrack span { display: block; height: 10px; background: #2e7d32; }
	.psSide ol { margin: 4px 0 0 0; padding-left: 18px; color: #555; line-height: 1.4; } .psSide ol li { margin-bottom: 5px; }
	.psSide .sideLate { color: #b3261e; font-weight: bold; }
</style>
<div class="psSide">
	<?php // picture of the plugin, as the other tools of the menu have ?>
	<img class="sideIcon" src="<?= __CA_URL_ROOT__; ?>/app/plugins/profileSetup/assets/img/icon.png" alt="" style="display: block; width: 70%; max-width: 180px; height: auto; margin: 4px auto 16px auto;"/>
	<h3><?= $e(IdC::_t('How it works')); ?></h3>
	<ol>
		<li><?= $e(IdC::_t('Untick a type this institution does not use: it goes to the bin and leaves every menu, list and search.')); ?></li>
		<li><?= $e(IdC::_t('A type that has records, or types under it, cannot be withdrawn.')); ?></li>
		<li><?= $e(IdC::_t('A withdrawn type comes back from the list under its table, with what was set on it.')); ?></li>
		<li><?= $e(IdC::_t('The second column says whether movements are followed for the records of a type.')); ?></li>
		<li><?= $e(IdC::_t('The fields of a relationship (objects of a loan, people of a loan...) are shown or hidden, and ordered, at the bottom of the screen.')); ?></li>
	</ol>
</div>
