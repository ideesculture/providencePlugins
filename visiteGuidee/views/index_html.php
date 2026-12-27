<?php
/** The lessons of the guided tour, by group */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$lessons = $this->getVar('lessons'); $groups = $this->getVar('groups');
$by_group = [];
foreach($lessons as $code => $lesson) { $by_group[(string)($lesson['groupe'] ?? '')][$code] = $lesson; }
foreach(array_keys($by_group) as $g) { if (!isset($groups[$g])) { $groups[$g] = ($g !== '') ? $g : IdC::_t('Other lessons'); } }
?>
<style>
	.vgPage { padding: 10px 20px 60px 20px; font-size: 13px; line-height: 1.45; }
	.vgPage h1 { font-size: 20px; margin: 4px 0 8px 0; } .vgPage h2 { font-size: 15px; margin: 24px 0 8px 0; }
	.vgMuted { color: #555; }
	.vgList { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 10px; }
	.vgList li { border: 1px solid #ddd; border-radius: 4px; padding: 10px 12px; background: #fff; }
	.vgList a.vgTitle { font-weight: bold; font-size: 14px; text-decoration: none; }
	.vgList p { margin: 4px 0 6px 0; color: #444; }
	.vgList small { color: #666; }
</style>
<div class="vgPage">
	<h1><?= $e(IdC::_t('Guided tour')); ?></h1>
	<p class="vgMuted"><?= $e(IdC::_t('Each lesson plays in the application itself: the pointer acts, the banner explains. The records a lesson creates are fictitious and stay in the database.')); ?></p>
<?php foreach($groups as $group => $title) { if (!sizeof($by_group[$group] ?? [])) { continue; } ?>
	<h2><?= $e($title); ?></h2>
	<ul class="vgList">
<?php	foreach($by_group[$group] as $code => $lesson) { $url = caNavUrl($this->request, 'visiteGuidee', 'Visite', 'Jouer', ['lecon' => $code]); ?>
		<li>
			<a class="vgTitle" href="<?= $e($url); ?>"><?= $e($lesson['titre']); ?></a>
			<p><?= $e($lesson['resume'] ?? ''); ?></p>
			<small><?= $e(trim(($lesson['metier'] ?? '').' · '.IdC::_t('%1 steps', sizeof($lesson['etapes'])), ' ·')); ?> · <a href="<?= $e($url.'?auto=1'); ?>"><?= $e(IdC::_t('Play by itself')); ?></a></small>
		</li>
<?php	} ?>
	</ul>
<?php } ?>
</div>
