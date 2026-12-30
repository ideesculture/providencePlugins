<?php
/**
 * One template: settings and Word file, test of its tags with a preview on a real record, versions.
 */
$template = $this->getVar('template');
$table = $this->getVar('table');
$tables = $this->getVar('tables');
$types = $this->getVar('types');
$versions = $this->getVar('versions');
$tags = $this->getVar('tags');
$errors = $this->getVar('errors');
$samples = $this->getVar('samples');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$id = $template ? (int)$template['template_id'] : 0;
$form = fn(string $action, string $name) => caFormTag($this->request, $action, $name, 'documentTemplates/Templates', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]);
$problems = [
	'unknown_field' => IdC::_t('Field not recognised'), 'unknown_table' => IdC::_t('Kind of record not recognised'),
	'not_related' => IdC::_t('No relationship with this kind of record'), 'outside_repeat' => IdC::_t('Only makes sense inside a repeated part'),
	'no_images' => IdC::_t('This kind of record has no pictures'),
	'unknown_relation' => IdC::_t('Relationship type not recognised'), 'unknown_type' => IdC::_t('Record type not recognised')
];
$part_errors = [
	'unreadable' => IdC::_t('A part of the file could not be read'), 'nested' => IdC::_t('A repeated part starts inside another one'),
	'end_without_start' => IdC::_t('End of a repeated part without its start'), 'start_without_end' => IdC::_t('Start of a repeated part without its end'),
	'markers_apart' => IdC::_t('The start and the end of a repeated part are not at the same level (same table, or same text)'), 'not_a_docx' => IdC::_t('This file is not a Word document (.docx)')
];
$kinds = ['field' => IdC::_t('Field'), 'image' => IdC::_t('Picture'), 'repeat' => IdC::_t('Repeated part')];
$unknown = sizeof(array_filter($tags, fn($t) => $t['problem'] !== '')) + sizeof($errors);
?>
<style><?= file_get_contents(__DIR__.'/../assets/documentTemplates.css'); ?></style>
<div class="dtAdmin">
	<div class="dtCrumb"><a href="<?= $e(caNavUrl($this->request, 'documentTemplates', 'Templates', 'Index')); ?>">← <?= $e(IdC::_t('Document templates')); ?></a></div>
	<h1><?= $e($template ? $template['name'] : IdC::_t('New template')); ?></h1>

	<?= $form('Save', 'dtSave'); ?>
		<input type="hidden" name="template_id" value="<?= $id; ?>"/>
		<div class="dtField"><label><?= $e(IdC::_t('Name')); ?></label><input type="text" name="name" size="60" maxlength="255" value="<?= $e($template['name'] ?? ''); ?>" required/></div>
		<div class="dtField"><label><?= $e(IdC::_t('For')); ?></label>
<?php if ($template) { ?>
			<span><?= $e($tables[$table] ?? $table); ?></span>
<?php } else { ?>
			<select name="table" onchange="window.location = '<?= $e(caNavUrl($this->request, 'documentTemplates', 'Templates', 'Form')); ?>/table/' + this.value;">
<?php 	foreach($tables as $code => $name) { ?><option value="<?= $e($code); ?>"<?= ($code === $table) ? ' selected' : ''; ?>><?= $e($name); ?></option><?php } ?>
			</select>
<?php } ?>
		</div>
<?php if (sizeof($types)) { ?>
		<div class="dtField"><label><?= $e(IdC::_t('Types')); ?></label>
			<div class="dtChecks">
<?php 	foreach($types as $code => $name) { ?>
				<label><input type="checkbox" name="type_codes[]" value="<?= $e($code); ?>"<?= in_array($code, $template['type_codes'] ?? [], true) ? ' checked' : ''; ?>/> <?= $e($name); ?></label>
<?php 	} ?>
				<div class="dtMuted"><?= $e(IdC::_t('Nothing ticked: every type.')); ?></div>
			</div>
		</div>
<?php } ?>
		<div class="dtField"><label><?= $e(IdC::_t('Formats')); ?></label>
			<div class="dtChecks">
				<label><input type="checkbox" name="formats[]" value="pdf"<?= (!$template || in_array('pdf', $template['formats'], true)) ? ' checked' : ''; ?>/> PDF</label>
				<label><input type="checkbox" name="formats[]" value="docx"<?= (!$template || in_array('docx', $template['formats'], true)) ? ' checked' : ''; ?>/> Word <span class="dtMuted">(<?= $e(IdC::_t('the document can be edited after it is produced')); ?>)</span></label>
			</div>
		</div>
		<div class="dtField"><label><?= $e(IdC::_t('Production')); ?></label>
			<div class="dtChecks"><label><input type="checkbox" name="background" value="1"<?= !empty($template['background']) ? ' checked' : ''; ?>/> <?= $e(IdC::_t('In the background, for long documents (many records gathered in one file)')); ?></label></div>
		</div>
		<div class="dtField"><label><?= $e($template ? IdC::_t('New Word file') : IdC::_t('Word file')); ?></label>
			<div>
				<input type="file" name="docx" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"<?= $template ? '' : ' required'; ?>/>
				<div class="dtMuted"><?= $e(IdC::_t('.docx, %1 MB at most.', (int)$this->getVar('max_size'))); ?> <?= $template ? $e(IdC::_t('The file in use is kept as an earlier version.')) : ''; ?></div>
<?php if ($template) { ?>
				<input type="text" name="note" size="60" maxlength="255" placeholder="<?= $e(IdC::_t('What changes in this version (optional)')); ?>"/>
<?php } ?>
			</div>
		</div>
		<div class="dtBar"><button type="submit" class="dtButton"><?= $e(IdC::_t('Save')); ?></button></div>
	</form>

<?php if ($template && $template['version_id']) { ?>
	<h2><?= $e(IdC::_t('Place the fields')); ?></h2>
	<p class="dtMuted"><?= $e(IdC::_t('The visual editor shows the Word file as a page: choose a field, click where it goes, and it is written in the file. The file can still be changed in Word afterwards.')); ?></p>
	<div class="dtBar"><a class="dtButton" href="<?= $e(caNavUrl($this->request, 'documentTemplates', 'Templates', 'Editor', ['template_id' => $id])); ?>"><?= $e(IdC::_t('Open the visual editor')); ?></a></div>

	<h2><?= $e(IdC::_t('Test of the template')); ?></h2>
<?php 	if ($unknown) { ?>
	<div class="dtWarning"><?= $e(IdC::_t('%1 item(s) to correct in the Word file: they are marked below and will stay empty in the documents.', $unknown)); ?></div>
<?php 	} else { ?>
	<div class="dtOk"><?= $e(IdC::_t('Every field of the Word file is recognised.')); ?></div>
<?php 	} ?>
<?php 	foreach($errors as $error) { ?>
	<div class="dtProblem"><?= $e($part_errors[$error['error']] ?? $error['error']); ?><?= strlen($error['tag']) ? ' : <code>'.$e($error['tag']).'</code>' : ''; ?></div>
<?php 	} ?>
	<table class="dtTable">
		<thead><tr><th><?= $e(IdC::_t('Found in the Word file')); ?></th><th><?= $e(IdC::_t('Kind')); ?></th><th><?= $e(IdC::_t('Where')); ?></th><th><?= $e(IdC::_t('Result')); ?></th></tr></thead>
		<tbody>
<?php 	if (!sizeof($tags)) { ?><tr><td colspan="4" class="dtEmpty"><?= $e(IdC::_t('No field found in this file: fields are written between double braces, {{ca_loans.idno}} for example.')); ?></td></tr><?php } ?>
<?php 	foreach($tags as $tag) {
			$where = preg_match('/header/', $tag['part']) ? IdC::_t('Header') : (preg_match('/footer/', $tag['part']) ? IdC::_t('Footer') : (preg_match('/notes/', $tag['part']) ? IdC::_t('Notes') : IdC::_t('Text'))); ?>
			<tr class="<?= $tag['problem'] ? 'dtRowProblem' : ''; ?>">
				<td><?= $tag['repeat'] ? '<span class="dtIndent">↳</span> ' : ''; ?><code><?= $e($tag['spec']); ?></code></td>
				<td><?= $e($kinds[$tag['kind']] ?? $tag['kind']); ?></td>
				<td><?= $e($where); ?></td>
				<td><?= $tag['problem'] ? '<b>'.$e($problems[$tag['problem']] ?? $tag['problem']).'</b>' : $e(IdC::_t('Recognised')); ?><?php
					if (!empty($tag['empty_for'])) { print '<div class="dtNote">'.$e(IdC::_t('Reserved: stays empty for the roles %1', join(', ', $tag['empty_for']))).'</div>'; } ?></td>
			</tr>
<?php 	} ?>
		</tbody>
	</table>

	<h3><?= $e(IdC::_t('Preview on a real record')); ?></h3>
	<p class="dtMuted"><?= $e(IdC::_t('The preview is the PDF itself, produced the same way as the final document. It opens in a new tab.')); ?></p>
	<form method="get" action="<?= $e(caNavUrl($this->request, 'documentTemplates', 'Templates', 'Preview', ['template_id' => $id])); ?>" target="_blank" class="dtPreview">
		<input type="text" name="record" size="30" placeholder="<?= $e(IdC::_t('Identifier of a record')); ?>" required/>
		<button type="submit" class="dtButton"><?= $e(IdC::_t('Preview')); ?></button>
	</form>
<?php 	if (sizeof($samples)) { ?>
	<div class="dtSamples"><?= $e(IdC::_t('Or one of the latest records:')); ?>
<?php 		foreach($samples as $record_id => $label) { ?>
		<a target="_blank" href="<?= $e(caNavUrl($this->request, 'documentTemplates', 'Templates', 'Preview', ['template_id' => $id, 'record' => $record_id])); ?>"><?= $e($label); ?></a>
<?php 		} ?>
	</div>
<?php 	} ?>

	<h2><?= $e(IdC::_t('Versions of the Word file')); ?></h2>
	<table class="dtTable">
		<thead><tr><th><?= $e(IdC::_t('Version')); ?></th><th><?= $e(IdC::_t('File')); ?></th><th><?= $e(IdC::_t('Uploaded')); ?></th><th><?= $e(IdC::_t('Note')); ?></th><th></th></tr></thead>
		<tbody>
<?php 	foreach($versions as $version) {
			$t_user = $version['user_id'] ? new ca_users((int)$version['user_id']) : null; ?>
			<tr>
				<td>v<?= (int)$version['version_no']; ?><?= $version['is_current'] ? " <span class='dtTag dtTagOn'>".$e(IdC::_t('in use'))."</span>" : ''; ?></td>
				<td><?= $e($version['filename']); ?> <span class="dtMuted">(<?= round($version['size'] / 1024); ?> Ko)</span></td>
				<td><?= date('d/m/Y H:i', (int)$version['created_on']); ?><?= $t_user ? ' · '.$e(trim($t_user->get('fname').' '.$t_user->get('lname'))) : ''; ?></td>
				<td><?= $e($version['note']); ?></td>
				<td class="dtActions">
					<a href="<?= $e(caNavUrl($this->request, 'documentTemplates', 'Templates', 'Download', ['template_id' => $id, 'version_id' => (int)$version['version_id']])); ?>"><?= $e(IdC::_t('Download')); ?></a>
<?php 		if (!$version['is_current']) { ?>
					<?= $form('Restore', 'dtRestore'.(int)$version['version_id']); ?><input type="hidden" name="template_id" value="<?= $id; ?>"/><input type="hidden" name="version_id" value="<?= (int)$version['version_id']; ?>"/><button type="submit" class="dtLink"><?= $e(IdC::_t('Use this version again')); ?></button></form>
<?php 		} ?>
				</td>
			</tr>
<?php 	} ?>
		</tbody>
	</table>

	<h2><?= $e(IdC::_t('Delete')); ?></h2>
	<?= $form('Delete', 'dtDelete'); ?><input type="hidden" name="template_id" value="<?= $id; ?>"/>
		<button type="submit" class="dtButton dtDanger" onclick="return confirm('<?= $e(addslashes(IdC::_t('Delete this template? Its Word files are kept in the database.'))); ?>');"><?= $e(IdC::_t('Delete this template')); ?></button>
	</form>
<?php } ?>

	<h2><?= $e(IdC::_t('How to write a template')); ?></h2>
	<table class="dtTable dtHelp">
		<tbody>
			<tr><td><code>{{<?= $e($table); ?>.idno}}</code></td><td><?= $e(IdC::_t('A field of the record: the kind of record, a dot, the code of the field.')); ?></td></tr>
			<tr><td><code>{{ca_entities.preferred_labels}}</code></td><td><?= $e(IdC::_t('A field of the related records, separated by commas.')); ?></td></tr>
			<tr><td><code>{{repeat ca_objects}} … {{/repeat}}</code></td><td><?= $e(IdC::_t('What stands between the two is repeated for each related record. Both in the same table row: the row is repeated. Options: relation=, type=, sort=, where=field:value.')); ?></td></tr>
			<tr><td><code>{{ca_loans_x_objects.rel_valeur_objet}}</code></td><td><?= $e(IdC::_t('Inside a repeated part: a field of the relationship itself.')); ?></td></tr>
			<tr><td><code>{{image medium width=4cm}}</code></td><td><?= $e(IdC::_t('The main picture of the record (of the related record inside a repeated part).')); ?></td></tr>
			<tr><td><code>{{today}}</code> <code>{{user}}</code> <code>{{position}}</code></td><td><?= $e(IdC::_t('Date of the day, name of who produces the document, rank inside a repeated part.')); ?></td></tr>
			<tr><td><code>{{^ca_loans.idno (^ca_loans.type_id)}}</code></td><td><?= $e(IdC::_t('Display templates of CollectiveAccess are accepted as they are.')); ?></td></tr>
		</tbody>
	</table>
</div>
