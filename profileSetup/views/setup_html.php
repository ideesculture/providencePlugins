<?php
/** Establishment setup: one table per kind of record, one line per type */
$tables = $this->getVar('tables');
$relations = $this->getVar('relations') ?: [];
$reltypes = $this->getVar('reltypes') ?: [];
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
.psPage .psFields td.psGrip { width: 22px; color: #999; cursor: grab; text-align: center; user-select: none; }
.psPage .psFields tr.psHidden td.psName { color: #999; }
.psPage .psFields .psFine { float: right; font-size: 12px; font-weight: normal; text-transform: none; }
.psPage .psFields tr.ui-sortable-helper { background: #eef3f8; display: table; }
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
<?php if (sizeof($relations)) { ?>
		<h1 style="margin-top: 36px;"><?= $e(IdC::_t('Fields of relationships')); ?></h1>
		<p class="psMuted"><?= $e(IdC::_t('Untick the fields this establishment does not fill in on a relationship: they leave the table of linked records. What was typed in them is kept, and a field can be ticked again. Drag a line to change the order. A text field can take a line of its own, over the whole width.')); ?></p>
<?php 	foreach($relations as $table => $info) { ?>
		<div class="psFields">
		<h2><?= $e($info['label']); ?> <a class="psFine" href="<?= $e(caNavUrl($this->request, 'administrate/setup/interface_screen_editor', 'InterfaceScreenEditor', 'Edit', ['screen_id' => (int)$info['screen_id']])); ?>"><?= $e(IdC::_t('Fine tuning')); ?> ›</a></h2>
		<input type="hidden" name="relfields[<?= $e($table); ?>][__shown]" value="1"/>
		<table>
			<thead><tr><th></th><th><?= $e(IdC::_t('Field')); ?></th><th class="psCheck"><?= $e(IdC::_t('Shown')); ?></th><th class="psCheck"><?= $e(IdC::_t('Full width')); ?></th></tr></thead>
			<tbody class="psSortable">
<?php 		foreach($info['fields'] as $code => $field) { ?>
				<tr class="<?= $field['shown'] ? '' : 'psHidden'; ?>">
					<td class="psGrip" title="<?= $e(IdC::_t('Drag to reorder')); ?>">⠿<input type="hidden" name="relfields[<?= $e($table); ?>][order][]" value="<?= $e($code); ?>"/></td>
					<td class="psName"><?= $e($field['label']); ?> <span class="psMuted"><?= $e($code); ?></span></td>
					<td class="psCheck"><input type="checkbox" class="psShown" name="relfields[<?= $e($table); ?>][shown][<?= $e($code); ?>]" value="1"<?= $field['shown'] ? ' checked' : ''; ?>/></td>
					<td class="psCheck"><?php if ($field['can_wide']) { ?><input type="checkbox" name="relfields[<?= $e($table); ?>][wide][<?= $e($code); ?>]" value="1"<?= $field['wide'] ? ' checked' : ''; ?>/><?php } ?></td>
				</tr>
<?php 		} ?>
			</tbody>
		</table>
		</div>
<?php 	} ?>
<?php } ?>
<?php if (sizeof($reltypes)) { ?>
		<h1 style="margin-top: 36px;"><?= $e(IdC::_t('Type of the linked record')); ?></h1>
		<p class="psMuted"><?= $e(IdC::_t('In a table of linked records, the type of each record is written in small print after its title. Untick the tables whose types say too little to be worth showing.')); ?></p>
		<input type="hidden" name="reltypes[__shown]" value="1"/>
		<table>
			<thead><tr><th><?= $e(IdC::_t('Linked records')); ?></th><th><?= $e(IdC::_t('Types')); ?></th><th class="psCheck"><?= $e(IdC::_t('Type shown')); ?></th></tr></thead>
			<tbody>
<?php 	foreach($reltypes as $table => $info) { ?>
				<tr><td style="white-space: nowrap;"><?= $e(mb_strtoupper(mb_substr($info['label'], 0, 1)).mb_substr($info['label'], 1)); ?></td><td class="psMuted"><?= $e(join(', ', array_slice($info['types'], 0, 8)).((sizeof($info['types']) > 8) ? '… ('.sizeof($info['types']).')' : '')); ?></td>
					<td class="psCheck"><input type="checkbox" name="reltypes[<?= $e($table); ?>]" value="1"<?= $info['shown'] ? ' checked' : ''; ?>/></td></tr>
<?php 	} ?>
			</tbody>
		</table>
<?php } ?>
		<div class="psBar"><button type="submit" class="psButton"><?= $e(IdC::_t('Save the setup')); ?></button></div>
	</form>
<?php if (sizeof($modules = ($this->getVar('modules') ?: []))) { ?>
	<h2><?= $e(IdC::_t('Optional modules')); ?></h2>
	<p class="psMuted"><?= $e(IdC::_t('Removing a module deletes its fields, lists, record types and editors from the data model. It is refused while a value, a record or a relationship of the module exists, and it cannot be undone from this screen.')); ?></p>
	<table>
		<thead><tr><th scope="col"><?= $e(IdC::_t('Module')); ?></th><th scope="col"><?= $e(IdC::_t('State')); ?></th><th scope="col"><?= $e(IdC::_t('In use')); ?></th><th scope="col"></th></tr></thead>
		<tbody>
<?php 	foreach($modules as $code => $module) { $state = $module['state']; $used = $state['values'] + $state['records'] + $state['relations']; ?>
		<tr>
			<td><strong><?= $e(IdC::_t($module['label'])); ?></strong><?php if ($module['description'] !== '') { ?><br><span class="psMuted"><?= $e(IdC::_t($module['description'])); ?></span><?php } ?></td>
			<td><?= $e($state['present'] ? IdC::_t('In place (%1 part(s))', (int)$state['present']) : IdC::_t('Removed')); ?></td>
			<td><?= $e($used ? IdC::_t('%1 value(s), %2 record(s), %3 relationship(s)', (int)$state['values'], (int)$state['records'], (int)$state['relations']) : IdC::_t('No')); ?></td>
			<td>
<?php 		if ($state['present'] && !$used) { ?>
				<?= caFormTag($this->request, 'RemoveModule', 'psRemove_'.preg_replace('/[^A-Za-z0-9_]/', '', $code), 'profileSetup/Setup', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
					<input type="hidden" name="module" value="<?= $e($code); ?>">
					<button type="submit" class="psButton psRemoveModule" data-label="<?= $e(IdC::_t($module['label'])); ?>"><?= $e(IdC::_t('Remove the module')); ?></button>
				</form>
<?php 		} elseif ($state['present']) { ?>
				<span class="psMuted"><?= $e(IdC::_t('Empty its fields and delete its records first.')); ?></span>
<?php 		} ?>
			</td>
		</tr>
<?php 	} ?>
		</tbody>
	</table>
	<script type="text/javascript">
	(function() {
		var question = <?= json_encode(IdC::_t('The fields, lists, record types and editors of this module will be deleted from the data model. This cannot be undone from this screen. Remove:')); ?>;
		Array.prototype.forEach.call(document.querySelectorAll('.psRemoveModule'), function(button) {
			button.form.addEventListener('submit', function(ev) { if (!window.confirm(question + ' ' + button.getAttribute('data-label') + ' ?')) { ev.preventDefault(); } });
		});
	})();
	</script>
<?php } ?>
<?php if (sizeof($log = $this->getVar('log'))) { ?>
	<h2><?= $e(IdC::_t('Journal')); ?></h2>
	<table><tbody>
<?php 	foreach($log as $line) { ?>
		<tr><td class="psMuted"><?= $e(date('d/m/Y H:i', (int)$line['date'])); ?></td><td><?= $e($line['user']); ?></td><td><?= $e(['restored' => IdC::_t('restored'), 'module_removed' => IdC::_t('module removed'), 'field_hidden' => IdC::_t('field hidden'), 'field_shown' => IdC::_t('field shown')][$line['action']] ?? IdC::_t('withdrawn')); ?></td><td><?= $e($line['label']); ?> <span class="psMuted"><?= $e($line['code']); ?></span></td></tr>
<?php 	} ?>
	</tbody></table>
<?php } ?>
</div>
<script type="text/javascript">
(function() {
	var form = document.getElementById('psSave');
	if (!form) { return; }
	if (window.jQuery && jQuery.fn.sortable) { jQuery('.psSortable').sortable({ handle: '.psGrip', axis: 'y' }); }
	if (window.jQuery) { jQuery(form).on('change', '.psShown', function() { jQuery(this).closest('tr').toggleClass('psHidden', !this.checked); }); }
	var question = <?= json_encode(IdC::_t('These types will be withdrawn everywhere in the application:')); ?>;
	form.addEventListener('submit', function(ev) {
		var gone = Array.prototype.slice.call(form.querySelectorAll('.psOffered')).filter(function(box) { return !box.checked; }).map(function(box) { return box.getAttribute('data-label'); });
		if (gone.length && !window.confirm(question + "\n\n" + gone.join("\n"))) { ev.preventDefault(); }
	});
})();
</script>
