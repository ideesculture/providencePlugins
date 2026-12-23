<?php
/** Establishment setup: one table per kind of record, one line per type */
$tables = $this->getVar('tables');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?>
<style>
.psPage { padding: 10px 20px 40px 20px; }
.psPage h1 { font-size: 20px; margin: 0 0 6px 0; }
.psPage h2 { font-size: 15px; margin: 26px 0 6px 0; text-transform: capitalize; }
.psPage .psMuted { color: #666; font-size: 12px; max-width: 760px; }
.psPage table { width: 100%; border-collapse: collapse; font-size: 13px; }
.psPage th { text-align: left; font-size: 12px; color: #555; border-bottom: 2px solid #ccc; padding: 5px 8px; }
.psPage td { border-bottom: 1px solid #e3e3e3; padding: 5px 8px; }
.psPage .psNum, .psPage .psCheck { text-align: center; width: 110px; }
.psPage tr.psOff td:first-child { color: #999; text-decoration: line-through; }
.psPage .psBar { position: sticky; bottom: 0; background: #fff; padding: 12px 0; border-top: 1px solid #ddd; margin-top: 16px; }
.psPage .psButton { border: 0; border-radius: 3px; background: #1b6f7a; color: #fff; padding: 8px 14px; font-size: 13px; cursor: pointer; }
</style>
<div class="psPage">
	<h1><?= $e(IdC::_t('Establishment setup')); ?></h1>
	<p class="psMuted"><?= $e(IdC::_t('Untick the record types this establishment does not use. A withdrawn type is put in the bin: no menu, list, search or tool shows it any more. A type cannot be withdrawn while records of it exist. It can be restored from the list under each table. The second column says whether movements are followed for the records of a type.')); ?></p>
	<?= caFormTag($this->request, 'Save', 'psSave', 'profileSetup/Setup', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
<?php foreach($tables as $table => $info) { ?>
		<h2><?= $e($info['label']); ?></h2>
<?php 	if (sizeof($info['types'])) { ?>
		<table>
			<thead><tr><th><?= $e(IdC::_t('Type')); ?></th><th class="psNum"><?= $e(IdC::_t('Records')); ?></th><th class="psCheck"><?= $e(IdC::_t('Offered')); ?></th><?php if ($info['has_movements']) { ?><th class="psCheck"><?= $e(IdC::_t('Movements')); ?></th><?php } ?></tr></thead>
			<tbody>
<?php 		foreach($info['types'] as $code => $type) {
				$fixed = $type['group'] ? IdC::_t('heading') : ($type['locked'] ? IdC::_t('base profile') : ($type['count'] ? IdC::_t('has records') : ($type['children'] ? IdC::_t('contains types') : '')));
?>
				<tr>
					<td style="padding-left: <?= 8 + 22 * (int)$type['depth']; ?>px"><?= $type['group'] ? '<strong>'.$e($type['label']).'</strong>' : $e($type['label']); ?> <span class="psMuted"><?= $e($code); ?></span></td>
					<td class="psNum"><?= (int)$type['count'] ?: ''; ?></td>
					<td class="psCheck"><?php if ($fixed !== '') { ?><span class="psMuted"><?= $e($fixed); ?></span><?php } else { ?><input type="hidden" name="offered[<?= $e($table); ?>][__shown][<?= $e($code); ?>]" value="1"/><input type="checkbox" class="psOffered" data-label="<?= $e($type['label']); ?>" name="offered[<?= $e($table); ?>][<?= $e($code); ?>]" value="1" checked/><?php } ?></td>
<?php 			if ($info['has_movements']) { ?><td class="psCheck"><?php if (!$type['group']) { ?><input type="checkbox" name="movements[<?= $e($table); ?>][<?= $e($code); ?>]" value="1"<?= $type['movements'] ? ' checked' : ''; ?>/><?php } ?></td><?php } ?>
				</tr>
<?php 		} ?>
			</tbody>
		</table>
<?php 	} ?>
<?php 	if (sizeof($info['withdrawn'])) { ?>
		<table style="margin-top: 8px;">
			<thead><tr><th><?= $e(IdC::_t('Withdrawn types')); ?></th><th><?= $e(IdC::_t('Withdrawn')); ?></th><th class="psCheck"><?= $e(IdC::_t('Restore')); ?></th></tr></thead>
			<tbody>
<?php 		foreach($info['withdrawn'] as $code => $entry) { ?>
				<tr class="psOff"><td><?= $e($entry['label']); ?> <span class="psMuted"><?= $e($code); ?></span></td><td class="psMuted"><?= $e(date('d/m/Y H:i', (int)$entry['date']).' · '.$entry['user']); ?></td>
					<td class="psCheck"><input type="checkbox" name="restore[<?= $e($table); ?>][<?= $e($code); ?>]" value="1"/></td></tr>
<?php 		} ?>
			</tbody>
		</table>
<?php 	} ?>
<?php } ?>
		<div class="psBar"><button type="submit" class="psButton"><?= $e(IdC::_t('Save the setup')); ?></button></div>
	</form>
<?php if (sizeof($log = $this->getVar('log'))) { ?>
	<h2><?= $e(IdC::_t('Journal')); ?></h2>
	<table><tbody>
<?php 	foreach($log as $line) { ?>
		<tr><td class="psMuted"><?= $e(date('d/m/Y H:i', (int)$line['date'])); ?></td><td><?= $e($line['user']); ?></td><td><?= $e(($line['action'] === 'restored') ? IdC::_t('restored') : IdC::_t('withdrawn')); ?></td><td><?= $e($line['label']); ?> <span class="psMuted"><?= $e($line['code']); ?></span></td></tr>
<?php 	} ?>
	</tbody></table>
<?php } ?>
</div>
<script type="text/javascript">
(function() {
	var form = document.getElementById('psSave');
	if (!form) { return; }
	var question = <?= json_encode(IdC::_t('These types will be withdrawn everywhere in the application:')); ?>;
	form.addEventListener('submit', function(ev) {
		var gone = Array.prototype.slice.call(form.querySelectorAll('.psOffered')).filter(function(box) { return !box.checked; }).map(function(box) { return box.getAttribute('data-label'); });
		if (gone.length && !window.confirm(question + "\n\n" + gone.join("\n"))) { ev.preventDefault(); }
	});
})();
</script>
