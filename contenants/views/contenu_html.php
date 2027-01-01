<?php
/** What a container holds */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES);
$container = $this->getVar('container');
$rows = $this->getVar('rows');
$id = (int)$container->getPrimaryKey();
$location = (string)$this->getVar('container_location');
include(__DIR__.'/_style.php');
?>
<div class="ctPage">
	<div class="ctMuted"><a href="<?= $e(caEditorUrl($this->request, 'ca_objects', $id)); ?>">&larr; <?= $e(IdC::_t('Back to the record')); ?></a></div>
	<h1><?= $e(IdC::_t('Content of %1', (string)$container->get('ca_objects.idno'))); ?></h1>
	<p class="ctIntro"><?= $e(IdC::_t('Location')); ?> : <strong><?= ($location !== '') ? $e($location) : $e(IdC::_t('no location yet')); ?></strong>
<?php if ($this->getVar('queued')) { ?> <span class="ctWait">(<?= $e(IdC::_t('update in progress')); ?>)</span><?php } ?></p>
	<p class="ctMuted"><?= $e(IdC::_t('What it holds takes the location of the container, a few moments after each move.')); ?></p>
<?php if ($hidden = (int)$this->getVar('hidden')) { ?>
	<p class="ctMuted"><?= $e(IdC::_t('%1 record(s) you may not read are not listed.', $hidden)); ?></p>
<?php } ?>
<?php if (!sizeof($rows) && !$hidden) { ?>
	<p><?= $e(IdC::_t('This container is empty.')); ?></p>
<?php } elseif (sizeof($rows)) { ?>
	<table>
		<tr><th><?= $e(IdC::_t('Number')); ?></th><th><?= $e(IdC::_t('Name')); ?></th><th><?= $e(IdC::_t('Location')); ?></th><th></th></tr>
<?php foreach ($rows as $row) { ?>
		<tr><td class="ctNumber"><a href="<?= $e(caEditorUrl($this->request, 'ca_objects', (int)$row['object_id'])); ?>"><?= $e($row['idno']); ?></a></td>
			<td><?= $e($row['name']); ?></td>
			<td><?= ($row['location'] !== '') ? $e($row['location']) : "<span class='ctMuted'>".$e(IdC::_t('no location yet'))."</span>"; ?>
				<?= $row['inherited'] ? " <span class='ctTag'>".$e(IdC::_t('from its container'))."</span>" : ''; ?></td>
			<td><?php if ($this->getVar('can_fill')) { ?>
				<?= caFormTag($this->request, 'Detach', 'ctDetach'.(int)$row['object_id'], 'contenants/Contenants', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
				<?= caHTMLHiddenInput('id', ['value' => $id]).caHTMLHiddenInput('object_id', ['value' => (int)$row['object_id']]); ?>
				<button type="submit" class="ctButton ctLight"><?= $e(IdC::_t('Take out')); ?></button></form>
			<?php } ?></td></tr>
<?php } ?>
	</table>
<?php } ?>
</div>
