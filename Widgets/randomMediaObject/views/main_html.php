<?php
/** One object with a media: picture and name, both leading to the record */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$request = $this->getVar('request');
$object_id = $this->getVar('object_id');
global $g_ui_locale;
$french = (strpos((string)$g_ui_locale, 'fr') === 0);
?>
<div class="dashboardWidgetContentContainer" style="text-align:center; margin-right:20px;">
<?php if (!$object_id) { ?>
	<div><?= $e($french ? "Aucun objet avec média à montrer." : 'No object with a media to show.'); ?></div>
<?php } else {
	$url = caEditorUrl($request, 'ca_objects', (int)$object_id);
	$name = trim((string)$this->getVar('label')) ?: (string)$this->getVar('idno');
?>
	<div><a href="<?= $e($url); ?>" aria-label="<?= $e($name); ?>"><?= $this->getVar('image'); ?></a></div>
	<div style="font-weight:bold; font-size:13px; margin-top:3px;"><a href="<?= $e($url); ?>"><?= $e($name); ?></a></div>
<?php } ?>
</div>
