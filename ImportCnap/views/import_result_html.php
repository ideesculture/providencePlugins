<?php
/** Report of an import */
require_once(__CA_APP_DIR__.'/plugins/ImportCnap/lib/ImportCnapView.php');
$e = fn($text) => ImportCnapView::e($text);
$report = $this->getVar('report');
print ImportCnapView::style();
?>
<div class="icnPage">
	<h1><?= $e(IdC::_t('Cnap import')); ?></h1>
	<div class="icnMessage <?= $report['object_id'] ? 'icnOk' : 'icnError'; ?>" role="<?= $report['object_id'] ? 'status' : 'alert'; ?>"><?= $e($report['message']); ?>
		<?= $report['object_id'] ? ImportCnapView::recordLink($this->request, (int)$report['object_id'], IdC::_t('Open the record created')) : ImportCnapView::recordList($this->request, (array)$report['duplicate']); ?></div>
	<?= $report['object_id'] ? ImportCnapView::report($this->request, $report, true) : ''; ?>
	<p><a href="<?= $e($this->getVar('public_url')); ?>" target="_blank" rel="noopener"><?= $e(IdC::_t('Source notice')); ?></a> · <a href="<?= $e(caNavUrl($this->request, 'ImportCnap', 'Import', 'Index')); ?>"><?= $e(IdC::_t('New search')); ?></a></p>
</div>
