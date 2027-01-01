<?php
/**
 * Panel that edits the rich text of a record (CKEditor 4 of Providence), shown in caMediaPanel.
 * Variables: t_object (ca_objects or null), element (element code), error (text or null)
 */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$t_object = $this->getVar('t_object');
$element = (string)$this->getVar('element');
$error = $this->getVar('error');
?>
<div id="exRichTextPanel" class="exPanel">
	<a id="exRichTextClose" class="exClose" href="#" title="<?= $e(IdC::_t('Close')); ?>">&times;</a>
<?php if ($error || !$t_object) { ?>
	<p class="exError"><?= $e($error ?: IdC::_t('Record not found.')); ?></p>
	<script type="text/javascript">jQuery('#exRichTextClose').on('click', function(e) { e.preventDefault(); caMediaPanel.hidePanel(); });</script>
<?php } else {
	$update_url = caNavUrl($this->request, 'exemplaires', 'EtatDesCollections', 'Update', ['id' => (int)$t_object->getPrimaryKey()]);
?>
	<h2><?= $e(ca_metadata_elements::getElementLabel($element)); ?></h2>
	<form id="exRichTextForm" action="<?= $e($update_url); ?>" method="post">
		<textarea name="value" id="exRichTextValue" rows="15"><?= $e($t_object->get('ca_objects.'.$element)); ?></textarea>
		<div class="exPanelActions">
			<span id="exRichTextMessage"></span>
			<a id="exRichTextSave" class="exSave" href="#"><?= $e(IdC::_t('Save')); ?></a>
		</div>
	</form>
	<script type="text/javascript" src="<?= __CA_URL_ROOT__; ?>/assets/ck/ckeditor.js"></script>
	<script type="text/javascript">
		(function() {
			jQuery('#exRichTextClose').on('click', function(e) { e.preventDefault(); caMediaPanel.hidePanel(); });
			if (CKEDITOR.instances['exRichTextValue']) { CKEDITOR.instances['exRichTextValue'].destroy(true); }
			// allowedContent: true turns off the content filter of CKEditor, which drops the borders of a table
			// pasted from a spreadsheet when the browser writes them as inline CSS (Chrome) instead of border="1" (Firefox)
			CKEDITOR.replace('exRichTextValue', { allowedContent: true });
			var editor = CKEDITOR.instances['exRichTextValue'];
			// Pasting a spreadsheet range also pastes a bitmap of the range as a base64 image of several megabytes,
			// which makes the request larger than post_max_size: PHP then drops the whole POST. Images and
			// office leftovers are removed, the table is kept.
			editor.on('paste', function(evt) {
				var html = evt.data.dataValue || '';
				html = html.replace(/<img\b[^>]*>/gi, '');
				html = html.replace(/<!--\[if[\s\S]*?<!\[endif\]-->/gi, '');
				html = html.replace(/<style[\s\S]*?<\/style>/gi, '');
				html = html.replace(/<\/?(?:o|w|m|v):[^>]*>/gi, '');
				// Chrome writes "border-style:none" after the "border:... solid" shorthand of each cell: the last rule wins and the border disappears
				html = html.replace(/;?\s*border-width:\s*medium;\s*border-style:\s*none;\s*border-color:\s*currentcolor;\s*border-image:\s*initial/gi, '');
				evt.data.dataValue = html;
			});
			jQuery('#exRichTextSave').on('click', function(e) {
				e.preventDefault();
				editor.updateElement();
				var button = jQuery(this).css('pointer-events', 'none').css('opacity', 0.6);
				jQuery('#exRichTextMessage').removeClass('exError').text(<?= json_encode(IdC::_t('Saving…')); ?>);
				jQuery.ajax({ url: jQuery('#exRichTextForm').attr('action'), type: 'POST', dataType: 'text', data: { value: jQuery('#exRichTextValue').val() } })
					.done(function(text) { jQuery('#exRichTextMessage').text(text + ' ✓'); })
					.fail(function(xhr) { jQuery('#exRichTextMessage').addClass('exError').text((xhr && xhr.responseText) ? xhr.responseText : <?= json_encode(IdC::_t('Save failed')); ?>); })
					.always(function() { button.css('pointer-events', '').css('opacity', 1); });
			});
		})();
	</script>
<?php } ?>
</div>
