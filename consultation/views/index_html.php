<?php
/** The desk of the reading room */
$e = fn($text) => ConsultationView::e($text);
$requested = $this->getVar('requested'); $granted = $this->getVar('granted'); $out = $this->getVar('out');
$can_manage = (bool)$this->getVar('can_manage');
$request = $this->request;
$reader = fn(array $row) => $e(Consultation::person($row));
print ConsultationView::style();
?>
<div class="csPage">
	<h1><?= $e(IdC::_t('Reading room')); ?></h1>
	<p class="csNav"><a href="<?= $e(caNavUrl($request, 'consultation', 'Consultation', 'Register')); ?>"><?= $e(IdC::_t('Register of the consultations given back or refused')); ?></a></p>

<?php if ($can_manage) { ?>
	<h2><?= $e(IdC::_t('New request')); ?></h2>
	<?= caFormTag($request, 'Create', 'csCreate', 'consultation/Consultation', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
	<div class="csForm">
		<div class="csRow">
			<div class="csField">
				<label for="csReader"><?= $e(IdC::_t('Reader')); ?></label>
				<input type="text" id="csReader" autocomplete="off" placeholder="<?= $e(IdC::_t('Name or e-mail of the reader account')); ?>">
				<input type="hidden" name="reader_id" id="csReaderId" value="">
				<div class="csPicked" id="csReaderPicked"></div>
			</div>
			<div class="csField csShort">
				<label for="csPlanned"><?= $e(IdC::_t('Wanted for the')); ?></label>
				<input type="text" id="csPlanned" name="planned_on" placeholder="<?= $e(IdC::_t('dd/mm/yyyy')); ?>">
			</div>
		</div>
		<div class="csRow">
			<div class="csField">
				<label for="csDocument"><?= $e(IdC::_t('Documents asked for')); ?></label>
				<input type="text" id="csDocument" autocomplete="off" placeholder="<?= $e(IdC::_t('Number or start of the title')); ?>">
				<ul class="csChosen" id="csChosen"></ul>
			</div>
			<div class="csField">
				<label for="csNotes"><?= $e(IdC::_t('Note')); ?></label>
				<input type="text" id="csNotes" name="notes" maxlength="500">
			</div>
		</div>
		<button type="submit" class="csBtn"><?= $e(IdC::_t('Record the request')); ?></button>
	</div>
	</form>
<?php } ?>

	<h2><?= $e(IdC::_t('Requests to decide (%1)', sizeof($requested))); ?></h2>
<?php if (!sizeof($requested)) { ?>
	<p class="csMuted"><?= $e(IdC::_t('No request is waiting.')); ?></p>
<?php } else { ?>
	<div class="csScroll"><table>
		<thead><tr><th><?= $e(IdC::_t('Document')); ?></th><th><?= $e(IdC::_t('Reader')); ?></th><th><?= $e(IdC::_t('Asked on')); ?></th><th><?= $e(IdC::_t('Wanted for the')); ?></th><th></th></tr></thead>
		<tbody>
<?php foreach ($requested as $row) { $id = (int)$row['consultation_id']; ?>
		<tr><td><?= ConsultationView::document($request, $row); ?><div><?= ConsultationView::alerts($row['alerts']); ?></div><?= ((string)$row['notes'] !== '') ? "<div class='csMuted'>".$e($row['notes'])."</div>" : ''; ?></td>
			<td><?= $reader($row); ?></td><td class="csDate"><?= $e(Consultation::date($row['requested_on'])); ?></td><td class="csDate"><?= $e(Consultation::date($row['planned_on'])); ?></td>
			<td class="csActions"><?php if ($can_manage) {
				print ConsultationView::step($request, 'Grant', $id, IdC::_t('Grant'));
				print ConsultationView::step($request, 'Refuse', $id, IdC::_t('Refuse'), true, "<input type='text' name='reason' maxlength='300' placeholder='".$e(IdC::_t('Reason of the refusal'))."' style='width: 150px; padding: 4px 6px; border: 1px solid #b8bfc4; border-radius: 3px; font-size: 12px;'> ");
			} ?></td></tr>
<?php } ?>
		</tbody>
	</table></div>
<?php } ?>

	<h2><?= $e(IdC::_t('Granted, to take out (%1)', sizeof($granted))); ?></h2>
<?php if (!sizeof($granted)) { ?>
	<p class="csMuted"><?= $e(IdC::_t('No document is waiting to be taken out.')); ?></p>
<?php } else { ?>
	<div class="csScroll"><table>
		<thead><tr><th><?= $e(IdC::_t('Document')); ?></th><th><?= $e(IdC::_t('Reader')); ?></th><th><?= $e(IdC::_t('Wanted for the')); ?></th><th><?= $e(IdC::_t('Granted on')); ?></th><th></th></tr></thead>
		<tbody>
<?php foreach ($granted as $row) { $id = (int)$row['consultation_id']; $blocked = (bool)sizeof(array_filter($row['alerts'], fn($a) => $a['blocking'])); ?>
		<tr><td><?= ConsultationView::document($request, $row); ?><div><?= ConsultationView::alerts($row['alerts']); ?></div>
				<?= ($row['fetch'] !== '') ? "<span class='csFetch'>".$e(IdC::_t('To fetch: %1', $row['fetch']))."</span>" : ''; ?></td>
			<td><?= $reader($row); ?></td><td class="csDate"><?= $e(Consultation::date($row['planned_on'])); ?></td><td class="csDate"><?= $e(Consultation::date($row['decided_on'])); ?></td>
			<td class="csActions"><?php if ($can_manage) {
				if (!$blocked) { print ConsultationView::step($request, 'Out', $id, IdC::_t('Take out to the reader')); }
				print ConsultationView::step($request, 'Refuse', $id, IdC::_t('Cancel'), true);
			} ?></td></tr>
<?php } ?>
		</tbody>
	</table></div>
<?php } ?>

	<h2><?= $e(IdC::_t('In the reading room (%1)', sizeof($out))); ?></h2>
<?php if (!sizeof($out)) { ?>
	<p class="csMuted"><?= $e(IdC::_t('No document is in the reading room.')); ?></p>
<?php } else { ?>
	<div class="csScroll"><table>
		<thead><tr><th><?= $e(IdC::_t('Document')); ?></th><th><?= $e(IdC::_t('Reader')); ?></th><th><?= $e(IdC::_t('Taken out on')); ?></th><th></th></tr></thead>
		<tbody>
<?php foreach ($out as $row) { $id = (int)$row['consultation_id']; ?>
		<tr><td><?= ConsultationView::document($request, $row); ?>
				<?= ($row['fetch'] !== '') ? "<span class='csFetch'>".$e(IdC::_t('To put back: %1', $row['fetch']))."</span>" : ''; ?>
				<?= $row['native_checkout_id'] ? "<div class='csMuted'>".$e(IdC::_t('Shown as unavailable at the lending desk.'))."</div>" : ''; ?></td>
			<td><?= $reader($row); ?></td><td class="csDate"><?= $e(Consultation::date($row['out_on'], true)); ?></td>
			<td class="csActions"><?php if ($can_manage) { print ConsultationView::step($request, 'GiveBack', $id, IdC::_t('Take back')); } ?></td></tr>
<?php } ?>
		</tbody>
	</table></div>
<?php } ?>
</div>
<?php if ($can_manage) { ?>
<script>
jQuery(function() {
	var chosen = {};
	jQuery('#csReader').autocomplete({
		source: <?= json_encode(caNavUrl($request, 'lookup', 'User', 'Get', ['max' => 50, 'inlineCreate' => 0, 'quickadd' => 0])); ?>,
		minLength: 2, delay: 400, html: true,
		select: function(event, ui) {
			var id = parseInt(ui.item.id);
			if (!id || id <= 0) { jQuery('#csReader').val(''); return false; }
			jQuery('#csReaderId').val(id);
			jQuery('#csReaderPicked').text(jQuery('<div>').html(ui.item.label).text());
			jQuery('#csReader').val('');
			return false;
		}
	});
	jQuery('#csDocument').autocomplete({
		source: <?= json_encode(caNavUrl($request, 'consultation', 'Consultation', 'Lookup')); ?>,
		minLength: 2, delay: 400,
		select: function(event, ui) {
			var id = parseInt(ui.item.id);
			if (id && !chosen[id]) {
				chosen[id] = true;
				var li = jQuery('<li>');
				li.append(jQuery('<input type="hidden" name="object_ids[]">').val(id));
				li.append(jQuery('<span>').text(ui.item.label));
				if (ui.item.alerts) { li.append(jQuery('<span class="csAlert csSoft">').text(ui.item.alerts)); }
				li.append(jQuery('<button type="button" aria-label="<?= $e(IdC::_t('Remove')); ?>">✕</button>').on('click', function() { delete chosen[id]; li.remove(); }));
				jQuery('#csChosen').append(li);
			}
			jQuery('#csDocument').val('');
			return false;
		}
	});
});
</script>
<?php } ?>
