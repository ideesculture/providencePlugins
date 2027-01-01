<?php
/** The entries announced, then the entries received */
$e = fn($text) => EntreesView::e($text);
$announced = $this->getVar('announced');
$received = $this->getVar('received');
$arrived = $this->getVar('arrived');
$block_totals = $this->getVar('block_totals');
$locations = $this->getVar('locations');
$engine = $this->getVar('engine');
$record = function(array $entry) use ($e) {
	return "<a href='".$e(caEditorUrl($this->request, $entry['table'], (int)$entry['id']))."'>".$e($entry['idno'] !== '' ? $entry['idno'] : '#'.$entry['id'])."</a>"
		.(($entry['number'] !== '') ? ' · '.$e($entry['number']) : '')."<br><span class='enMuted'>".$e($entry['name'])."</span>";
};
$amount = fn(array $entry) => EntreesView::amount([$entry['unit'] ?: 'm3' => ($entry['unit'] !== '') ? (float)$entry['quantity'] : 0.0, 'containers' => (int)$entry['containers']]);
print EntreesView::style();
?>
<div class="enPage">
	<h1><?= $e(IdC::_t('Entries announced and received')); ?></h1>
	<p class="enMuted"><?= $e(IdC::_t('An entry is announced while its date of reception is empty, and received once it is filled. An announced entry counts in the forecast of the stores, not in their occupation; once received, only its containers count.')); ?></p>
<?php if (!$this->getVar('has_occupation')) { ?>
	<div class="enMessage" role="alert"><?= $e(IdC::_t('The occupation plugin, which measures the containers, is not enabled: nothing is compared.')); ?></div>
<?php } ?>

	<h2><?= $e(IdC::_t('Announced (%1)', sizeof($announced))); ?></h2>
<?php if (!sizeof($announced)) { ?>
	<p><?= $e(IdC::_t('No entry.')); ?></p>
<?php } else { ?>
	<div class="enScroll"><table>
		<thead><tr><th><?= $e(IdC::_t('Record')); ?></th><th class="enNarrowHide"><?= $e(IdC::_t('Handed over by')); ?></th><th><?= $e(IdC::_t('Planned for')); ?></th><th class="enNumber"><?= $e(IdC::_t('Announced')); ?></th><th><?= $e(IdC::_t('Location aimed at')); ?></th></tr></thead>
		<tbody>
<?php foreach ($announced as $entry) { ?>
		<tr><td><?= $record($entry); ?></td><td class="enNarrowHide"><?= $e($entry['giver']); ?></td>
			<td><?= $entry['planned'] ? $e(Entrees::date($entry['planned'])) : "<span class='enFlag'>".$e(IdC::_t('no date'))."</span>"; ?></td>
			<td class="enNumber"><?= (($text = $amount($entry)) !== '') ? $e($text) : "<span class='enFlag'>".$e(IdC::_t('no quantity'))."</span>"; ?></td>
			<td><?= $entry['location_id'] ? $e($locations[$entry['location_id']] ?? '') : "<span class='enFlag'>".$e(IdC::_t('to be placed'))."</span>"; ?></td></tr>
<?php } ?>
		</tbody>
	</table></div>
<?php } ?>

	<h2><?= $e(IdC::_t('Received (%1)', (int)$this->getVar('total_received'))); ?></h2>
<?php if (!sizeof($received)) { ?>
	<p><?= $e(IdC::_t('No entry.')); ?></p>
<?php } else { ?>
<?php if ((int)$this->getVar('total_received') > sizeof($received)) { ?>
	<p class="enMuted"><?= $e(IdC::_t('The %1 latest are listed.', sizeof($received))); ?></p>
<?php } ?>
	<div class="enScroll"><table>
		<thead><tr><th><?= $e(IdC::_t('Record')); ?></th><th class="enNarrowHide"><?= $e(IdC::_t('Handed over by')); ?></th><th><?= $e(IdC::_t('Received on')); ?></th><th class="enNumber"><?= $e(IdC::_t('Announced')); ?></th><th class="enNumber"><?= $e(IdC::_t('Received')); ?></th><th class="enNumber"><?= $e(IdC::_t('Difference')); ?></th></tr></thead>
		<tbody>
<?php $seen = []; foreach ($received as $entry) {
	$key = $entry['table'].':'.$entry['id']; $measure = $arrived[$key] ?? null; $block = ($entry['line'] > 0);
	// a block is compared once, for the record as a whole, on its first line
	$compare = $measure && (!$block || !isset($seen[$key])); $seen[$key] = true;
	$totals = $block ? $block_totals[$key] : ['m3' => ($entry['unit'] === 'm3') ? (float)$entry['quantity'] : 0.0, 'ml' => ($entry['unit'] === 'ml') ? (float)$entry['quantity'] : 0.0, 'containers' => (int)$entry['containers']];
?>
		<tr><td><?= $record($entry); ?></td><td class="enNarrowHide"><?= $e($entry['giver']); ?></td><td><?= $e(Entrees::date($entry['received'])); ?></td>
			<td class="enNumber"><?= $e($amount($entry)); ?></td>
			<td class="enNumber"><?= $compare ? $e(EntreesView::arrivedText($totals, $measure)).($block ? "<br><span class='enMuted'>".$e(IdC::_t('whole record, against %1 announced', EntreesView::amount($totals) ?: '0'))."</span>" : '') : ($block && $measure ? "<span class='enMuted'>".$e(IdC::_t('see above'))."</span>" : ''); ?></td>
			<td class="enNumber"><?= $compare ? $e(EntreesView::difference($totals, $measure)) : ''; ?></td></tr>
<?php } ?>
		</tbody>
	</table></div>
<?php } ?>
</div>
