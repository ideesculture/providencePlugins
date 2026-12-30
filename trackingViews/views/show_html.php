<?php
/** One follow-up view as a table */
$code = $this->getVar('code');
$definition = $this->getVar('definition');
$table = $this->getVar('table');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$group = ($table['kind'] === 'group');
?>
<style><?= file_get_contents(__DIR__.'/trackingViews.css'); ?></style>
<div class="tvPage">
	<div class="tvCrumb"><a href="<?= $e(caNavUrl($this->request, 'trackingViews', 'Views', 'Index')); ?>">← <?= $e(IdC::_t('Follow-up')); ?></a></div>
	<h1><?= $e($definition['label'] ?? $code); ?> <span class="tvTotal"><?= (int)$table['total']; ?></span></h1>
	<p class="tvMuted"><?= $e($definition['comment'] ?? ''); ?></p>
<?php if ($this->getVar('needs_person')) { ?>
	<p class="tvMuted"><strong><?= $e(IdC::_t('No person is attached to your user account: nothing can be listed for you.')); ?></strong> <?= $e(IdC::_t("An administrator can attach one in your user record.")); ?></p>
<?php } ?>
	<div class="tvBar">
		<a class="tvButton" href="<?= $e(caNavUrl($this->request, 'trackingViews', 'Views', 'Csv', ['view' => $code])); ?>"><?= $e(IdC::_t('Export (CSV)')); ?></a>
<?php if (sizeof($table['lines']) < $table['total']) { ?><span class="tvMuted"><?= $e(IdC::_t('The first %1 rows are shown; the export holds them all.', sizeof($table['lines']))); ?></span><?php } ?>
	</div>
	<table class="tvTable">
		<thead><tr>
<?php foreach($table['columns'] as $label) { ?><th><?= $e($label); ?></th><?php } ?>
<?php if ($group) { ?><th class="tvNum"><?= $e(IdC::_t('Number')); ?></th><?php } elseif ($table['has_due']) { ?><th class="tvNum"><?= $e(IdC::_t('Days late')); ?></th><?php } ?>
			<th></th>
		</tr></thead>
		<tbody>
<?php if (!sizeof($table['lines'])) { ?><tr><td colspan="<?= sizeof($table['columns']) + 2; ?>" class="tvEmpty"><?= $e(IdC::_t('Nothing to follow up here.')); ?></td></tr><?php } ?>
<?php foreach($table['lines'] as $line) { ?>
			<tr class="<?= $line['late'] ? 'tvRowLate' : ''; ?>">
<?php 	foreach($line['cells'] as $cell) { ?><td><?= nl2br($e($cell)); ?></td><?php } ?>
<?php 	if ($group) { ?><td class="tvNum"><b><?= (int)$line['count']; ?></b></td><?php } elseif ($table['has_due']) { ?><td class="tvNum"><?= is_null($line['days']) ? '' : '<b>'.(int)$line['days'].'</b>'; ?></td><?php } ?>
				<td class="tvActions">
<?php 	if ($line['related_table'] && $line['related_id']) { ?><a href="<?= $e(caEditorUrl($this->request, $line['related_table'], $line['related_id'])); ?>"><?= $e(IdC::_t('Linked record')); ?></a><?php } ?>
<?php 	// same "edit" icon as the result lists of the application
		if ($line['table'] && $line['id']) { ?><a class="tvEdit" href="<?= $e(caEditorUrl($this->request, $line['table'], $line['id'])); ?>" title="<?= $e(IdC::_t('Open')); ?>" aria-label="<?= $e(IdC::_t('Open')); ?>"><?= caNavIcon(__CA_NAV_ICON_EDIT__, 2); ?></a><?php } ?>
				</td>
			</tr>
<?php } ?>
		</tbody>
	</table>
</div>
