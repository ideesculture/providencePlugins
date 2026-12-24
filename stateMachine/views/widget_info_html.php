<?php
/** Left column of the processes screen */
$machines = $this->getVar('machines') ?: []; $o_engine = $this->getVar('engine');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$last_run = $this->getVar('last_run');
?>
<style>
	.smSide { padding: 12px 12px 20px 14px; font-size: 12px; color: #333; }
	#leftNav .smSide h3, .smSide h3 { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #555; margin: 18px 0 8px 0; padding: 0; border: 0; background: none; text-indent: 0; }
	#leftNav .smSide h3:first-child, .smSide h3:first-child { margin-top: 0; }
	.smSide p { margin: 6px 0; color: #555; line-height: 1.4; }
	.smSide .sideBig { font-size: 30px; line-height: 1; font-weight: bold; color: #1b6f7a; }
	.smSide .sideRow { margin: 0 0 10px 0; }
	.smSide .sideRow a { color: #222; text-decoration: none; display: flex; justify-content: space-between; gap: 6px; }
	.smSide .sideRow a:hover { text-decoration: underline; }
	.smSide .sideTrack { display: flex; height: 10px; margin-top: 3px; background: #eceff1; border-radius: 5px; overflow: hidden; }
	.smSide .sideTrack span { display: block; height: 10px; }
	.smSide code { display: block; background: #f1f3f4; border-radius: 3px; padding: 3px 5px; margin: 3px 0 7px 0; font-size: 11px; white-space: pre-wrap; word-break: break-word; color: #17525b; }
	.smSide dl { margin: 0; } .smSide dt { color: #666; margin-top: 6px; } .smSide dd { margin: 0; font-weight: bold; }
</style>
<div class="smSide">
	<?php // picture of the plugin, as the other tools of the menu have ?>
	<img class="sideIcon" src="<?= __CA_URL_ROOT__; ?>/app/plugins/stateMachine/assets/img/icon.png" alt="" style="display: block; width: 70%; max-width: 180px; height: auto; margin: 4px auto 16px auto;"/>
	<h3><?= $e(IdC::_t('Recalculation')); ?></h3>
	<dl>
		<dt><?= $e(IdC::_t('Last pass')); ?></dt><dd><?= $last_run ? $e(caGetLocalizedDate($last_run, ['dateFormat' => 'delimited'])) : '—'; ?></dd>
		<dt><?= $e(IdC::_t('Records waiting')); ?></dt><dd><?= (int)$this->getVar('queue_length'); ?></dd>
	</dl>

	<h3><?= $e(IdC::_t('Where the records stand')); ?></h3>
<?php foreach($machines as $code => $info) {
	$machine = $info['machine']; $total = array_sum($info['counts']);
	$id = 'smTab_'.preg_replace('/[^A-Za-z0-9_]/', '_', (string)$code); ?>
	<div class="sideRow">
		<a href="#<?= $e($id); ?>" onclick="var t = document.getElementById('<?= $e($id); ?>'); if (t) { t.click(); } return false;"><span><?= $e($machine['label']); ?></span><span><?= (int)$total; ?></span></a>
		<div class="sideTrack">
<?php 	foreach($info['counts'] as $state => $count) { if (!$count || !$total) { continue; } ?>
			<span style="width:<?= round($count * 100 / $total, 1); ?>%;background:#<?= $e((string)($machine['states'][$state]['color'] ?? '607D8B')); ?>" title="<?= $e($o_engine->stateLabel($machine, (string)$state).' : '.$count); ?>"></span>
<?php 	} ?>
		</div>
	</div>
<?php } ?>
	<p><?= $e(IdC::_t('Each colour is a step of the process; hover a bar to read it.')); ?></p>

	<h3><?= $e(IdC::_t('How statuses move')); ?></h3>
	<p><?= $e(IdC::_t('A status moves by itself when its conditions are met (a date reached, a report validated), a few minutes after a record is saved. A decision is taken by a button on the record. A status never moves back silently: every change is written in the history of the record, with its reason.')); ?></p>
</div>
