<?php
/** Notices found at the Cnap */
require_once(__CA_APP_DIR__.'/plugins/ImportCnap/lib/ImportCnapView.php');
$e = fn($text) => ImportCnapView::e($text);
$results = $this->getVar('results');
$search = (string)$this->getVar('search');
print ImportCnapView::style();
?>
<div class="icnPage">
	<h1><?= $e(IdC::_t('Cnap import: results')); ?></h1>
	<?= ImportCnapView::searchForm($this->request, $search, IdC::_t('Inventory number, author or words to search for.')); ?>
<?php if ($error = $this->getVar('error')) { ?>
	<div class="icnMessage icnError" role="alert"><?= $e($error); ?></div>
<?php } elseif (!sizeof($results['notices'])) { ?>
	<p><?= $e(IdC::_t('No notice matches.')); ?></p>
<?php } else { ?>
	<?= ImportCnapView::pagination($this->request, $search, $results, (int)$this->getVar('per_page')); ?>
	<div class="icnScroll"><table>
		<tr><th class="icnNarrowHide"></th><th><?= $e(IdC::_t('Number')); ?></th><th><?= $e(IdC::_t('Denomination / title')); ?></th><th class="icnNarrowHide"><?= $e(IdC::_t('Author')); ?></th><th class="icnNarrowHide"><?= $e(IdC::_t('Date')); ?></th><th><?= $e(IdC::_t('In the base')); ?></th><th></th></tr>
<?php foreach ($results['notices'] as $notice) {
		$a = $notice['_source']['ua']['artwork'] ?? [];
		$picture = ImportCnapSource::pictureUrl($notice['_source']['ua']['medias'][0] ?? ($a['medias'][0] ?? null), 300);
?>
		<tr>
			<td class="icnNarrowHide"><?= ($picture !== '') ? "<img src='".$e($picture)."' class='icnThumb' alt=''>" : ''; ?></td>
			<td><?= $e($notice['_number']); ?></td>
			<td><?= $e($a['domain_deno'] ?? ''); ?><?= (($a['title_notice'] ?? '') !== '') ? '<br><i>'.$e($a['title_notice']).'</i>' : ''; ?></td>
			<td class="icnNarrowHide"><?= $e($a['authors_notice'] ?? ''); ?></td>
			<td class="icnNarrowHide"><?= $e($a['date_creation'] ?? ''); ?></td>
			<td><?= $notice['_existing'] ? $e(IdC::_t('yes')).' : '.ImportCnapView::recordLink($this->request, (int)$notice['_existing']['object_id'], IdC::_t('open')) : $e(IdC::_t('no')); ?></td>
			<td><a href="<?= $e(caNavUrl($this->request, 'ImportCnap', 'Import', 'Details', ['id' => (string)($notice['_id'] ?? '')])); ?>"><?= $e(IdC::_t('See the notice')); ?></a></td>
		</tr>
<?php } ?>
	</table></div>
	<?= ImportCnapView::pagination($this->request, $search, $results, (int)$this->getVar('per_page')); ?>
<?php } ?>
</div>
