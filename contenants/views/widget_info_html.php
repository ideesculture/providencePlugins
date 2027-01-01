<?php
/** Left column of the screens of the plugin */
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
?>
<style>
	.ctSide { padding: 12px 12px 20px 14px; font-size: 12px; color: #333; }
	#leftNav .ctSide h3, .ctSide h3 { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #555; margin: 18px 0 8px 0; padding: 0; border: 0; background: none; text-indent: 0; }
	#leftNav .ctSide h3:first-child, .ctSide h3:first-child { margin-top: 0; }
	.ctSide p { margin: 6px 0; color: #555; line-height: 1.4; }
	.ctSide .sideBig { font-size: 30px; line-height: 1; font-weight: bold; color: #1b6f7a; }
	.ctSide .sideStep { margin: 0 0 6px 0; padding-left: 10px; border-left: 2px solid #cfd8dc; color: #555; line-height: 1.4; }
</style>
<div class="ctSide">
	<?php // picture of the plugin, as the other tools of the menu have ?>
	<img class="sideIcon" src="<?= __CA_URL_ROOT__; ?>/app/plugins/contenants/assets/img/icon.png" alt="" style="display: block; width: 70%; max-width: 180px; height: auto; margin: 4px auto 16px auto;"/>
	<h3><?= $e(IdC::_t('Containers in the database')); ?></h3>
	<div class="sideBig"><?= (int)$this->getVar('count'); ?></div>
	<h3><?= $e(IdC::_t('How it works')); ?></h3>
	<div class="sideStep"><?= $e(IdC::_t('A container is an object record that carries the storage location.')); ?></div>
	<div class="sideStep"><?= $e(IdC::_t('Create the containers of an operation or a fonds in one go, from its record.')); ?></div>
	<div class="sideStep"><?= $e(IdC::_t('Put an object, or a set of objects, into a container from its record.')); ?></div>
	<div class="sideStep"><?= $e(IdC::_t('What it holds takes the location of the container, a few moments after each move.')); ?></div>
<?php if ($this->getVar('can_create')) { ?>
	<p><a href="<?= $e(caNavUrl($this->request, 'contenants', 'Contenants', 'Index')); ?>"><?= $e(IdC::_t('Create containers in series')); ?></a></p>
<?php } ?>
</div>
