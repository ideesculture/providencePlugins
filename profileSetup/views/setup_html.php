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
	<p class="psMuted"><?= $e(IdC::_t('Untick the record types this establishment does not use: they leave the New and Find menus and the type lists. Nothing is deleted, existing records stay, and a type can be ticked again. The second column says whether movements are offered on the records of a type.')); ?></p>
	<?= caFormTag($this->request, 'Save', 'psSave', 'profileSetup/Setup', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
<?php foreach($tables as $table => $info) { ?>
		<h2><?= $e($info['label']); ?></h2>
		<table>
			<thead><tr><th><?= $e(IdC::_t('Type')); ?></th><th class="psNum"><?= $e(IdC::_t('Records')); ?></th><th class="psCheck"><?= $e(IdC::_t('Offered')); ?></th><?php if ($info['has_movements']) { ?><th class="psCheck"><?= $e(IdC::_t('Movements')); ?></th><?php } ?></tr></thead>
			<tbody>
<?php 	foreach($info['types'] as $code => $type) { ?>
				<tr class="<?= $type['enabled'] ? '' : 'psOff'; ?>">
					<td style="padding-left: <?= 8 + 22 * (int)$type['depth']; ?>px"><?= $e($type['label']); ?> <span class="psMuted"><?= $e($code); ?></span></td>
					<td class="psNum"><?= (int)$type['count'] ?: ''; ?></td>
					<td class="psCheck"><input type="checkbox" name="offered[<?= $e($table); ?>][<?= $e($code); ?>]" value="1"<?= $type['enabled'] ? ' checked' : ''; ?>/></td>
<?php 		if ($info['has_movements']) { ?><td class="psCheck"><input type="checkbox" name="movements[<?= $e($table); ?>][<?= $e($code); ?>]" value="1"<?= $type['movements'] ? ' checked' : ''; ?>/></td><?php } ?>
				</tr>
<?php 	} ?>
			</tbody>
		</table>
<?php } ?>
		<div class="psBar"><button type="submit" class="psButton"><?= $e(IdC::_t('Save the setup')); ?></button></div>
	</form>
</div>
