<?php
/** Records without copy */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$rows = $this->getVar('rows'); $total = (int)$this->getVar('total'); $limit = (int)$this->getVar('limit');
?>
<div class="exPage">
	<h1><?= $e(IdC::_t('Records without copy')); ?></h1>
	<p class="exMuted"><?= $e(IdC::_t('Library records of the types that take copies and that have none yet.')); ?></p>
<?php if (!$total) { ?>
	<p><?= $e(IdC::_t('Every record has at least one copy.')); ?></p>
<?php } else { ?>
	<p><strong><?= $e(IdC::_t('%1 record(s) without copy.', $total)); ?></strong><?= ($total > sizeof($rows)) ? ' '.$e(IdC::_t('Only the first %1 are listed.', $limit)) : ''; ?></p>
	<table>
		<thead><tr><th scope="col"><?= $e(IdC::_t('Number')); ?></th><th scope="col"><?= $e(IdC::_t('Title')); ?></th><th scope="col"><?= $e(IdC::_t('Type')); ?></th></tr></thead>
		<tbody>
<?php	foreach($rows as $row) { ?>
			<tr><td><a href="<?= $e(caEditorUrl($this->request, 'ca_objects', $row['id'])); ?>"><?= $e(($row['idno'] !== '') ? $row['idno'] : '#'.$row['id']); ?></a></td><td><?= $e($row['title']); ?></td><td><?= $e($row['type']); ?></td></tr>
<?php	} ?>
		</tbody>
	</table>
<?php } ?>
</div>
