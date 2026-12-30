<?php
/** Follow-up widget: one line per view, its count, and how many rows are late */
$views = $this->getVar('views');
$request = $this->getVar('request');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?>
<div class="dashboardWidgetContentContainer">
	<table style="width:100%;border-collapse:collapse;font-size:12px;">
<?php foreach($views as $code => $view) { ?>
		<tr>
			<td style="padding:3px 8px 3px 0;text-align:right;font-weight:bold;font-size:15px;width:38px;"><?= $view['ok'] ? (int)$view['rows'] : '?'; ?></td>
			<td style="padding:3px 0;"><a href="<?= $e(caNavUrl($request, 'trackingViews', 'Views', 'Show', ['view' => $code])); ?>"><?= $e($view['label']); ?></a></td>
			<td style="padding:3px 0;text-align:right;white-space:nowrap;"><?php if (!empty($view['late'])) { ?><span style="background:#b3261e;color:#fff;border-radius:10px;font-size:11px;padding:1px 8px;"><?= $e(trackingViewsWidget::text('%1 late', (int)$view['late'])); ?></span><?php } ?></td>
		</tr>
<?php } ?>
	</table>
	<div style="margin-top:6px;font-size:11px;"><a href="<?= $e(caNavUrl($request, 'trackingViews', 'Views', 'Index')); ?>"><?= $e(trackingViewsWidget::text('The whole follow-up')); ?></a></div>
</div>
