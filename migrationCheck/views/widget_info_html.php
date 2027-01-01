<?php
/** Left column of the screens of the plugin */
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?>
<style>
	.mcSide { padding: 12px 12px 20px 14px; font-size: 12px; color: #333; }
	#leftNav .mcSide h3, .mcSide h3 { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #555; margin: 18px 0 8px 0; padding: 0; border: 0; background: none; text-indent: 0; }
	#leftNav .mcSide h3:first-child, .mcSide h3:first-child { margin-top: 0; }
	.mcSide p { margin: 6px 0; color: #555; line-height: 1.4; }
	.mcSide .sideBig { font-size: 30px; line-height: 1; font-weight: bold; color: #1b6f7a; }
	.mcSide .sideTrack { display: flex; height: 10px; margin: 6px 0; background: #eceff1; border-radius: 5px; overflow: hidden; }
	.mcSide .sideTrack span { display: block; height: 10px; background: #2e7d32; }
	.mcSide ol { margin: 4px 0 0 0; padding-left: 18px; color: #555; line-height: 1.4; } .mcSide ol li { margin-bottom: 5px; }
	.mcSide .sideLate { color: #b3261e; font-weight: bold; }
</style>
<div class="mcSide">
	<img class="sideIcon" src="<?= __CA_URL_ROOT__; ?>/app/plugins/migrationCheck/assets/img/icon.png" alt="" style="display: block; width: 70%; max-width: 180px; height: auto; margin: 4px auto 16px auto;"/>
	<h3><?= $e(IdC::_t('How it works')); ?></h3>
	<ol>
		<li><?= $e(IdC::_t('Export the identifiers of the former system as a CSV file, one record per line.')); ?></li>
		<li><?= $e(IdC::_t('Choose the kind of record and the field compared, then send the file.')); ?></li>
		<li><?= $e(IdC::_t('Read the five lists: found, in the file and not in the database, in the database and not in the file, and the duplicates on each side.')); ?></li>
		<li><?= $e(IdC::_t('Nothing is written in the database: the check can be run as often as needed.')); ?></li>
	</ol>
</div>
