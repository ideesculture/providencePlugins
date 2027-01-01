<?php
/** Containers without measure in a location and below */
$e = fn($text) => OccupationView::e($text);
$node = $this->getVar('node');
$rows = $this->getVar('rows');
print OccupationView::style();
?>
<div class="ocPage">
	<div class="ocMuted"><a href="<?= $e(caNavUrl($this->request, 'occupation', 'Occupation', 'Index')); ?>#ocLoc<?= (int)$node['id']; ?>">&larr; <?= $e(IdC::_t('Occupation of the stores')); ?></a></div>
	<h1><?= $e(IdC::_t('Containers without measure')); ?></h1>
	<p><?= $e($this->getVar('path')); ?> — <?= $e(($node['unit'] === 'm3') ? IdC::_t('counted in cubic metres: height, width and depth are needed') : IdC::_t('counted in linear metres: the thickness of the spine is needed')); ?></p>
<?php if (sizeof($rows) < (int)$node['unmeasured']) { ?>
	<p class="ocMuted"><?= $e(IdC::_t('%1 of the %2 container(s) are listed.', sizeof($rows), (int)$node['unmeasured'])); ?></p>
<?php } ?>
<?php if (!sizeof($rows)) { ?>
	<p><?= $e(IdC::_t('None.')); ?></p>
<?php } else { ?>
	<table>
		<tr><th><?= $e(IdC::_t('Number')); ?></th><th><?= $e(IdC::_t('Name')); ?></th><th><?= $e(IdC::_t('Storage location')); ?></th></tr>
<?php foreach ($rows as $row) { ?>
		<tr><td><a href="<?= $e(caEditorUrl($this->request, 'ca_objects', (int)$row['object_id'])); ?>"><?= $e($row['idno']); ?></a></td><td><?= $e($row['name']); ?></td><td><?= $e($row['location']); ?></td></tr>
<?php } ?>
	</table>
<?php } ?>
</div>
