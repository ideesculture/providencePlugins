<?php
/** One notice: what the import would write */
require_once(__CA_APP_DIR__.'/plugins/ImportCnap/lib/ImportCnapView.php');
$e = fn($text) => ImportCnapView::e($text);
$notice = $this->getVar('notice');
$report = $this->getVar('report');
print ImportCnapView::style();
?>
<div class="icnPage">
	<div class="icnMuted"><a href="<?= $e(caNavUrl($this->request, 'ImportCnap', 'Import', 'Index')); ?>">&larr; <?= $e(IdC::_t('New search')); ?></a></div>
<?php $picture = is_array($notice) ? ImportCnapSource::pictureUrl($notice['medias'][0] ?? null, 600) : ''; ?>
	<div class="icnHead">
		<div>
			<h1><?= $e(IdC::_t('Notice of the Cnap %1', is_array($notice) ? (string)($notice['artwork']['inventory'] ?? '') : '')); ?></h1>
<?php if (is_array($notice)) { ?>
			<p><i><?= $e((string)($notice['artwork']['title_notice'] ?? '')); ?></i> <?= $e((string)($notice['artwork']['authors_notice'] ?? '')); ?></p>
			<p><a href="<?= $e($this->getVar('public_url')); ?>" target="_blank" rel="noopener"><?= $e(IdC::_t('See the notice at cnap.fr')); ?></a></p>
<?php } ?>
		</div>
		<?= ($picture !== '') ? "<img src='".$e($picture)."' class='icnPicture' alt=''>" : ''; ?>
	</div>
<?php if ($error = $this->getVar('error')) { ?>
	<div class="icnMessage icnError" role="alert"><?= $e($error); ?></div>
<?php } else { ?>
<?php if (sizeof($report['duplicate'])) { ?>
	<div class="icnMessage icnError" role="alert"><?= $e($report['message']); ?> <?= ImportCnapView::recordList($this->request, $report['duplicate']); ?></div>
<?php } elseif (!$report['ok']) { ?>
	<div class="icnMessage icnError" role="alert"><?= $e($report['message']); ?></div>
<?php } else { ?>
	<?= ImportCnapView::report($this->request, $report, false); ?>
	<?= caFormTag($this->request, 'Import', 'icnImport', 'ImportCnap/Import', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
		<?= caHTMLHiddenInput('id', ['value' => (string)$this->getVar('id')]); ?>
		<button type="submit" class="icnButton"><?= $e(IdC::_t('Import this notice')); ?></button>
	</form>
<?php } ?>
<?php } ?>
</div>
