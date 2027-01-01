<?php
/** Saturated storage locations: rate, path, what is left */
$rows = $this->getVar('rows');
$nodes = $this->getVar('nodes');
$request = $this->getVar('request');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?>
<div class="dashboardWidgetContentContainer">
<?php if (!sizeof($rows)) { ?>
	<div style="font-size:12px;"><?= $e(occupationWidget::text('No storage location is saturated.')); ?></div>
<?php } else { ?>
	<table style="width:100%;border-collapse:collapse;font-size:12px;">
<?php foreach ($rows as $node) { $left = $node['capacity'] - $node['occupied']; ?>
		<tr>
			<td style="padding:3px 8px 3px 0;white-space:nowrap;"><span style="background:#b3261e;color:#fff;border-radius:3px;font-weight:bold;padding:1px 6px;"><?= $e(Occupation::number(round($node['percent'], 1))); ?> %</span></td>
			<td style="padding:3px 0;"><a href="<?= $e(caNavUrl($request, 'occupation', 'Occupation', 'Index')); ?>#ocLoc<?= (int)$node['id']; ?>"><?= $e(Occupation::path($nodes, $node['id'])); ?></a></td>
			<td style="padding:3px 0 3px 8px;text-align:right;white-space:nowrap;"><?= $e(($left >= 0) ? occupationWidget::text('%1 left', OccupationView::quantity($left, $node['unit'])) : occupationWidget::text('%1 over the capacity', OccupationView::quantity(-$left, $node['unit']))); ?></td>
		</tr>
<?php } ?>
	</table>
<?php } ?>
	<div style="margin-top:6px;font-size:11px;"><a href="<?= $e(caNavUrl($request, 'occupation', 'Occupation', 'Index')); ?>"><?= $e(occupationWidget::text('All the storage locations')); ?></a></div>
</div>
