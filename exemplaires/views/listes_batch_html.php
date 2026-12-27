<?php
/** Batch edit of the copies of a set: call number, availability, condition, location */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$t_set = $this->getVar('t_set'); $copies = (int)$this->getVar('copies'); $fields = $this->getVar('fields'); $lists = $this->getVar('lists'); $report = $this->getVar('report');
$labels = ['call_number' => IdC::_t('Call number'), 'availability' => IdC::_t('Availability'), 'condition' => IdC::_t('Condition')];
$set_id = (int)$t_set->getPrimaryKey();
?>
<div class="exPage">
	<h1><?= $e(IdC::_t('Batch edit of copies')); ?></h1>
	<p class="exMuted"><?= $e(IdC::_t('Set: %1', (string)$t_set->get('ca_sets.preferred_labels.name'))); ?> · <a href="<?= $e(caEditorUrl($this->request, 'ca_sets', $set_id)); ?>"><?= $e(IdC::_t('Back to the set')); ?></a></p>
<?php if (is_array($report)) { ?>
	<div class="exReport" role="status">
<?php	if ($report['nothing']) { ?>
		<p><?= $e(IdC::_t('Nothing was filled: nothing was changed.')); ?></p>
<?php	} else { ?>
		<p><strong><?= $e(IdC::_t('%1 copy(ies) changed.', (int)$report['changed'])); ?></strong></p>
<?php		if ($report['refused']) { ?><p><?= $e(IdC::_t('%1 copy(ies) left unchanged: you may not edit them.', (int)$report['refused'])); ?></p><?php } ?>
<?php		if (sizeof($report['errors'])) { ?><p class="exError"><?= $e(IdC::_t('Errors:')); ?></p><ul class="exError"><?php foreach($report['errors'] as $error) { ?><li><?= $e($error); ?></li><?php } ?></ul><?php } ?>
<?php	} ?>
	</div>
<?php } ?>
<?php if (!$copies) { ?>
	<p><?= $e(IdC::_t('This set holds no copy.')); ?></p>
<?php } else { ?>
	<p><?= $e(IdC::_t('%1 copy(ies) in this set. A field left empty is not changed.', $copies)); ?></p>
	<?= caFormTag($this->request, 'Batch', 'exBatch', 'exemplaires/Listes', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
		<input type="hidden" name="id" value="<?= $set_id; ?>">
<?php	foreach($fields as $key => $code) { ?>
		<div class="exField">
			<label for="ex_<?= $e($key); ?>"><?= $e($labels[$key]); ?></label>
<?php		if (isset($lists[$key])) { ?>
			<select name="<?= $e($key); ?>" id="ex_<?= $e($key); ?>">
				<option value=""><?= $e(IdC::_t('Do not change')); ?></option>
<?php			foreach($lists[$key] as $idno => $name) { ?><option value="<?= $e($idno); ?>"><?= $e($name); ?></option><?php } ?>
			</select>
<?php		} else { ?>
			<input type="text" name="<?= $e($key); ?>" id="ex_<?= $e($key); ?>" size="40" autocomplete="off">
<?php		} ?>
		</div>
<?php	} ?>
		<div class="exField">
			<label for="ex_location"><?= $e(IdC::_t('Location')); ?></label>
			<input type="text" id="ex_location" size="60" autocomplete="off" aria-describedby="ex_location_help">
			<input type="hidden" name="location_id" id="ex_location_id" value="">
			<div class="exMuted" id="ex_location_help"><?= $e(IdC::_t('Type the name of a location, then choose it in the list. The copies leave their current locations.')); ?></div>
		</div>
		<div class="exField"><button type="submit" class="exSave"><?= $e(IdC::_t('Apply to the copies')); ?></button></div>
	</form>
	<script type="text/javascript">
		jQuery(document).ready(function() {
			jQuery('#ex_location').autocomplete({
				source: <?= json_encode(caNavUrl($this->request, 'lookup', 'StorageLocation', 'Get', ['max' => 50, 'noInline' => 1, 'quickadd' => 0])); ?>,
				minLength: 2, delay: 400, html: true,
				select: function(event, ui) {
					event.preventDefault();
					if (parseInt(ui.item.id) > 0) { jQuery('#ex_location_id').val(ui.item.id); jQuery('#ex_location').val(jQuery('<div>').html(ui.item.label).text()); }
				}
			}).on('input', function() { jQuery('#ex_location_id').val(''); });
		});
	</script>
<?php } ?>
</div>
