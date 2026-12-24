<?php
/** Left column of the templates screens */
$per_table = $this->getVar('per_table') ?: []; $tables = $this->getVar('tables') ?: [];
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$total = array_sum($per_table); $largest = max(1, sizeof($per_table) ? max($per_table) : 1);
?>
<style>
	.dtSide { padding: 12px 12px 20px 14px; font-size: 12px; color: #333; }
	#leftNav .dtSide h3, .dtSide h3 { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #555; margin: 18px 0 8px 0; padding: 0; border: 0; background: none; text-indent: 0; }
	#leftNav .dtSide h3:first-child, .dtSide h3:first-child { margin-top: 0; }
	.dtSide p { margin: 6px 0; color: #555; line-height: 1.4; }
	.dtSide .sideBig { font-size: 30px; line-height: 1; font-weight: bold; color: #1b6f7a; }
	.dtSide .sideRow { margin: 0 0 10px 0; }
	.dtSide .sideRow a { color: #222; text-decoration: none; display: flex; justify-content: space-between; gap: 6px; }
	.dtSide .sideRow a:hover { text-decoration: underline; }
	.dtSide .sideTrack { display: flex; height: 10px; margin-top: 3px; background: #eceff1; border-radius: 5px; overflow: hidden; }
	.dtSide .sideTrack span { display: block; height: 10px; }
	.dtSide code { display: block; background: #f1f3f4; border-radius: 3px; padding: 3px 5px; margin: 3px 0 7px 0; font-size: 11px; white-space: pre-wrap; word-break: break-word; color: #17525b; }
	.dtSide dl { margin: 0; } .dtSide dt { color: #666; margin-top: 6px; } .dtSide dd { margin: 0; font-weight: bold; }
</style>
<div class="dtSide">
	<?php // picture of the plugin, as the other tools of the menu have ?>
	<img class="sideIcon" src="<?= __CA_URL_ROOT__; ?>/app/plugins/documentTemplates/assets/img/icon.png" alt="" style="display: block; width: 70%; max-width: 180px; height: auto; margin: 4px auto 16px auto;"/>
	<h3><?= $e(IdC::_t('Templates')); ?></h3>
	<div class="sideBig"><?= (int)$total; ?></div>
<?php foreach($per_table as $table => $count) { ?>
	<div class="sideRow">
		<a><span><?= $e($tables[$table] ?? $table); ?></span><span><?= (int)$count; ?></span></a>
		<div class="sideTrack"><span style="width:<?= round($count * 100 / $largest, 1); ?>%;background:#1b6f7a"></span></div>
	</div>
<?php } ?>
<?php if ((int)$this->getVar('jobs')) { ?>
	<p><?= $e(IdC::_t('%1 document(s) of yours produced in the background, listed under My documents.', (int)$this->getVar('jobs'))); ?></p>
<?php } ?>

	<h3><?= $e(IdC::_t('Where the documents come out')); ?></h3>
	<p><?= $e(IdC::_t('On a record, in the left column: the Documents block offers one PDF button and one Word button per template of its type. A field the user may not read stays empty in the document.')); ?></p>

<?php if ($this->getVar('can_edit')) { ?>
	<h3><?= $e(IdC::_t('Writing a field in Word')); ?></h3>
	<p><?= $e(IdC::_t('A field of the record:')); ?></p><code>{{ca_loans.idno}}</code>
	<p><?= $e(IdC::_t('A part repeated for each related record:')); ?></p><code>{{repeat ca_objects sort=ca_objects.idno}}
{{ca_objects.preferred_labels}}
{{/repeat}}</code>
	<p><?= $e(IdC::_t('The picture of the record, the date, the user:')); ?></p><code>{{image medium width=5cm}}
{{today}}  {{user}}</code>
	<p><?= $e(IdC::_t('The visual editor writes these for you; the test of a template lists what it does not recognise.')); ?></p>
<?php } ?>
</div>
