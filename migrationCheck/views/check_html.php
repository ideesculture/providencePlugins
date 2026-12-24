<?php
/** Migration check: the form, and under it the result of the comparison */
$tables = $this->getVar('tables'); $result = $this->getVar('result');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$titles = [
	'found' => IdC::_t('Found in the database'), 'missing' => IdC::_t('In the file, missing from the database'), 'extra' => IdC::_t('In the database, absent from the file'),
	'file_duplicates' => IdC::_t('Duplicates in the file'), 'base_duplicates' => IdC::_t('Duplicates in the database')
];
$selected = $result['table'] ?? (string)array_key_first($tables);
?>
<style>
.mcPage { padding: 10px 20px 40px 20px; }
.mcPage h1 { font-size: 20px; margin: 0 0 6px 0; }
.mcPage h2 { font-size: 15px; margin: 26px 0 6px 0; }
.mcPage .mcMuted { color: #666; font-size: 12px; max-width: 760px; }
.mcPage .mcField { display: flex; gap: 14px; margin: 9px 0; align-items: flex-start; }
.mcPage .mcField > label { width: 150px; flex: none; font-weight: 600; padding-top: 4px; }
.mcPage select, .mcPage input[type=number] { padding: 4px 6px; border: 1px solid #bbb; border-radius: 3px; }
.mcPage .mcChecks label { display: inline-block; margin: 2px 12px 2px 0; }
.mcPage .mcButton { display: inline-block; border: 0; border-radius: 3px; background: #1b6f7a; color: #fff; padding: 8px 14px; font-size: 13px; cursor: pointer; text-decoration: none; }
.mcPage .mcTiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; margin: 12px 0; }
.mcPage .mcTile { border: 1px solid #cfd3d8; border-left: 5px solid #1b6f7a; border-radius: 4px; padding: 10px; }
.mcPage .mcTile b { display: block; font-size: 24px; }
.mcPage .mcTile.mcBad { border-left-color: #b3261e; }
.mcPage .mcTile.mcWarn { border-left-color: #d9a400; }
.mcPage table { width: 100%; border-collapse: collapse; font-size: 13px; }
.mcPage td { border-bottom: 1px solid #e3e3e3; padding: 4px 8px; }
.mcPage .mcHead { display: flex; justify-content: space-between; align-items: baseline; }
</style>
<div class="mcPage">
	<h1><?= $e(IdC::_t('Migration check')); ?></h1>
	<p class="mcMuted"><?= $e(IdC::_t('Compares a list of identifiers taken from the former system (a CSV file, one record per line) with the records of the database. Nothing is changed. Case and spaces are ignored.')); ?></p>
	<?= caFormTag($this->request, 'Run', 'mcRun', 'migrationCheck/Check', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
		<div class="mcField"><label><?= $e(IdC::_t('Kind of record')); ?></label>
			<select name="table" id="mcTable"><?php foreach($tables as $table => $info) { ?><option value="<?= $e($table); ?>"<?= ($table === $selected) ? ' selected' : ''; ?>><?= $e($info['label']); ?></option><?php } ?></select></div>
<?php foreach($tables as $table => $info) { ?>
		<div class="mcFor" data-table="<?= $e($table); ?>" style="<?= ($table === $selected) ? '' : 'display:none'; ?>">
			<div class="mcField"><label><?= $e(IdC::_t('Field compared')); ?></label>
				<select name="field"<?= ($table === $selected) ? '' : ' disabled'; ?>><?php foreach($info['fields'] as $field) { ?><option value="<?= $e($field); ?>"><?= $e($info['field_labels'][$field] ?? $field); ?></option><?php } ?></select></div>
<?php 	if (sizeof($info['types'])) { ?>
			<div class="mcField"><label><?= $e(IdC::_t('Types')); ?></label><div class="mcChecks">
<?php 		foreach($info['types'] as $code => $name) { ?><label><input type="checkbox" name="types[]" value="<?= $e($code); ?>"<?= ($table === $selected) ? '' : ' disabled'; ?><?= in_array($code, $result['types'] ?? [], true) && ($table === $selected) ? ' checked' : ''; ?>/> <?= $e($name); ?></label><?php } ?>
				<div class="mcMuted"><?= $e(IdC::_t('Nothing ticked: every type.')); ?></div></div></div>
<?php 	} ?>
		</div>
<?php } ?>
		<div class="mcField"><label><?= $e(IdC::_t('CSV file')); ?></label><div><input type="file" name="csv" accept=".csv,.txt,text/csv" required/>
			<div class="mcMuted"><?= $e(IdC::_t('%1 MB at most. Separator found by itself (semicolon, comma or tab).', (int)$this->getVar('max_size'))); ?></div></div></div>
		<div class="mcField"><label><?= $e(IdC::_t('Column of the identifier')); ?></label><div><input type="number" name="column" value="1" min="1" max="200" style="width:70px"/>
			<label style="margin-left:14px;font-weight:normal"><input type="checkbox" name="header" value="1" checked/> <?= $e(IdC::_t('The first line holds the column names')); ?></label></div></div>
		<button type="submit" class="mcButton"><?= $e(IdC::_t('Compare')); ?></button>
	</form>
<?php if (is_array($result)) { $max = (int)$this->getVar('max_rows'); $lists = $result['lists']; ?>
	<h2><?= $e(IdC::_t('Result for %1', $result['file_name'])); ?></h2>
	<p class="mcMuted"><?= $e(IdC::_t('%1 distinct identifier(s) in the file, %2 in the database.', (int)$result['file_count'], (int)$result['base_count'])); ?></p>
	<div class="mcTiles">
<?php 	foreach($titles as $code => $title) { $n = sizeof($lists[$code]); ?>
		<div class="mcTile<?= ($n && ($code === 'missing')) ? ' mcBad' : (($n && ($code !== 'found')) ? ' mcWarn' : ''); ?>"><b><?= $n; ?></b><?= $e($title); ?></div>
<?php 	} ?>
	</div>
<?php 	foreach($titles as $code => $title) { if (($code === 'found') || !sizeof($lists[$code])) { continue; } ?>
	<div class="mcHead"><h2><?= $e($title); ?> (<?= sizeof($lists[$code]); ?>)</h2><a href="<?= $e(caNavUrl($this->request, 'migrationCheck', 'Check', 'Csv', ['list' => $code])); ?>"><?= $e(IdC::_t('Export (CSV)')); ?></a></div>
	<table><tbody>
<?php 		foreach(array_slice($lists[$code], 0, $max) as $row) { ?>
		<tr><td><?= $e($row[0]); ?></td><td style="text-align:right"><?php if ($row[1]) { ?><a href="<?= $e(caEditorUrl($this->request, $result['table'], $row[1])); ?>"><?= $e(IdC::_t('Open')); ?></a><?php } ?></td></tr>
<?php 		} ?>
	</tbody></table>
<?php 		if (sizeof($lists[$code]) > $max) { ?><p class="mcMuted"><?= $e(IdC::_t('The first %1 rows are shown; the export holds them all.', $max)); ?></p><?php } ?>
<?php 	} ?>
	<p style="margin-top:14px"><a href="<?= $e(caNavUrl($this->request, 'migrationCheck', 'Check', 'Csv', ['list' => 'found'])); ?>"><?= $e(IdC::_t('Export the identifiers found (CSV)')); ?></a></p>
<?php } ?>
</div>
<script>
document.getElementById('mcTable').addEventListener('change', function() {
	var table = this.value;
	Array.prototype.forEach.call(document.querySelectorAll('.mcFor'), function(block) {
		var on = block.getAttribute('data-table') === table;
		block.style.display = on ? '' : 'none';
		Array.prototype.forEach.call(block.querySelectorAll('select, input'), function(field) { field.disabled = !on; });
	});
});
</script>
