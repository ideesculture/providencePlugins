<?php
/** Step 1: the record the set is poured into */
$records = $this->getVar('records'); $t_set = $this->getVar('set'); $target = $this->getVar('target');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?>
<style><?= file_get_contents(__DIR__.'/setDispatch.css'); ?></style>
<div class="sdPage">
	<div class="sdCrumb"><a href="<?= $e(caEditorUrl($this->request, 'ca_sets', $t_set->getPrimaryKey())); ?>">← <?= $e($t_set->get('ca_sets.preferred_labels')); ?></a></div>
	<h1><?= $e($target['label'] ?? ''); ?></h1>
	<p class="sdMuted"><?= $e(IdC::_t('%1 record(s) in the set « %2 ». Choose where they go; the next screen lets you place each one.', (int)$this->getVar('count'), $t_set->get('ca_sets.preferred_labels'))); ?></p>
	<input type="text" id="sdFilter" placeholder="<?= $e(IdC::_t('Filter this list')); ?>"/>
	<div class="sdList">
<?php if (!sizeof($records)) { ?><div class="sdEmpty"><?= $e(IdC::_t('No record to pour the set into.')); ?></div><?php } ?>
<?php foreach($records as $id => $record) { ?>
		<a class="sdItem" href="<?= $e(caNavUrl($this->request, 'setDispatch', 'Dispatch', 'Rooms', ['set_id' => (int)$t_set->getPrimaryKey(), 'target' => $this->getVar('target_code'), 'record_id' => $id])); ?>"><b><?= $e($record['label']); ?></b> <span class="sdMuted"><?= $e($record['idno']); ?></span></a>
<?php } ?>
	</div>
</div>
<script>document.getElementById('sdFilter').addEventListener('input', function() { var q = this.value.toLowerCase(); Array.prototype.forEach.call(document.querySelectorAll('.sdItem'), function(a) { a.style.display = a.textContent.toLowerCase().indexOf(q) >= 0 ? '' : 'none'; }); });</script>
