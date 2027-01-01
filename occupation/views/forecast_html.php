<?php
/** Forecast at a date: taken today + entries announced - exits planned */
$e = fn($text) => OccupationView::e($text);
$engine = $this->getVar('engine');
$forecast = $this->getVar('forecast');
$nodes = $forecast['nodes'];
$day = (int)$this->getVar('day');
$date = sprintf('%02d/%02d/%04d', $day % 100, intdiv($day, 100) % 100, intdiv($day, 10000));
$iso = sprintf('%04d-%02d-%02d', intdiv($day, 10000), intdiv($day, 100) % 100, $day % 100);
$last = (int)$this->getVar('last_full_run');
$words = ['ok' => IdC::_t('room left'), 'warning' => IdC::_t('to watch'), 'alert' => IdC::_t('saturated')];
$show_day = fn($d) => $d ? sprintf('%02d/%02d/%04d', $d % 100, intdiv($d, 100) % 100, intdiv($d, 10000)) : IdC::_t('no date');
$record = fn(array $row) => "<a href='".$e(caEditorUrl($this->request, $row['table'], (int)$row['id']))."'>".$e($row['idno'] !== '' ? $row['idno'] : '#'.$row['id'])."</a>".((($row['number'] ?? '') !== '') ? ' · '.$e($row['number']) : '')." <span class='ocMuted'>".$e($row['name'])."</span>";
$amount = fn(array $row) => (($row['quantity'] !== null) && ($row['unit'] !== '')) ? OccupationView::quantity((float)$row['quantity'], $row['unit']) : IdC::_t('no quantity');
// rows of the table: the locations that have a unit, in the order of the tree
$rows = [];
$without_unit = Occupation::withoutUnit($nodes);
$hidden = sizeof($without_unit);
$walk = function(array $ids, int $depth) use (&$walk, &$rows, $without_unit, $nodes) {
	foreach ($ids as $id) {
		// a branch where no unit is filled in has nothing to forecast: it is counted, not listed
		if (isset($without_unit[$id])) { continue; }
		$rows[] = [$id, $depth];
		if ($depth < 30) { $walk($nodes[$id]['children'], $depth + 1); }
	}
};
$walk(Occupation::top($nodes), 0);
$entries_list = function(string $title, string $explanation, array $list, int $total) use ($e, $record, $amount, $show_day, $nodes) {
	if (!$total) { return; }
?>
	<h2><?= $e($title); ?> (<?= (int)$total; ?>)</h2>
	<p class="ocMuted"><?= $e($explanation); ?><?= ($total > sizeof($list)) ? ' '.$e(IdC::_t('%1 of them belong to records you may not read and are not named.', $total - sizeof($list))) : ''; ?></p>
<?php if (sizeof($list)) { ?>
	<div class="ocScroll"><table>
		<tr><th><?= $e(IdC::_t('Record')); ?></th><th><?= $e(IdC::_t('Planned for')); ?></th><th class="ocNumber"><?= $e(IdC::_t('Announced')); ?></th><th><?= $e(IdC::_t('Location aimed at')); ?></th></tr>
<?php foreach ($list as $row) { ?>
		<tr><td><?= $record($row); ?></td><td><?= $e($show_day((int)$row['planned'])); ?></td><td class="ocNumber"><?= $e($amount($row)); ?></td><td><?= isset($nodes[(int)$row['location_id']]) ? $e(Occupation::path($nodes, (int)$row['location_id'])) : ''; ?></td></tr>
<?php } ?>
	</table></div>
<?php }
};
print OccupationView::style();
?>
<div class="ocPage">
	<p class="ocMuted"><a href="<?= $e(caNavUrl($this->request, 'occupation', 'Occupation', 'Index')); ?>">&larr; <?= $e(IdC::_t('Occupation of the stores')); ?></a></p>
	<h1><?= $e(IdC::_t('Forecast on %1', $date)); ?></h1>
	<p class="ocMuted"><?= $e(IdC::_t('Taken today, plus the entries announced up to that date, minus the exits planned up to that date. An entry received is no longer announced: only its containers count, in what is taken.')); ?></p>
	<p class="ocMuted"><?= $e($last ? IdC::_t('Last full computation: %1.', date('d/m/Y H:i', $last)) : IdC::_t('The full computation has not run yet.')); ?></p>
<?php if ($this->getVar('refused')) { ?>
	<div class="ocMessage" role="alert"><?= $e(IdC::_t('The date typed is not a date from today on: the forecast is shown on %1.', $date)); ?></div>
<?php } ?>
<?php if (!$this->getVar('has_entries')) { ?>
	<div class="ocMessage" role="alert"><?= $e(IdC::_t('The entrees plugin, which holds the entries announced, is not enabled: no entry is counted.')); ?></div>
<?php } ?>
	<form class="ocForm" method="get" action="<?= $e(caNavUrl($this->request, 'occupation', 'Occupation', 'Forecast')); ?>">
		<label for="ocForecastDate"><?= $e(IdC::_t('Date of the forecast')); ?></label>
		<input type="date" id="ocForecastDate" name="date" value="<?= $e($iso); ?>" min="<?= $e(date('Y-m-d')); ?>" required>
		<button type="submit" class="ocButton"><?= $e(IdC::_t('Show')); ?></button>
	</form>
<?php
	// shortcuts: the usual horizons, and the date at which every entry announced is counted
	$url = fn(int $d) => caNavUrl($this->request, 'occupation', 'Occupation', 'Forecast', ['date' => sprintf('%04d-%02d-%02d', intdiv($d, 10000), intdiv($d, 100) % 100, $d % 100)]);
	$links = [];
	foreach ([3 => IdC::_t('in 3 months'), 6 => IdC::_t('in 6 months'), 12 => IdC::_t('in 1 year')] as $months => $label) { $links[] = [(int)date('Ymd', strtotime("+{$months} months")), $label]; }
	if ($horizon = (int)$this->getVar('horizon')) { $links[] = [$horizon, IdC::_t('up to the last entry announced (%1)', $show_day($horizon))]; }
?>
	<p class="ocMuted"><?= $e(IdC::_t('See the forecast')); ?> :
<?php foreach ($links as $i => [$d, $label]) { ?>
		<?= $i ? ' · ' : ''; ?><?php if ($d === $day) { ?><strong><?= $e($label); ?></strong><?php } else { ?><a href="<?= $e($url($d)); ?>"><?= $e($label); ?></a><?php } ?>
<?php } ?>
	</p>
<?php if ($forecast['undated'] > 0) { ?>
	<div class="ocMessage"><?= $e(IdC::_t('%1 entry(ies) counted have no planned date: they are counted from today.', (int)$forecast['undated'])); ?></div>
<?php } ?>

	<h2><?= $e(IdC::_t('Storage locations')); ?></h2>
<?php if (!sizeof($rows)) { ?>
	<p><?= $e(IdC::_t('No storage location.')); ?></p>
<?php } else { ?>
	<div class="ocScroll"><table>
		<thead><tr><th><?= $e(IdC::_t('Storage location')); ?></th><th class="ocNumber ocNarrowHide"><?= $e(IdC::_t('Taken today')); ?></th><th class="ocNumber"><?= $e(IdC::_t('Entries announced')); ?></th><th class="ocNumber"><?= $e(IdC::_t('Exits planned')); ?></th><th class="ocNumber"><?= $e(IdC::_t('Forecast')); ?></th><th class="ocNumber ocNarrowHide"><?= $e(IdC::_t('Capacity')); ?></th><th><?= $e(IdC::_t('Forecast rate')); ?></th></tr></thead>
		<tbody>
<?php foreach ($rows as [$id, $depth]) { $node = $nodes[$id]; $unit = $node['unit']; $q = fn($v) => OccupationView::quantity((float)$v, $unit); ?>
		<tr><td style="padding-left:<?= 8 + min($depth, 8) * 16; ?>px;"><a href="<?= $e(caEditorUrl($this->request, 'ca_storage_locations', $id)); ?>"><?= $e($node['name']); ?></a></td>
<?php if ($unit === '') { ?>
			<td colspan="6" class="ocMuted"><?= $e($node['mixed'] ? IdC::_t('gathers linear metres and cubic metres: no overall rate') : IdC::_t('unit not filled in')); ?></td>
<?php } else { ?>
			<td class="ocNumber ocNarrowHide"><?= $e($q($node['occupied'])); ?></td>
			<td class="ocNumber"><?= ($node['incoming'] > 0) ? '+ '.$e($q($node['incoming'])) : ''; ?></td>
			<td class="ocNumber"><?= ($node['outgoing'] > 0) ? '− '.$e($q($node['outgoing'])) : ''; ?></td>
			<td class="ocNumber"><strong><?= $e($q($node['forecast'])); ?></strong></td>
			<td class="ocNumber ocNarrowHide"><?= ($node['capacity'] !== null) ? $e($q($node['capacity'])) : ''; ?></td>
			<td><?php if ($node['mixed']) { ?><span class="ocMuted"><?= $e(IdC::_t('gathers linear metres and cubic metres: no overall rate')); ?></span><?php } elseif ($node['forecast_percent'] !== null) { $level = $engine->level($node['forecast_percent']); ?><span class="ocPercent"><?= $e(Occupation::number(round($node['forecast_percent'], 1))); ?> %</span> <span class="ocTag ocTag-<?= $level; ?>"><?= $e($words[$level]); ?></span><?php if ($node['forecast'] > $node['capacity']) { ?> <?= $e(IdC::_t('%1 over the capacity', $q($node['forecast'] - $node['capacity']))); ?><?php } ?><?php } else { ?><span class="ocMuted"><?= $e(($node['capacity_state'] === 'partial') ? IdC::_t('partial capacity: no rate') : IdC::_t('capacity not filled in')); ?></span><?php } ?></td>
<?php } ?>
		</tr>
<?php } ?>
		</tbody>
	</table></div>
<?php } ?>
<?php if ($hidden > 0) { ?>
	<p class="ocMuted"><?= $e(IdC::_t('%1 branch(es) of locations without a unit are not listed.', $hidden)); ?> <a href="<?= $e(caNavUrl($this->request, 'occupation', 'Occupation', 'NoUnit')); ?>"><?= $e(IdC::_t('See these locations')); ?></a></p>
<?php } ?>

<?php
$entries_list(IdC::_t('Entries to be placed'), IdC::_t('These entries are announced up to that date without a location aimed at: they are added to no location.'), $forecast['unplaced'], $forecast['unplaced_total']);
$entries_list(IdC::_t('Entries in another unit than their location'), IdC::_t('The unit announced is not that of the location aimed at: these entries are not added.'), $forecast['other_unit'], $forecast['other_unit_total']);
$entries_list(IdC::_t('Entries without quantity'), IdC::_t('These entries are announced up to that date without a quantity or without a unit: nothing can be added.'), $forecast['unquantified'], $forecast['unquantified_total']);
$entries_list(IdC::_t('Entries counted'), IdC::_t('Announced up to that date, with a quantity and a location in the same unit.'), $forecast['counted'], $forecast['counted_total']);
$entries_list(IdC::_t('Entries planned after that date'), IdC::_t('Not counted in this forecast.'), $forecast['later'], $forecast['later_total']);
?>
<?php if ($forecast['exits_total'] > 0) { ?>
	<h2><?= $e(IdC::_t('Exits planned')); ?> (<?= (int)$forecast['exits_total']; ?>)</h2>
	<p class="ocMuted"><?= $e(IdC::_t('Records whose planned exit falls up to that date: their containers leave the location they are in. A container that holds records to dispose of frees its place only when all it holds is due. A container held in a container that stays is not counted.')); ?></p>
<?php if (sizeof($forecast['exits'])) { ?>
	<div class="ocScroll"><table>
		<tr><th><?= $e(IdC::_t('Record')); ?></th><th><?= $e(IdC::_t('Exit planned on')); ?></th><th class="ocNumber"><?= $e(IdC::_t('Containers')); ?></th><th class="ocNumber"><?= $e(IdC::_t('Freed')); ?></th></tr>
<?php foreach ($forecast['exits'] as $row) { $parts = []; foreach (['m3', 'ml'] as $unit) { if ($row[$unit] > 0) { $parts[] = OccupationView::quantity($row[$unit], $unit); } } ?>
		<tr><td><?= $record($row); ?></td><td><?= $e($show_day((int)$row['day'])); ?></td><td class="ocNumber"><?= (int)$row['containers']; ?></td><td class="ocNumber"><?= $e(join(' · ', $parts)); ?></td></tr>
<?php } ?>
	</table></div>
<?php } ?>
<?php } ?>
</div>
