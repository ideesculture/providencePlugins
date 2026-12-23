<?php
/** Step 2: each record of the set with the part it goes to */
$items = $this->getVar('items'); $parts = $this->getVar('parts'); $t_record = $this->getVar('record'); $t_set = $this->getVar('set'); $target = $this->getVar('target');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$part_label = (string)($target['part_label'] ?? IdC::_t('Part'));
$main_id = (int)$t_record->getPrimaryKey();
$options = function($selected) use ($parts, $main_id, $e) {
	$html = "<option value='0'>".$e(IdC::_t('— leave out —'))."</option>";
	foreach($parts as $id => $name) { $html .= "<option value='".(int)$id."'".(((int)$id === (int)$selected) ? ' selected' : '').">".$e(($id === $main_id) ? IdC::_t('%1 (no part)', $name) : $name)."</option>"; }
	return $html;
};
// default: the first part when there is one, else the record itself
$default = (sizeof($parts) > 1) ? (int)array_keys($parts)[1] : $main_id;
?>
<style><?= file_get_contents(__DIR__.'/setDispatch.css'); ?></style>
<div class="sdPage">
	<div class="sdCrumb"><a href="<?= $e(caNavUrl($this->request, 'setDispatch', 'Dispatch', 'Choose', ['set_id' => (int)$t_set->getPrimaryKey(), 'target' => $this->getVar('target_code')])); ?>">← <?= $e($target['label'] ?? ''); ?></a></div>
	<h1><?= $e($t_set->get('ca_sets.preferred_labels')); ?> → <?= $e($t_record->get($t_record->tableName().'.preferred_labels')); ?></h1>
	<p class="sdMuted"><?= $e(IdC::_t('Choose the part of each record. A record already in a part is not linked twice.')); ?></p>
	<?= caFormTag($this->request, 'Apply', 'sdApply', 'setDispatch/Dispatch', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
		<input type="hidden" name="set_id" value="<?= (int)$t_set->getPrimaryKey(); ?>"/><input type="hidden" name="target" value="<?= $e($this->getVar('target_code')); ?>"/><input type="hidden" name="record_id" value="<?= $main_id; ?>"/>
		<div class="sdBar"><label><?= $e(IdC::_t('Put them all in')); ?> <select id="sdAll"><option value=""></option><?= $options(-1); ?></select></label>
			<button type="submit" class="sdButton"><?= $e(IdC::_t('Link the records')); ?></button></div>
		<table class="sdTable">
			<thead><tr><th><?= $e(IdC::_t('Record')); ?></th><th><?= $e(IdC::_t('Already in')); ?></th><th><?= $e($part_label); ?></th></tr></thead>
			<tbody>
<?php foreach($items as $id => $item) {
		$selected = sizeof($item['already']) ? (int)$item['already'][0] : $default; ?>
				<tr><td><b><?= $e($item['label']); ?></b> <span class="sdMuted"><?= $e($item['idno']); ?></span></td>
					<td><?= $e(join(', ', array_map(fn($p) => $parts[$p] ?? '', $item['already']))); ?></td>
					<td><select name="part[<?= (int)$id; ?>]" class="sdPart"><?= $options($selected); ?></select></td></tr>
<?php } ?>
			</tbody>
		</table>
	</form>
</div>
<script>document.getElementById('sdAll').addEventListener('change', function() { var v = this.value; if (v === '') { return; } Array.prototype.forEach.call(document.querySelectorAll('.sdPart'), function(s) { s.value = v; }); });</script>
