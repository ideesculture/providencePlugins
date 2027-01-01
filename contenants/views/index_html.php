<?php
/** Creation of containers in series, and the series already asked for */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES);
$context = $this->getVar('context');
$types = $this->getVar('types');
$settings = $this->getVar('settings');
$engine = $this->getVar('engine');
$jobs = $this->getVar('jobs');
$values = (array)$this->getVar('values');
$v = fn($key, $default='') => $e(array_key_exists($key, $values) ? $values[$key] : $default);
include(__DIR__.'/_style.php');
?>
<div class="ctPage">
<?php if ($context) { ?>
	<div class="ctMuted"><a href="<?= $e($context['url']); ?>">&larr; <?= $e(IdC::_t('Back to the record')); ?></a></div>
<?php } ?>
	<h1><?= $e(IdC::_t('Create containers in series')); ?></h1>
<?php if ($context) { ?>
	<p class="ctIntro"><?= $e(IdC::_t('Created for')); ?> : <strong><?= $e($context['label']); ?></strong></p>
<?php } ?>
	<?= caFormTag($this->request, 'Create', 'ctCreate', 'contenants/Contenants', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
	<?= caHTMLHiddenInput('context_table', ['value' => $context['table'] ?? '']).caHTMLHiddenInput('context_id', ['value' => (int)($context['id'] ?? 0)]); ?>
	<div class="ctForm">
		<div><label for="ctType"><?= $e(IdC::_t('Type')); ?></label>
			<select name="type" id="ctType">
<?php foreach ($types as $code => $name) { ?>				<option value="<?= $e($code); ?>"<?= (($values['type'] ?? '') === $code) ? ' selected' : ''; ?> data-spine="<?= in_array($code, $this->getVar('spine_types'), true) ? 1 : 0; ?>"><?= $e($name); ?></option>
<?php } ?>
			</select></div>
		<div><label for="ctPrefix"><?= $e(IdC::_t('Prefix')); ?></label><input type="text" name="prefix" id="ctPrefix" maxlength="40" value="<?= $v('prefix'); ?>" required></div>
		<div><label for="ctStart"><?= $e(IdC::_t('First number')); ?></label><input type="number" name="start" id="ctStart" min="0" value="<?= $v('start', 1); ?>" required></div>
		<div><label for="ctQuantity"><?= $e(IdC::_t('Quantity')); ?></label><input type="number" name="quantity" id="ctQuantity" min="1" max="<?= (int)$settings['series_max']; ?>" value="<?= $v('quantity', 10); ?>" required></div>
		<div class="ctWide ctMuted" id="ctPreview" data-digits="<?= (int)$settings['series_digits']; ?>" data-text="<?= $e(IdC::_t('The numbers will run from %1 to %2.', '%1', '%2')); ?>"></div>
<?php
	// models of the configuration: one fills the dimensions below, which stay editable
	$models = [];
	foreach ((array)$settings['models'] as $code => $model) {
		if (!is_array($model) || (trim((string)($model['label'] ?? '')) === '')) { continue; }
		$model_types = array_values(array_filter(array_map('strval', (array)($model['types'] ?? [])), 'strlen'));
		$models[] = ['label' => (string)$model['label'], 'types' => $model_types] + array_map(fn($k) => trim((string)($model[$k] ?? '')), ['height' => 'height', 'width' => 'width', 'depth' => 'depth', 'spine' => 'spine']);
	}
	if (sizeof($models)) { ?>
		<div class="ctWide"><label for="ctModel"><?= $e(IdC::_t('Model')); ?></label>
			<select id="ctModel"><option value=""><?= $e(IdC::_t('— none: dimensions typed in —')); ?></option>
<?php foreach ($models as $model) { ?>				<option data-types="<?= $e(join(',', $model['types'])); ?>" data-height="<?= $e($model['height']); ?>" data-width="<?= $e($model['width']); ?>" data-depth="<?= $e($model['depth']); ?>" data-spine="<?= $e($model['spine']); ?>"><?= $e($model['label']); ?></option>
<?php } ?>
			</select></div>
<?php } ?>
		<div><label for="ctHeight"><?= $e(IdC::_t('Height')); ?></label><input type="text" name="height" id="ctHeight" value="<?= $v('height'); ?>"></div>
		<div><label for="ctWidth"><?= $e(IdC::_t('Width')); ?></label><input type="text" name="width" id="ctWidth" value="<?= $v('width'); ?>"></div>
		<div><label for="ctDepth"><?= $e(IdC::_t('Depth')); ?></label><input type="text" name="depth" id="ctDepth" value="<?= $v('depth'); ?>"></div>
		<div id="ctSpineBox"><label for="ctSpine"><?= $e(IdC::_t('Spine thickness')); ?></label><input type="text" name="spine" id="ctSpine" value="<?= $v('spine'); ?>"></div>
		<div class="ctWide ctMuted"><?= $e(IdC::_t('Dimensions are optional. A number without unit is read in %1.', $settings['default_unit'])); ?></div>
		<div class="ctWide"><label for="ctLocation"><?= $e(IdC::_t('Storage location')); ?></label>
			<select name="location_id" id="ctLocation"><option value="0"><?= $e(IdC::_t('— none —')); ?></option>
<?php foreach ($this->getVar('locations') as $location_id => $path) { ?>				<option value="<?= (int)$location_id; ?>"<?= ((int)($values['location_id'] ?? 0) === (int)$location_id) ? ' selected' : ''; ?>><?= $e($path); ?></option>
<?php } ?>
			</select></div>
		<div class="ctWide"><button type="submit" class="ctButton"><?= $e(IdC::_t('Create')); ?></button></div>
	</div>
	</form>

<?php if (sizeof($jobs)) { ?>
	<h2><?= $e(IdC::_t('Last series')); ?></h2>
	<table>
		<tr><th><?= $e(IdC::_t('Series')); ?></th><th><?= $e(IdC::_t('Type')); ?></th><th></th><th></th></tr>
<?php foreach ($jobs as $job) {
		$p = $job['params'];
		$from = $engine->number((string)($p['prefix'] ?? ''), (int)($p['start'] ?? 0));
		$to = $engine->number((string)($p['prefix'] ?? ''), (int)($p['start'] ?? 0) + (int)$job['total'] - 1);
		$state = $job['error'] ? IdC::_t('stopped: %1', $job['error']) : ($job['finished_at'] ? IdC::_t('done') : IdC::_t('in progress'));
?>
		<tr><td><?= $e($from); ?> &rarr; <?= $e($to); ?></td><td><?= $e($types[$p['type'] ?? ''] ?? ($p['type'] ?? '')); ?></td>
			<td><?= $e(IdC::_t('%1 of %2 created', (int)$job['done'], (int)$job['total'])); ?></td>
			<td class="<?= ($job['finished_at'] && !$job['error']) ? '' : 'ctWait'; ?>"><?= $e($state); ?></td></tr>
<?php } ?>
	</table>
<?php } ?>
</div>
<script>
jQuery(function($) {
	function pad(n, digits) { n = String(n); while (n.length < digits) { n = '0' + n; } return n; }
	function refresh() {
		var box = $('#ctPreview'), prefix = $('#ctPrefix').val(), start = parseInt($('#ctStart').val(), 10), quantity = parseInt($('#ctQuantity').val(), 10);
		if (!prefix || isNaN(start) || isNaN(quantity) || quantity < 1) { box.text(''); return; }
		var digits = parseInt(box.data('digits'), 10);
		box.text(String(box.data('text')).replace('%1', prefix + pad(start, digits)).replace('%2', prefix + pad(start + quantity - 1, digits)));
	}
	function spine() { $('#ctSpineBox').toggle($('#ctType option:selected').data('spine') == 1); }
	$('#ctPrefix, #ctStart, #ctQuantity').on('input change', refresh);
	// only the models of the type chosen are offered; choosing one fills the four dimensions
	function models() {
		var type = $('#ctType').val(), list = $('#ctModel');
		list.find('option[data-types]').each(function() {
			var types = String($(this).data('types') || ''), fits = (types === '') || (types.split(',').indexOf(type) >= 0);
			$(this).prop('hidden', !fits).prop('disabled', !fits);
			if (!fits && this.selected) { list.val(''); }
		});
	}
	$('#ctModel').on('change', function() {
		var o = $(this).find('option:selected');
		if (!o.is('[data-types]')) { return; }
		$.each({ height: '#ctHeight', width: '#ctWidth', depth: '#ctDepth', spine: '#ctSpine' }, function(key, field) { $(field).val(String(o.data(key) === undefined ? '' : o.data(key))); });
	});
	$('#ctType').on('change', function() { spine(); models(); });
	refresh(); spine(); models();
});
</script>
