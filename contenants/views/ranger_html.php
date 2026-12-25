<?php
/** An object, or the objects of a set, to put into a container */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES);
$records = $this->getVar('records');
$containers = $this->getVar('containers');
$types = $this->getVar('types');
$type_codes = array_flip($this->getVar('type_ids'));
$engine = $this->getVar('engine');
$who = $records['set'] ? ['set' => $records['set']['id']] : ['id' => $records['ids'][0]];
include(__DIR__.'/_style.php');
?>
<div class="ctPage">
<?php if ($records['back']) { ?>
	<div class="ctMuted"><a href="<?= $e($records['back']); ?>">&larr; <?= $e(IdC::_t('Back to the record')); ?></a></div>
<?php } ?>
	<h1><?= $e(IdC::_t('Put into a container')); ?></h1>
	<h2><?= $e(IdC::_t('Object(s) to put away')); ?><?= $records['set'] ? ' — '.$e(IdC::_t('Set')).' « '.$e($records['set']['label']).' »' : ''; ?></h2>
	<table>
		<tr><th><?= $e(IdC::_t('Number')); ?></th><th><?= $e(IdC::_t('Name')); ?></th><th><?= $e(IdC::_t('In')); ?></th></tr>
<?php foreach (array_slice($records['rows'], 0, 200) as $t_object) {
		$in = array_map(fn($c) => "<a href='".$e(caEditorUrl($this->request, 'ca_objects', (int)$c['object_id']))."'>".$e($c['idno'])."</a>", $engine->containersOf((int)$t_object->getPrimaryKey()));
?>
		<tr><td><a href="<?= $e(caEditorUrl($this->request, 'ca_objects', (int)$t_object->getPrimaryKey())); ?>"><?= $e($t_object->get('ca_objects.idno')); ?></a></td>
			<td><?= $e($t_object->getLabelForDisplay()); ?></td><td><?= join(', ', $in); ?></td></tr>
<?php } ?>
	</table>

	<h2><?= $e(IdC::_t('Find a container')); ?></h2>
	<form method="get" action="<?= $e(caNavUrl($this->request, 'contenants', 'Contenants', 'Ranger', $who)); ?>" class="ctSearch">
		<input type="text" name="q" value="<?= $e($this->getVar('search')); ?>" placeholder="<?= $e(IdC::_t('Number or name of the container')); ?>" aria-label="<?= $e(IdC::_t('Number or name of the container')); ?>">
		<button type="submit" class="ctButton ctLight"><?= $e(IdC::_t('Search')); ?></button>
	</form>
<?php if (!sizeof($containers)) { ?>
	<p><?= $e(IdC::_t('No container matches.')); ?></p>
<?php } else { ?>
	<p class="ctMuted"><?= $e(IdC::_t('Containers of the same record are listed first.')); ?></p>
	<?= caFormTag($this->request, 'Attach', 'ctAttach', 'contenants/Contenants', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
	<?= $records['set'] ? caHTMLHiddenInput('set', ['value' => (int)$records['set']['id']]) : caHTMLHiddenInput('id', ['value' => (int)$records['ids'][0]]); ?>
	<table>
		<tr><th></th><th><?= $e(IdC::_t('Number')); ?></th><th><?= $e(IdC::_t('Name')); ?></th><th><?= $e(IdC::_t('Type')); ?></th><th><?= $e(IdC::_t('Holds')); ?></th><th><?= $e(IdC::_t('Location')); ?></th></tr>
<?php foreach ($containers as $i => $container) {
		$location = $engine->currentLocation((int)$container['object_id']);
?>
		<tr><td><input type="radio" name="container_id" id="ctC<?= (int)$container['object_id']; ?>" value="<?= (int)$container['object_id']; ?>"<?= (sizeof($containers) === 1) ? ' checked' : ''; ?>></td>
			<td><label for="ctC<?= (int)$container['object_id']; ?>"><?= $e($container['idno']); ?></label></td><td><?= $e($container['name']); ?></td>
			<td><?= $e($types[$type_codes[(int)$container['type_id']] ?? ''] ?? ''); ?></td>
			<td><?= $e(IdC::_t('%1 record(s)', (int)$container['held'])); ?></td>
			<td><?= $location ? $e($engine->locationPath($location['location_id'])) : "<span class='ctMuted'>".$e(IdC::_t('no location yet'))."</span>"; ?></td></tr>
<?php } ?>
	</table>
	<p><button type="submit" class="ctButton"><?= $e(IdC::_t('Put into the chosen container')); ?></button></p>
	</form>
<?php } ?>
<?php if ($this->getVar('can_create')) { ?>
	<p><a class="ctButton ctLight" href="<?= $e(caNavUrl($this->request, 'contenants', 'Contenants', 'Index')); ?>"><?= $e(IdC::_t('Create containers')); ?></a></p>
<?php } ?>
</div>
