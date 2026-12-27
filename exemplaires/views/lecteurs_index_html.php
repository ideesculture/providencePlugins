<?php
/** Readers of the library: list and search */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$rows = $this->getVar('rows'); $total = (int)$this->getVar('total'); $q = (string)$this->getVar('q'); $page = (int)$this->getVar('page'); $per_page = (int)$this->getVar('per_page');
$categories = $this->getVar('categories');
$day = fn($d) => $d ? date('d/m/Y', strtotime((string)$d)) : '';
$today = date('Y-m-d'); $last = max(1, (int)ceil($total / $per_page));
$url = fn(int $p) => caNavUrl($this->request, 'exemplaires', 'Lecteurs', 'Index').'?'.http_build_query(array_filter(['q' => $q, 'page' => ($p > 1) ? $p : null], fn($v) => ($v !== null) && ($v !== '')));
?>
<div class="exPage exReaders">
	<h1><?= $e(IdC::_t('Readers')); ?></h1>
	<p class="exMuted"><?= $e(IdC::_t('People who borrow copies or consult documents in the reading room. A reader is found at the lending desk by card number or by name.')); ?></p>
	<div class="exBar">
		<form method="get" action="<?= $e(caNavUrl($this->request, 'exemplaires', 'Lecteurs', 'Index')); ?>">
			<label><?= $e(IdC::_t('Card number, name or e-mail')); ?> <input type="text" name="q" value="<?= $e($q); ?>"></label>
			<button type="submit" class="exSubmit"><?= $e(IdC::_t('Search')); ?></button>
<?php if ($q !== '') { ?>			<a href="<?= $e(caNavUrl($this->request, 'exemplaires', 'Lecteurs', 'Index')); ?>"><?= $e(IdC::_t('Show every reader')); ?></a>
<?php } ?>		</form>
		<a class="exSubmit" href="<?= $e(caNavUrl($this->request, 'exemplaires', 'Lecteurs', 'Edit')); ?>"><?= $e(IdC::_t('Register a reader')); ?></a>
	</div>
<?php if (!$total) { ?>
	<p><?= $e(($q !== '') ? IdC::_t('No reader matches this search.') : IdC::_t('No reader is registered yet.')); ?></p>
<?php } else { ?>
	<p><strong><?= $e(IdC::_t('%1 reader(s).', $total)); ?></strong></p>
	<table>
		<thead><tr><th scope="col"><?= $e(IdC::_t('Card')); ?></th><th scope="col"><?= $e(IdC::_t('Name')); ?></th><th scope="col"><?= $e(IdC::_t('Category')); ?></th><th scope="col"><?= $e(IdC::_t('Subscribed until')); ?></th><th scope="col"><?= $e(IdC::_t('Loans out')); ?></th><th scope="col"><?= $e(IdC::_t('Situation')); ?></th></tr></thead>
		<tbody>
<?php	foreach($rows as $row) {
			$state = [];
			if ((int)$row['blocked']) { $state[] = IdC::_t('blocked'); }
			if ($row['subscribed_until'] && ((string)$row['subscribed_until'] < $today)) { $state[] = IdC::_t('subscription ended'); }
			$quota = (int)($categories[(string)$row['category']]['quota'] ?? 0);
			if ($quota && ((int)$row['loans_out'] >= $quota)) { $state[] = IdC::_t('limit reached'); }
?>
			<tr>
				<td><a href="<?= $e(caNavUrl($this->request, 'exemplaires', 'Lecteurs', 'Edit', ['id' => (int)$row['user_id']])); ?>"><?= $e($row['user_name']); ?></a></td>
				<td><?= $e(trim($row['lname'].' '.$row['fname'])); ?></td>
				<td><?= $e($categories[(string)$row['category']]['label'] ?? $row['category']); ?></td>
				<td><?= $e($day($row['subscribed_until'])); ?></td>
				<td><?= (int)$row['loans_out']; ?><?= $quota ? ' / '.$quota : ''; ?></td>
				<td><?= sizeof($state) ? '<span class="exAlert">'.$e(join(', ', $state)).'</span>' : ''; ?></td>
			</tr>
<?php	} ?>
		</tbody>
	</table>
<?php	if ($last > 1) { ?>
	<p class="exPager"><?php if ($page > 1) { ?><a href="<?= $e($url($page - 1)); ?>">‹ <?= $e(IdC::_t('Previous page')); ?></a> <?php } ?><span class="exMuted"><?= $e(IdC::_t('Page %1 of %2', min($page, $last), $last)); ?></span><?php if ($page < $last) { ?> <a href="<?= $e($url($page + 1)); ?>"><?= $e(IdC::_t('Next page')); ?> ›</a><?php } ?></p>
<?php	}
} ?>
</div>
