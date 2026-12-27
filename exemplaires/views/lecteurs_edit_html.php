<?php
/** A reader of the library: registration and changes */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$id = (int)$this->getVar('id'); $v = $this->getVar('values'); $errors = $this->getVar('errors'); $categories = $this->getVar('categories'); $warnings = $this->getVar('warnings');
$day = function($d) { $d = (string)$d; return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : $d; };
$field = function(string $key, string $label, string $value, string $hint='', string $class='') use ($e, $errors) {
	$bad = isset($errors[$key]);
	return "<label class='exReaderField {$class}".($bad ? ' exBad' : '')."'><span>".$e($label)."</span><input type='text' name='".$e($key)."' value='".$e($value)."'".($hint ? " placeholder='".$e($hint)."'" : '').">".($bad ? "<em>".$e($errors[$key])."</em>" : '')."</label>";
};
?>
<div class="exPage exReaders">
	<p><a href="<?= $e(caNavUrl($this->request, 'exemplaires', 'Lecteurs', 'Index')); ?>">‹ <?= $e(IdC::_t('Every reader')); ?></a></p>
	<h1><?= $e($id ? IdC::_t('Reader %1', trim(($v['lname'] ?? '').' '.($v['fname'] ?? ''))) : IdC::_t('Register a reader')); ?></h1>
<?php foreach((array)$warnings as $warning) { ?>
	<p class="exAlert"><?= $e($warning); ?></p>
<?php } ?>
<?php if ($id) { ?>
	<p class="exMuted"><?= $e(IdC::_t('Loans out now: %1.', (int)$this->getVar('loans_out'))); ?></p>
<?php } ?>
	<?= caFormTag($this->request, 'Save', 'exReaderForm', 'exemplaires/Lecteurs', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
		<input type="hidden" name="id" value="<?= $id; ?>">
		<div class="exReaderGrid">
			<?= $field('lname', IdC::_t('Name'), (string)($v['lname'] ?? '')); ?>
			<?= $field('fname', IdC::_t('First name'), (string)($v['fname'] ?? '')); ?>
			<?= $field('card', IdC::_t('Card number'), (string)($v['card'] ?? ''), '', 'exShort'); ?>
			<?= $field('email', IdC::_t('E-mail'), (string)($v['email'] ?? '')); ?>
			<label class="exReaderField"><span><?= $e(IdC::_t('Category')); ?></span><select name="category">
<?php foreach($categories as $code => $category) { ?>				<option value="<?= $e($code); ?>"<?= (((string)($v['category'] ?? '')) === (string)$code) ? ' selected' : ''; ?>><?= $e($category['label'].($category['quota'] ? ' ('.IdC::_t('%1 loans at a time', $category['quota']).')' : '')); ?></option>
<?php } ?>			</select></label>
			<?= $field('registered_on', IdC::_t('Registered on'), $day($v['registered_on'] ?? ''), '31/12/2027', 'exShort'); ?>
			<?= $field('subscribed_until', IdC::_t('Subscribed until'), $day($v['subscribed_until'] ?? ''), '31/12/2027', 'exShort'); ?>
			<label class="exReaderField exCheck"><input type="checkbox" name="blocked" value="1"<?= !empty($v['blocked']) ? ' checked' : ''; ?>> <span><?= $e(IdC::_t('Blocked: the desk is warned before lending')); ?></span></label>
			<?= $field('block_reason', IdC::_t('Reason for blocking'), (string)($v['block_reason'] ?? '')); ?>
			<label class="exReaderField exWide"><span><?= $e(IdC::_t('Note')); ?></span><textarea name="note" rows="3"><?= $e((string)($v['note'] ?? '')); ?></textarea></label>
		</div>
		<p><button type="submit" class="exSubmit"><?= $e($id ? IdC::_t('Save') : IdC::_t('Register')); ?></button></p>
	</form>
<?php if ($id) { ?>
	<?= caFormTag($this->request, 'Remove', 'exReaderRemove', 'exemplaires/Lecteurs', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
		<input type="hidden" name="id" value="<?= $id; ?>">
		<p class="exRemove"><button type="submit" class="exLink" onclick="return window.confirm(<?= $e(json_encode(IdC::_t('Remove this reader? His past loans are kept, without his name.'))); ?>);"><?= $e(IdC::_t('Remove this reader')); ?></button></p>
	</form>
<?php } ?>
</div>
