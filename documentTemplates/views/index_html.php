<?php
/**
 * Document templates: the list, and the documents the user asked for in the background.
 */
$templates = $this->getVar('templates');
$tables = $this->getVar('tables');
$type_names = $this->getVar('type_names') ?: [];
$can_edit = (bool)$this->getVar('can_edit');
$jobs = $this->getVar('jobs');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$formats = ['pdf' => 'PDF', 'docx' => 'Word'];
$statuses = ['queued' => IdC::_t('Waiting'), 'running' => IdC::_t('In progress'), 'done' => IdC::_t('Ready'), 'error' => IdC::_t('Failed'), 'expired' => IdC::_t('Removed')];
$waiting = (bool)sizeof(array_filter($jobs, fn($j) => in_array($j['status'], ['queued', 'running'], true)));
?>
<style><?= file_get_contents(__DIR__.'/../assets/documentTemplates.css'); ?></style>
<div class="dtAdmin">
	<h1><?= $e(IdC::_t('Document templates')); ?></h1>
	<p class="dtIntro"><?= $e(IdC::_t('A template is a Word file in which fields of the record are written between double braces. The document is produced from a record, in the left column of its form.')); ?></p>
<?php if (!$this->getVar('installed')) { ?>
	<div class="dtWarning"><?= $e(IdC::_t('The tables of the plugin are not installed yet.')); ?>
<?php 	if ($can_edit) { print caFormTag($this->request, 'Install', 'dtInstall', 'documentTemplates/Templates', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true])."<button type='submit' class='dtButton'>".$e(IdC::_t('Install'))."</button></form>"; } ?>
	</div>
<?php } else { ?>
<?php 	if (!$this->getVar('soffice')) { ?><div class="dtWarning"><?= $e(IdC::_t('LibreOffice was not found on the server: documents can be produced as Word only.')); ?></div><?php } ?>
<?php 	if ($can_edit) { ?>
	<div class="dtBar"><a class="dtButton" href="<?= $e(caNavUrl($this->request, 'documentTemplates', 'Templates', 'Form')); ?>"><?= $e(IdC::_t('New template')); ?></a></div>
<?php 	} ?>
	<table class="dtTable">
		<thead><tr><th><?= $e(IdC::_t('Template')); ?></th><th><?= $e(IdC::_t('For')); ?></th><th><?= $e(IdC::_t('Formats')); ?></th><th><?= $e(IdC::_t('Word file in use')); ?></th><th></th></tr></thead>
		<tbody>
<?php 	if (!sizeof($templates)) { ?><tr><td colspan="5" class="dtEmpty"><?= $e(IdC::_t('No template yet.')); ?></td></tr><?php } ?>
<?php 	foreach($templates as $template) {
			$table = Datamodel::getTableName((int)$template['table_num']); ?>
			<tr>
				<td><b><?= $e($template['name']); ?></b><?= $template['background'] ? " <span class='dtTag'>".$e(IdC::_t('in the background'))."</span>" : ''; ?></td>
				<td><?= sizeof($template['type_codes']) ? $e(join(', ', array_map(fn($code) => (string)($type_names[$table][$code] ?? $code), $template['type_codes']))) : $e($tables[$table] ?? $table); ?></td>
				<td><?= $e(join(', ', array_map(fn($f) => $formats[$f] ?? $f, $template['formats']))); ?></td>
				<td><?= $template['version_id'] ? $e($template['filename']).' <span class="dtMuted">(v'.(int)$template['version_no'].', '.date('d/m/Y H:i', (int)$template['version_on']).')</span>' : '—'; ?></td>
				<td class="dtActions"><?php if ($can_edit) { ?><a href="<?= $e(caNavUrl($this->request, 'documentTemplates', 'Templates', 'Form', ['template_id' => (int)$template['template_id']])); ?>"><?= $e(IdC::_t('Open')); ?></a><?php } ?></td>
			</tr>
<?php 	} ?>
		</tbody>
	</table>

	<h2 id="jobs"><?= $e(IdC::_t('My documents')); ?></h2>
	<p class="dtMuted"><?= $e(IdC::_t('Documents of templates produced in the background. They stay available for %1 hours.', (int)($this->getVar('keep_hours') ?: 48))); ?></p>
	<table class="dtTable">
		<thead><tr><th><?= $e(IdC::_t('Asked on')); ?></th><th><?= $e(IdC::_t('Template')); ?></th><th><?= $e(IdC::_t('Status')); ?></th><th></th></tr></thead>
		<tbody>
<?php 	if (!sizeof($jobs)) { ?><tr><td colspan="4" class="dtEmpty"><?= $e(IdC::_t('No document asked for.')); ?></td></tr><?php } ?>
<?php 	foreach($jobs as $job) { ?>
			<tr>
				<td><?= date('d/m/Y H:i', (int)$job['created_on']); ?></td>
				<td><?= $e($job['name']); ?> <span class="dtMuted">(<?= $e($formats[$job['format']] ?? $job['format']); ?>)</span></td>
				<td><span class="dtStatus dtStatus_<?= $e($job['status']); ?>"><?= $e($statuses[$job['status']] ?? $job['status']); ?></span><?= ($job['status'] === 'error') ? ' <span class="dtMuted">'.$e($job['message']).'</span>' : ''; ?></td>
				<td class="dtActions"><?php if ($job['status'] === 'done') { ?><a href="<?= $e(caNavUrl($this->request, 'documentTemplates', 'Templates', 'JobFile', ['job_id' => (int)$job['job_id']])); ?>"><?= $e(IdC::_t('Download')); ?></a><?php } ?></td>
			</tr>
<?php 	} ?>
		</tbody>
	</table>
<?php 	if ($waiting) { ?><script>setTimeout(function() { window.location.reload(); }, 20000);</script><?php } ?>
<?php } ?>
</div>
