<?php
/** Branches of storage locations where no unit is filled in */
$e = fn($text) => OccupationView::e($text);
$rows = $this->getVar('rows');
print OccupationView::style();
?>
<div class="ocPage">
	<p class="ocMuted"><a href="<?= $e(caNavUrl($this->request, 'occupation', 'Occupation', 'Index')); ?>">&larr; <?= $e(IdC::_t('Occupation of the stores')); ?></a></p>
	<h1><?= $e(IdC::_t('Storage locations without a unit (%1)', sizeof($rows))); ?></h1>
	<p class="ocMuted"><?= $e(IdC::_t('No unit is filled in on these locations, nor above them, nor below them: nothing is measured there and they have no forecast. Fill in the unit on the location listed: the locations below inherit it.')); ?></p>
<?php if (!sizeof($rows)) { ?>
	<p><?= $e(IdC::_t('None.')); ?></p>
<?php } else { ?>
	<div class="ocScroll"><table>
		<tr><th><?= $e(IdC::_t('Storage location')); ?></th><th class="ocNumber"><?= $e(IdC::_t('Locations in the branch')); ?></th></tr>
<?php foreach ($rows as $row) { ?>
		<tr><td><a href="<?= $e(caEditorUrl($this->request, 'ca_storage_locations', (int)$row['id'])); ?>"><?= $e($row['path']); ?></a></td><td class="ocNumber"><?= (int)$row['size']; ?></td></tr>
<?php } ?>
	</table></div>
<?php } ?>
</div>
