<?php
/** Notices found at the Mobilier national */
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/ImportMobilierNationalView.php');
$e = fn($text) => ImportMobilierNationalView::e($text);
$results = $this->getVar('results');
$search = (string)$this->getVar('search');
print ImportMobilierNationalView::style();
?>
<div class="imnPage">
	<h1><?= $e(IdC::_t('Mobilier national import: results')); ?></h1>
	<?= ImportMobilierNationalView::searchForm($this->request, $search, IdC::_t('Inventory number, author or words to search for.')); ?>
<?php if ($error = $this->getVar('error')) { ?>
	<div class="imnMessage imnError" role="alert"><?= $e($error); ?></div>
<?php } elseif (!sizeof($results['notices'])) { ?>
	<p><?= $e(IdC::_t('No notice matches.')); ?></p>
<?php } else { ?>
	<?= ImportMobilierNationalView::pagination($this->request, $search, $results, (int)$this->getVar('per_page')); ?>
	<div class="imnScroll"><table>
		<tr><th class="imnNarrowHide"></th><th><?= $e(IdC::_t('Number')); ?></th><th><?= $e(IdC::_t('Denomination / title')); ?></th><th class="imnNarrowHide"><?= $e(IdC::_t('Author')); ?></th><th class="imnNarrowHide"><?= $e(IdC::_t('Date')); ?></th><th><?= $e(IdC::_t('In the base')); ?></th><th></th></tr>
<?php foreach ($results['notices'] as $notice) {
		$picture = ImportMobilierNationalSource::pictureUrl($this->getVar('media_base'), $notice['images'][0] ?? null);
		$authors = join(', ', array_map(fn($x) => trim(($x['first_name'] ?? '').' '.($x['last_name'] ?? '')), array_filter((array)($notice['authors'] ?? []), 'is_array')));
?>
		<tr>
			<td class="imnNarrowHide"><?= ($picture !== '') ? "<img src='".$e($picture)."' class='imnThumb' alt=''>" : ''; ?></td>
			<td><?= $e($notice['_number']); ?></td>
			<td><?= $e($notice['denomination'] ?? ''); ?><?= (($notice['title_or_designation'] ?? '') !== '') ? '<br><i>'.$e($notice['title_or_designation']).'</i>' : ''; ?></td>
			<td class="imnNarrowHide"><?= $e($authors); ?></td>
			<td class="imnNarrowHide"><?= $e(($notice['conception_year'] ?? '') ?: ($notice['period_name'] ?? '')); ?></td>
			<td><?= $notice['_existing'] ? $e(IdC::_t('yes')).' : '.ImportMobilierNationalView::recordLink($this->request, (int)$notice['_existing']['object_id'], IdC::_t('open')) : $e(IdC::_t('no')); ?></td>
			<td><a href="<?= $e(caNavUrl($this->request, 'ImportMobilierNational', 'Import', 'Details', ['id' => (string)($notice['inventory_id'] ?? '')])); ?>"><?= $e(IdC::_t('See the notice')); ?></a></td>
		</tr>
<?php } ?>
	</table></div>
	<?= ImportMobilierNationalView::pagination($this->request, $search, $results, (int)$this->getVar('per_page')); ?>
<?php } ?>
</div>
