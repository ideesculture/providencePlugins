<?php
/** One notice: what the import would write */
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/ImportMobilierNationalView.php');
$e = fn($text) => ImportMobilierNationalView::e($text);
$notice = $this->getVar('notice');
$report = $this->getVar('report');
print ImportMobilierNationalView::style();
?>
<div class="imnPage">
	<div class="imnMuted"><a href="<?= $e(caNavUrl($this->request, 'ImportMobilierNational', 'Import', 'Index')); ?>">&larr; <?= $e(IdC::_t('New search')); ?></a></div>
<?php $picture = is_array($notice) ? ImportMobilierNationalSource::pictureUrl($this->getVar('media_base'), $notice['images'][0] ?? null) : ''; ?>
	<div class="imnHead">
		<div>
			<h1><?= $e(IdC::_t('Notice of the Mobilier national %1', is_array($notice) ? ImportMobilierNationalSource::number((string)($notice['inventory_id'] ?? '')) : '')); ?></h1>
<?php if (is_array($notice)) { ?>
			<p><?= $e((string)($notice['denomination'] ?? '')); ?> <i><?= $e((string)($notice['title_or_designation'] ?? '')); ?></i></p>
			<p><a href="<?= $e($this->getVar('public_url')); ?>" target="_blank" rel="noopener"><?= $e(IdC::_t('See the notice at collection.mobilier-national.fr')); ?></a></p>
<?php } ?>
		</div>
		<?= ($picture !== '') ? "<img src='".$e($picture)."' class='imnPicture' alt=''>" : ''; ?>
	</div>
<?php if ($error = $this->getVar('error')) { ?>
	<div class="imnMessage imnError" role="alert"><?= $e($error); ?></div>
<?php } else { ?>
<?php if (sizeof($report['duplicate'])) { ?>
	<div class="imnMessage imnError" role="alert"><?= $e($report['message']); ?> <?= ImportMobilierNationalView::recordList($this->request, $report['duplicate']); ?></div>
<?php } elseif (!$report['ok']) { ?>
	<div class="imnMessage imnError" role="alert"><?= $e($report['message']); ?></div>
<?php } else { ?>
	<?= ImportMobilierNationalView::report($this->request, $report, false); ?>
	<?= caFormTag($this->request, 'Import', 'imnImport', 'ImportMobilierNational/Import', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
		<?= caHTMLHiddenInput('id', ['value' => (string)$this->getVar('id')]); ?>
		<button type="submit" class="imnButton"><?= $e(IdC::_t('Import this notice')); ?></button>
	</form>
<?php } ?>
<?php } ?>
</div>
