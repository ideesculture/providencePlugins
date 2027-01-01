<?php
/** Every storage location with its rate */
$e = fn($text) => OccupationView::e($text);
$engine = $this->getVar('engine');
$nodes = $this->getVar('nodes');
$saturated = $this->getVar('saturated');
$settings = $this->getVar('settings');
$last = (int)$this->getVar('last_full_run');
print OccupationView::style();
?>
<div class="ocPage">
	<h1><?= $e(IdC::_t('Occupation of the stores')); ?></h1>
	<p class="ocMuted"><?= $e(IdC::_t('Measures of the containers kept in each storage location and below, against its useful capacity. Linear metres count the thickness of the spines, cubic metres the volume of the containers.')); ?></p>
	<p class="ocMuted"><?= $e($last ? IdC::_t('Last full computation: %1.', date('d/m/Y H:i', $last)) : IdC::_t('The full computation has not run yet.')); ?>
		<?= ((int)$this->getVar('waiting') > 0) ? $e(IdC::_t('%1 storage location(s) are being recomputed.', (int)$this->getVar('waiting'))) : ''; ?></p>
	<p><a class="ocButton" href="<?= $e(caNavUrl($this->request, 'occupation', 'Occupation', 'Forecast')); ?>"><?= $e(IdC::_t('Forecast at a date')); ?></a>
<?php if ($without = sizeof(Occupation::withoutUnit($nodes))) { ?>
		&nbsp; <a href="<?= $e(caNavUrl($this->request, 'occupation', 'Occupation', 'NoUnit')); ?>"><?= $e(IdC::_t('%1 branch(es) of locations without a unit', $without)); ?></a>
<?php } ?>
	</p>
<?php if ($this->getVar('can_recompute')) { ?>
	<?= caFormTag($this->request, 'Recompute', 'ocRecompute', 'occupation/Occupation', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
		<button type="submit" class="ocButton"><?= $e(IdC::_t('Recompute everything now')); ?></button>
	</form>
<?php } ?>

	<h2><?= $e(IdC::_t('Saturated storage locations (%1 % and more)', Occupation::number((float)$settings['alert_threshold']))); ?></h2>
<?php if (!sizeof($saturated)) { ?>
	<p><?= $e(IdC::_t('None.')); ?></p>
<?php } else { ?>
	<ul class="ocTree">
<?php foreach ($saturated as $node) { ?>
		<li><span class="ocRow"><span class="ocName"><a href="#ocLoc<?= (int)$node['id']; ?>"><?= $e(Occupation::path($nodes, $node['id'])); ?></a></span><?= OccupationView::gauge($engine, $node); ?><span class="ocText"><?= OccupationView::text($this->request, $engine, $node); ?></span></span></li>
<?php } ?>
	</ul>
<?php } ?>

<?php if (sizeof($nowhere = (array)$this->getVar('nowhere'))) { ?>
	<h2><?= $e(IdC::_t('Linear metres out of boxes without a storage location (%1)', sizeof($nowhere))); ?></h2>
	<p class="ocMuted"><?= $e(IdC::_t('These records carry linear metres kept out of boxes but no storage location: the metres are counted nowhere.')); ?></p>
	<table>
		<tr><th><?= $e(IdC::_t('Number')); ?></th><th><?= $e(IdC::_t('Name')); ?></th><th><?= $e(IdC::_t('Out of boxes')); ?></th></tr>
<?php foreach ($nowhere as $row) { ?>
		<tr><td><a href="<?= $e(caEditorUrl($this->request, 'ca_objects', (int)$row['object_id'])); ?>"><?= $e($row['idno']); ?></a></td><td><?= $e($row['name']); ?></td><td><?= $e(OccupationView::quantity((float)$row['metres'], 'ml')); ?></td></tr>
<?php } ?>
	</table>
<?php } ?>

	<h2><?= $e(IdC::_t('All storage locations')); ?></h2>
<?php if (!sizeof($top = Occupation::top($nodes))) { ?>
	<p><?= $e(IdC::_t('No storage location.')); ?></p>
<?php } else { ?>
	<ul class="ocTree"><?= OccupationView::branch($this->request, $engine, $nodes, $top); ?></ul>
<?php } ?>
</div>
