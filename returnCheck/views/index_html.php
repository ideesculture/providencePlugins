<?php
/** Return check of a file: the objects to tick, then one validation */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES);
$record = $this->getVar('record');
$rows = $this->getVar('rows');
$locations = $this->getVar('locations');
$movements = (bool)$this->getVar('movements');
$away = array_filter($rows, fn($row) => is_null($row['returned']));
$back = array_filter($rows, fn($row) => !is_null($row['returned']));
$today = date('Y-m-d');
$location_options = "<option value=''>".$e(IdC::_t('— choose —'))."</option>";
foreach($locations as $location_id => $location) { $location_options .= "<option value='".(int)$location_id."' data-idno='".$e(mb_strtolower($location['idno']))."'>".$e($location['label'])."</option>"; }
?>
<style>
.rcPage { padding: 10px 20px 40px 20px; }
.rcPage h1 { font-size: 20px; margin: 0 0 4px 0; }
.rcPage h2 { font-size: 15px; margin: 28px 0 8px 0; }
.rcPage .rcMuted { color: #666; font-size: 12px; }
.rcPage .rcIntro { color: #444; max-width: 780px; margin: 6px 0; }
.rcPage .rcBar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 12px 0; padding: 10px; background: #f4f4f4; border-radius: 3px; }
.rcPage .rcBar label { font-size: 12px; color: #444; }
.rcPage input[type=text], .rcPage input[type=date], .rcPage select { padding: 5px 6px; border: 1px solid #bbb; border-radius: 3px; font-size: 13px; }
.rcPage select { max-width: 320px; }
.rcPage .rcButton { display: inline-block; border: 0; border-radius: 3px; background: #1b6f7a; color: #fff; padding: 7px 14px; font-size: 13px; cursor: pointer; text-decoration: none; }
.rcPage .rcButton.rcLight { background: #fff; color: #1b6f7a; border: 1px solid #1b6f7a; padding: 5px 10px; font-size: 12px; }
.rcPage table { border-collapse: collapse; width: 100%; }
.rcPage th { text-align: left; font-size: 12px; color: #555; border-bottom: 2px solid #ccc; padding: 6px 8px; }
.rcPage td { border-bottom: 1px solid #e3e3e3; padding: 6px 8px; vertical-align: middle; font-size: 13px; }
.rcPage td:nth-child(2) { min-width: 200px; }
.rcPage tr.rcTicked td { background: #eef7f0; }
.rcPage tr.rcFlash td { background: #fff3c4; }
.rcPage .rcLate { color: #a3261d; font-weight: bold; }
.rcPage input[type=checkbox] { width: 18px; height: 18px; }
.rcPage #rcScanMessage { color: #a3261d; font-size: 12px; }
</style>
<div class="rcPage">
	<div class="rcMuted"><a href="<?= $e($this->getVar('record_url')); ?>">&larr; <?= $e(IdC::_t('Back to the record')); ?></a></div>
	<h1><?= $e(IdC::_t('Return check')); ?> : <?= $e($this->getVar('record_label')); ?></h1>
	<p class="rcIntro"><?= $e(IdC::_t('Tick the objects that came back, then validate once. The return date is written on each object of the file.')); ?>
	<?= $e($movements ? IdC::_t('Movements are followed for this kind of file: the location each object is put back in is required, and a movement is created.') : IdC::_t('Movements are not followed for this kind of file: only the return dates are written.')); ?></p>
<?php if (!sizeof($rows)) { ?>
	<p><?= $e(IdC::_t('No object in this file.')); ?></p>
<?php } ?>
<?php if (sizeof($away)) { ?>
	<?= caFormTag($this->request, 'Apply', 'rcApply', 'returnCheck/Check', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
	<?= caHTMLHiddenInput('table', ['value' => $record->tableName()]).caHTMLHiddenInput('id', ['value' => (int)$record->getPrimaryKey()]); ?>
	<div class="rcBar">
		<input type="text" id="rcScan" size="34" autocomplete="off" placeholder="<?= $e(IdC::_t('Scan or type an object number, then Enter')); ?>"/>
		<span id="rcScanMessage"></span>
<?php 	if ($movements) { ?>
		<span class="rcMuted"><?= $e(IdC::_t('Scanning a location number right after an object sets its location.')); ?></span>
<?php 	} ?>
	</div>
	<div class="rcBar">
		<a href="#" class="rcButton rcLight" id="rcAll"><?= $e(IdC::_t('Tick all')); ?></a>
		<a href="#" class="rcButton rcLight" id="rcNone"><?= $e(IdC::_t('Untick all')); ?></a>
		<label><?= $e(IdC::_t('Date for the ticked objects')); ?> <input type="date" id="rcDateAll" value="<?= $today; ?>"/></label>
<?php 	if ($movements) { ?>
		<label><?= $e(IdC::_t('Location for the ticked objects')); ?> <select id="rcLocationAll"><?= $location_options; ?></select></label>
<?php 	} ?>
		<a href="#" class="rcButton rcLight" id="rcSpread"><?= $e(IdC::_t('Apply')); ?></a>
	</div>
	<table>
		<thead><tr><th><?= $e(IdC::_t('Back')); ?></th><th><?= $e(IdC::_t('Object')); ?></th><th><?= $e(IdC::_t('Expected')); ?></th><th><?= $e(IdC::_t('Return date')); ?></th><?php if ($movements) { ?><th><?= $e(IdC::_t('Put back in')); ?></th><?php } ?><th><?= $e(IdC::_t('Quick state')); ?></th></tr></thead>
		<tbody>
<?php 	foreach($away as $relation_id => $row) { ?>
			<tr class="rcRow" data-idno="<?= $e(mb_strtolower($row['idno'])); ?>">
				<td><input type="checkbox" class="rcTick" name="back[<?= (int)$relation_id; ?>]" value="1"/></td>
				<td><strong><?= $e($row['idno']); ?></strong><br/><?= $e($row['label']); ?></td>
				<td class="<?= $row['late'] ? 'rcLate' : ''; ?>"><?= $e($row['expected']); ?></td>
				<td><input type="date" class="rcDate" name="date[<?= (int)$relation_id; ?>]" value="<?= $today; ?>"/></td>
<?php 		if ($movements) { ?>
				<td><select class="rcLocation" name="location[<?= (int)$relation_id; ?>]"><?= isset($locations[$row['home_location_id']]) ? str_replace("value='".(int)$row['home_location_id']."'", "value='".(int)$row['home_location_id']."' selected='selected'", $location_options) : $location_options; ?></select>
					<?= isset($locations[$row['home_location_id']]) ? "<br/><span class='rcMuted'>".$e(IdC::_t('usual location'))."</span>" : ''; ?></td>
<?php 		} ?>
				<td><select name="state[<?= (int)$relation_id; ?>]"><option value="ok"><?= $e(IdC::_t('Nothing to report')); ?></option><option value="check"><?= $e(IdC::_t('To examine')); ?></option></select></td>
			</tr>
<?php 	} ?>
		</tbody>
	</table>
	<div class="rcBar">
<?php 	if ($movements && $this->request->user->canDoAction('can_set_home_location_ca_objects')) { ?>
		<label><input type="checkbox" name="set_home" value="1"/> <?= $e(IdC::_t('Also make it the usual location of the object')); ?></label>
<?php 	} ?>
<?php 	if ($this->getVar('chain')) { ?>
		<label><input type="checkbox" name="reports" value="1" checked="checked"/> <?= $e(IdC::_t('Prepare the return condition reports of the ticked objects')); ?></label>
<?php 	} ?>
		<button type="submit" class="rcButton"><?= $e(IdC::_t('Validate the returns')); ?></button>
	</div>
	</form>
<?php } ?>
<?php if (sizeof($back)) { ?>
	<h2><?= $e(IdC::_t('Already back')); ?> (<?= sizeof($back); ?>)</h2>
	<table><tbody>
<?php 	foreach($back as $row) { ?>
		<tr><td><strong><?= $e($row['idno']); ?></strong> <?= $e($row['label']); ?></td><td class="rcMuted"><?= $e(IdC::_t('back on %1', $row['returned'])); ?></td></tr>
<?php 	} ?>
	</tbody></table>
<?php } ?>
</div>
<script type="text/javascript">
(function() {
	var page = document.querySelector('.rcPage'), scan = document.getElementById('rcScan');
	if (!page || !scan) { return; }
	var rows = Array.prototype.slice.call(page.querySelectorAll('tr.rcRow')), last = null;
	var unknown = <?= json_encode(IdC::_t('Unknown number: %1')); ?>;
	function mark(row) { row.classList.toggle('rcTicked', row.querySelector('.rcTick').checked); }
	function flash(row) { row.classList.add('rcFlash'); setTimeout(function() { row.classList.remove('rcFlash'); }, 700); }
	rows.forEach(function(row) { row.querySelector('.rcTick').addEventListener('change', function() { mark(row); }); });
	function each(fn) { rows.forEach(function(row) { fn(row); mark(row); }); }
	document.getElementById('rcAll').addEventListener('click', function(ev) { ev.preventDefault(); each(function(row) { row.querySelector('.rcTick').checked = true; }); });
	document.getElementById('rcNone').addEventListener('click', function(ev) { ev.preventDefault(); each(function(row) { row.querySelector('.rcTick').checked = false; }); });
	document.getElementById('rcSpread').addEventListener('click', function(ev) {
		ev.preventDefault();
		var date = document.getElementById('rcDateAll').value, all = document.getElementById('rcLocationAll');
		rows.forEach(function(row) {
			if (!row.querySelector('.rcTick').checked) { return; }
			if (date) { row.querySelector('.rcDate').value = date; }
			if (all && all.value) { row.querySelector('.rcLocation').value = all.value; }
		});
	});
	// Barcode reader: it types the number and sends Enter. An object number ticks its row; a location
	// number read right after sets the location of that row.
	scan.addEventListener('keydown', function(ev) {
		if (ev.key !== 'Enter') { return; }
		ev.preventDefault();
		var value = scan.value.trim().toLowerCase(), message = document.getElementById('rcScanMessage');
		scan.value = ''; message.textContent = '';
		if (!value) { return; }
		var row = rows.filter(function(r) { return r.getAttribute('data-idno') === value; })[0];
		if (row) {
			row.querySelector('.rcTick').checked = true; mark(row); flash(row); last = row;
			row.scrollIntoView({ block: 'nearest' });
			return;
		}
		var select = last ? last.querySelector('.rcLocation') : null;
		var option = select ? Array.prototype.slice.call(select.options).filter(function(o) { return o.getAttribute('data-idno') === value; })[0] : null;
		if (option) { select.value = option.value; flash(last); return; }
		message.textContent = unknown.replace('%1', value);
	});
	scan.focus();
})();
</script>
