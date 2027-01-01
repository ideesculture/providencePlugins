<?php
/** Consultations given back or refused, newest first */
$e = fn($text) => ConsultationView::e($text);
$rows = $this->getVar('rows'); $page = (int)$this->getVar('page'); $pages = (int)$this->getVar('pages'); $search = (string)$this->getVar('search');
$request = $this->request;
$url = fn(int $p) => caNavUrl($request, 'consultation', 'Consultation', 'Register', array_filter(['page' => $p, 'search' => $search], fn($v) => $v !== ''));
print ConsultationView::style();
?>
<div class="csPage">
	<h1><?= $e(IdC::_t('Register of the reading room')); ?></h1>
	<p class="csNav"><a href="<?= $e(caNavUrl($request, 'consultation', 'Consultation', 'Index')); ?>"><?= $e(IdC::_t('Back to the desk')); ?></a></p>
	<form method="get" action="<?= $e(caNavUrl($request, 'consultation', 'Consultation', 'Register')); ?>" class="csForm">
		<div class="csRow">
			<div class="csField"><label for="csSearch"><?= $e(IdC::_t('Document or reader')); ?></label><input type="text" id="csSearch" name="search" value="<?= $e($search); ?>"></div>
		</div>
		<button type="submit" class="csBtn"><?= $e(IdC::_t('Search')); ?></button>
	</form>
	<p class="csMuted"><?= $e(IdC::_t('%1 consultation(s)', (int)$this->getVar('total'))); ?></p>
<?php if (sizeof($rows)) { ?>
	<div class="csScroll"><table>
		<thead><tr><th><?= $e(IdC::_t('Document')); ?></th><th><?= $e(IdC::_t('Reader')); ?></th><th><?= $e(IdC::_t('Asked on')); ?></th><th><?= $e(IdC::_t('Taken out on')); ?></th><th><?= $e(IdC::_t('Given back on')); ?></th><th><?= $e(IdC::_t('Outcome')); ?></th></tr></thead>
		<tbody>
<?php foreach ($rows as $row) { ?>
		<tr><td><?= ConsultationView::document($request, $row); ?></td>
			<td><?= $row['anonymised'] ? "<span class='csMuted'>".$e(IdC::_t('Anonymous reader'))."</span>" : $e(Consultation::person($row)); ?></td>
			<td class="csDate"><?= $e(Consultation::date($row['requested_on'])); ?></td><td class="csDate"><?= $e(Consultation::date($row['out_on'], true)); ?></td><td class="csDate"><?= $e(Consultation::date($row['returned_on'], true)); ?></td>
			<td><?= ($row['state'] === 'refused') ? "<span class='csAlert'>".$e(IdC::_t('Refused'))."</span> ".$e($row['refusal_reason']) : $e(IdC::_t('Given back')); ?></td></tr>
<?php } ?>
		</tbody>
	</table></div>
<?php } ?>
<?php if ($pages > 1) { ?>
	<div class="csPager">
		<?= ($page > 1) ? "<a href='".$e($url($page - 1))."'>".$e(IdC::_t('Previous page'))."</a>" : ''; ?>
		<span><?= $e(IdC::_t('Page %1 of %2', $page, $pages)); ?></span>
		<?= ($page < $pages) ? "<a href='".$e($url($page + 1))."'>".$e(IdC::_t('Next page'))."</a>" : ''; ?>
	</div>
<?php } ?>
</div>
