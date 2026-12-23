<?php
/**
 * Visual editor of a template: fields on the left, the document in the middle as a word processor
 * shows it, the actions at the bottom. Shown over the whole window.
 */
$template = $this->getVar('template');
$id = (int)$template['template_id'];
$samples = $this->getVar('samples');
$plugin_url = $this->getVar('plugin_url');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$url = fn(string $action, array $params=[]) => caNavUrl($this->request, 'documentTemplates', 'Templates', $action, ['template_id' => $id] + $params);
$form = fn(string $action, string $name) => caFormTag($this->request, $action, $name, 'documentTemplates/Templates', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]);
$settings = [
	'table' => $this->getVar('table'), 'catalogue' => $this->getVar('catalogue'), 'changes' => (int)$this->getVar('changes'), 'canUndo' => (bool)$this->getVar('can_undo'),
	'urls' => ['draft' => $url('DraftFile'), 'edit' => $url('Edit'), 'undo' => $url('Undo'), 'fields' => $url('Fields'), 'preview' => $url('Preview', ['draft' => 1])],
	'token' => caGenerateCSRFToken($this->request),
	'texts' => [
		'insert' => IdC::_t('Insert here'), 'replace' => IdC::_t('Replace the selection'), 'remove' => IdC::_t('Remove this field'), 'removeBlock' => IdC::_t('Remove this repeated part'),
		'noCaret' => IdC::_t('Click in the document to place the cursor.'), 'repeatNeedsRow' => IdC::_t('Place the cursor in a table row first.'), 'repeatInBlock' => IdC::_t('The cursor is already in a repeated part.'), 'noField' => IdC::_t('Choose a field in the list.'),
		'inText' => IdC::_t('Cursor in the text.'), 'inBlock' => IdC::_t('Cursor in the part repeated for each: %1.'), 'selection' => IdC::_t('Text selected: it will be replaced by the field.'),
		'severalParagraphs' => IdC::_t('The selection must stay inside one paragraph.'), 'inHeaderFooter' => IdC::_t('Cursor in the header or the footer.'),
		'chip' => IdC::_t('Field selected: %1'), 'fieldsOf' => IdC::_t('Fields: %1'), 'fieldsOfBlock' => IdC::_t('Fields of the repeated part: %1'),
		'repeatedFor' => IdC::_t('Repeated for each: %1'), 'loading' => IdC::_t('Loading the document…'), 'failed' => IdC::_t('The document could not be shown.'),
		'changes' => IdC::_t('%1 change(s) not saved yet'), 'noChanges' => IdC::_t('No change yet'), 'end' => IdC::_t('end'),
		'rowNeedsTable' => IdC::_t('Place the cursor in a table row first.'), 'notInBlock' => IdC::_t('A repeated part cannot stand inside another one.'),
		'chooseRecord' => IdC::_t('Choose a record for the preview.'), 'confirmDiscard' => IdC::_t('Drop every change made since the last saved version?'),
		'notePrompt' => IdC::_t('What changes in this version (optional)'), 'all' => IdC::_t('all'), 'asInDatabase' => IdC::_t('as linked'),
		'badWhere' => IdC::_t('Write the condition as field:value, without space.')
	]
];
?>
<style><?= file_get_contents(__DIR__.'/../assets/documentTemplatesEditor.css'); ?></style>
<div id="dtEditor">
	<div class="dteTop">
		<a class="dteBack" href="<?= $e($url('Form')); ?>">← <?= $e(IdC::_t('Back to the template')); ?></a>
		<span class="dteTitle"><?= $e($template['name']); ?></span>
		<span class="dteChanges" id="dteChanges"></span>
		<span class="dteSpacer"></span>
		<select id="dteRecord"><option value=""><?= $e(IdC::_t('Preview on…')); ?></option>
<?php foreach($samples as $record_id => $label) { ?><option value="<?= (int)$record_id; ?>"><?= $e($label); ?></option><?php } ?>
		</select>
		<button type="button" class="dteButton dteLight" id="dtePreview"><?= $e(IdC::_t('PDF preview')); ?></button>
		<?= $form('Discard', 'dteDiscardForm'); ?><input type="hidden" name="template_id" value="<?= $id; ?>"/><button type="submit" class="dteButton dteLight" id="dteDiscard"><?= $e(IdC::_t('Drop the changes')); ?></button></form>
		<?= $form('Publish', 'dtePublishForm'); ?><input type="hidden" name="template_id" value="<?= $id; ?>"/><input type="hidden" name="note" id="dteNote" value=""/><button type="submit" class="dteButton" id="dtePublish"><?= $e(IdC::_t('Save as a new version')); ?></button></form>
	</div>
	<div class="dteBody">
		<div class="dteFields">
			<div class="dteOptions" id="dteOptions" style="display:none;">
				<div class="dteOptionsTitle"><?= $e(IdC::_t('This repeated part')); ?></div>
				<label for="dteOptRelation"><?= $e(IdC::_t('Only the relationships')); ?></label><select id="dteOptRelation"></select>
				<label for="dteOptType"><?= $e(IdC::_t('Only the records of type')); ?></label><select id="dteOptType"></select>
				<label for="dteOptSort"><?= $e(IdC::_t('Sorted by')); ?></label>
				<span class="dteOptRow"><select id="dteOptSort"></select><select id="dteOptDirection"><option value=""><?= $e(IdC::_t('ascending')); ?></option><option value="desc"><?= $e(IdC::_t('descending')); ?></option></select></span>
				<label for="dteOptWhere"><?= $e(IdC::_t('Only when (field:value)')); ?></label><input type="text" id="dteOptWhere" placeholder="obj_situation:en_pret"/>
				<label class="dteOptCheck" id="dteOptChildrenLabel"><input type="checkbox" id="dteOptChildren"/> <?= $e(IdC::_t('Also the records placed under this one (rooms of an exhibition)')); ?></label>
				<button type="button" class="dteButton" id="dteOptApply"><?= $e(IdC::_t('Apply to this part')); ?></button>
			</div>
			<div class="dteFieldsTitle" id="dteFieldsTitle"></div>
			<input type="text" id="dteSearch" placeholder="<?= $e(IdC::_t('Search a field')); ?>"/>
			<div id="dteFieldList"></div>
		</div>
		<div class="dteStage" id="dteStage"><div id="dtePage" contenteditable="true" spellcheck="false"></div><div class="dteMessage" id="dteMessage"></div></div>
	</div>
	<div class="dteBottom">
		<span class="dteStatus" id="dteStatus"></span>
		<span class="dteSpacer"></span>
		<span class="dteRepeat">
			<label for="dteRepeatTable"><?= $e(IdC::_t('Repeat for each')); ?></label>
			<select id="dteRepeatTable"></select>
			<button type="button" class="dteButton dteLight" id="dteRepeatRow"><?= $e(IdC::_t('this table row')); ?></button>
			<button type="button" class="dteButton dteLight" id="dteRepeatBlock"><?= $e(IdC::_t('a new part here')); ?></button>
		</span>
		<button type="button" class="dteButton dteLight" id="dteUndo"><?= $e(IdC::_t('Undo the last change')); ?></button>
		<button type="button" class="dteButton dteDanger" id="dteRemove"></button>
		<button type="button" class="dteButton dteMain" id="dteInsert"></button>
	</div>
</div>
<script src="<?= $e($plugin_url); ?>/assets/thirdparty/jszip.min.js"></script>
<script src="<?= $e($plugin_url); ?>/assets/thirdparty/docx-preview.min.js"></script>
<script>var documentTemplatesEditorSettings = <?= json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script src="<?= $e($plugin_url); ?>/assets/documentTemplatesEditor.js?v=<?= (int)@filemtime(__DIR__.'/../assets/documentTemplatesEditor.js'); ?>"></script>
