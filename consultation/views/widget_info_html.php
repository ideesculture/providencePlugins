<?php
/** Left column of the screens of the plugin: its picture when there is one, and the counts of the desk */
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$counts = $this->getVar('counts') ?: [];
$icon = __CA_APP_DIR__.'/plugins/consultation/assets/img/icon.png';
?>
<style>
	.csSide { padding: 12px 12px 20px 14px; font-size: 12px; color: #333; }
	#leftNav .csSide h3, .csSide h3 { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #555; margin: 14px 0 4px 0; padding: 0; border: 0; background: none; text-indent: 0; }
	.csSide .sideBig { font-size: 30px; line-height: 1; font-weight: bold; color: #1b6f7a; }
</style>
<div class="csSide">
<?php if (file_exists($icon)) { ?>
	<img class="sideIcon" src="<?= __CA_URL_ROOT__; ?>/app/plugins/consultation/assets/img/icon.png" alt="" style="display: block; width: 70%; max-width: 180px; height: auto; margin: 4px auto 16px auto;"/>
<?php } ?>
	<h3><?= $e(IdC::_t('Requests to decide')); ?></h3><div class="sideBig"><?= (int)($counts['requested'] ?? 0); ?></div>
	<h3><?= $e(IdC::_t('To take out')); ?></h3><div class="sideBig"><?= (int)($counts['granted'] ?? 0); ?></div>
	<h3><?= $e(IdC::_t('In the reading room')); ?></h3><div class="sideBig"><?= (int)($counts['out'] ?? 0); ?></div>
</div>
