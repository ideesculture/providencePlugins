<?php
/** exploration: page of the plans */
$settings = $this->getVar('settings');
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<div class="exPage">
	<h1><?= $e(IdC::_t('Visual exploration')); ?></h1>
	<p style="color:#444;"><?= $e(IdC::_t('The rooms drawn on the plans, coloured by their occupation. Click a room to see its objects and those to watch.')); ?></p>
	<?= ExplorationView::map($this->request, $this->getVar('engine'), $settings, ['id' => 'exMapPage', 'focus' => (int)$this->getVar('room')]); ?>
</div>
