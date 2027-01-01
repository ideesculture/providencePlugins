<?php
/** Left column of the screens of the plugin */
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?>
<style>
	.sdSide { padding: 12px 12px 20px 14px; font-size: 12px; color: #333; }
	#leftNav .sdSide h3, .sdSide h3 { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #555; margin: 18px 0 8px 0; padding: 0; border: 0; background: none; text-indent: 0; }
	#leftNav .sdSide h3:first-child, .sdSide h3:first-child { margin-top: 0; }
	.sdSide p { margin: 6px 0; color: #555; line-height: 1.4; }
	.sdSide .sideBig { font-size: 30px; line-height: 1; font-weight: bold; color: #1b6f7a; }
	.sdSide .sideTrack { display: flex; height: 10px; margin: 6px 0; background: #eceff1; border-radius: 5px; overflow: hidden; }
	.sdSide .sideTrack span { display: block; height: 10px; background: #2e7d32; }
	.sdSide ol { margin: 4px 0 0 0; padding-left: 18px; color: #555; line-height: 1.4; } .sdSide ol li { margin-bottom: 5px; }
	.sdSide .sideLate { color: #b3261e; font-weight: bold; }
</style>
<div class="sdSide">
	<h3><?= $e(IdC::_t('How it works')); ?></h3>
	<ol>
		<li><?= $e(IdC::_t('Choose where the records of the set go: an exhibition, then one of its rooms for each record.')); ?></li>
		<li><?= $e(IdC::_t('A record already in place is not linked twice.')); ?></li>
		<li><?= $e(IdC::_t('Links are added, never removed: moving a record to another room leaves its former link, to take off on the record of the room.')); ?></li>
	</ol>
</div>
