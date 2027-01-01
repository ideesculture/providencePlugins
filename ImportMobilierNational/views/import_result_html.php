<?php
/** Report of an import */
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/ImportMobilierNationalView.php');
$e = fn($text) => ImportMobilierNationalView::e($text);
$report = $this->getVar('report');
print ImportMobilierNationalView::style();
?>
<div class="imnPage">
	<h1><?= $e(IdC::_t('Mobilier national import')); ?></h1>
	<div class="imnMessage <?= $report['object_id'] ? 'imnOk' : 'imnError'; ?>" role="<?= $report['object_id'] ? 'status' : 'alert'; ?>"><?= $e($report['message']); ?>
		<?= $report['object_id'] ? ImportMobilierNationalView::recordLink($this->request, (int)$report['object_id'], IdC::_t('Open the record created')) : ImportMobilierNationalView::recordList($this->request, (array)$report['duplicate']); ?></div>
	<?= $report['object_id'] ? ImportMobilierNationalView::report($this->request, $report, true) : ''; ?>
	<p><a href="<?= $e($this->getVar('public_url')); ?>" target="_blank" rel="noopener"><?= $e(IdC::_t('Source notice')); ?></a> · <a href="<?= $e(caNavUrl($this->request, 'ImportMobilierNational', 'Import', 'Index')); ?>"><?= $e(IdC::_t('New search')); ?></a></p>
</div>
