<?php
/** Player page of a lesson: the application in a frame, the banner, the fake pointer */
$lesson = $this->getVar('lesson'); $v = $this->getVar('version'); $base = __CA_URL_ROOT__;
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="fr">
<head>
	<meta charset="utf-8">
	<title><?= $e($lesson['titre']); ?> — <?= $e(IdC::_t('Guided tour')); ?></title>
	<link rel="stylesheet" href="<?= $e($base); ?>/app/plugins/visiteGuidee/assets/visite.css?<?= $e($v); ?>">
</head>
<body data-base="<?= $e($base); ?>">
	<div id="stage"><iframe id="app" title="CollectiveAccess"></iframe><div id="veil"></div></div>
	<div id="fakeList"></div><div id="drag" aria-hidden="true"></div>
	<div id="pointer"><svg viewBox="0 0 24 24" width="100%" height="100%"><path d="M3 2l7.5 19 2.6-7.4L20.5 11z" fill="#111" stroke="#fff" stroke-width="1.6" stroke-linejoin="round"/></svg></div>
	<div id="ripple"></div>
	<div id="ghost" aria-hidden="true"><svg viewBox="0 0 40 40" width="100%" height="100%"><path d="M3 2l8.6 21.5 3-8.5 8.5-3z" fill="#8a9399" stroke="#fff" stroke-width="1.4" stroke-linejoin="round"/><circle cx="29" cy="29" r="8.5" fill="#fff" fill-opacity=".9" stroke="#8a9399" stroke-width="3"/><path d="M23 35L35 23" stroke="#8a9399" stroke-width="3"/></svg></div>
	<div id="halo"></div>
	<div id="banner">
		<div id="tools">
			<button id="full" type="button" title="Afficher la visite en plein écran"><svg viewBox="0 0 16 16" width="0.9em" height="0.9em" aria-hidden="true" style="vertical-align:-0.08em;margin-right:.4em"><path d="M1 6V1h5M10 1h5v5M15 10v5h-5M6 15H1v-5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg><span id="fullLabel">Plein écran</span></button>
			<button id="quit" type="button" title="Quitter la visite et ouvrir l'application en pleine page">✕ Quitter</button>
		</div>
		<button id="prev" type="button" aria-label="Précédent">◀</button>
		<div id="text"><p id="line"></p><p id="meta"></p></div>
		<button id="next" type="button" aria-label="Suivant">▶</button>
	</div>
	<div id="log"></div>
	<div id="small">Cette page demande une fenêtre d'au moins 1280 pixels de large.</div>
	<script type="application/json" id="lecon"><?= json_encode($lesson, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
	<script src="<?= $e($base); ?>/app/plugins/visiteGuidee/assets/visite.js?<?= $e($v); ?>"></script>
</body>
</html>
