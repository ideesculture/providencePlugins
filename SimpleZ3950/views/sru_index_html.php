<?php
/** SRU search form: catalogue, index, words */
$servers = $this->getVar('servers');
$labels = $this->getVar('index_labels');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>
<h1><?= $e(_t('Import par SRU')); ?></h1>
<p style="max-width:760px;color:#555;"><?= $e(_t("SRU interroge par HTTP le catalogue d'une bibliothèque. Les notices trouvées sont importées par la table de correspondance du plugin, en UNIMARC ou en MARC 21 selon le catalogue.")); ?></p>
<?php if (!sizeof($servers)) { ?>
<p><?= $e(_t("Aucun catalogue SRU n'est déclaré dans la configuration (clé sru_servers).")); ?></p>
<?php } else { ?>
<?= caFormTag($this->request, 'Search', 'sruSearchForm', 'SimpleZ3950/Sru', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
	<h2><label for="sruServeur"><?= $e(_t('Catalogue')); ?></label></h2>
	<select name="serveur" id="sruServeur" style="max-width:100%;">
<?php foreach ($servers as $code => $server) { ?>
		<option value="<?= $e($code); ?>" data-indexes="<?= $e(join(',', array_keys($server['indexes']))); ?>"><?= $e($server['label'] ?? $code); ?> (<?= ($server['format'] === 'marc21') ? 'MARC 21' : 'UNIMARC'; ?>)</option>
<?php } ?>
	</select>
	<h2><label for="sruIndex"><?= $e(_t('Rechercher par')); ?></label></h2>
	<select name="index" id="sruIndex">
<?php foreach ($labels as $key => $label) { ?>
		<option value="<?= $e($key); ?>"><?= $e($label); ?></option>
<?php } ?>
	</select>
	<h2><label for="sruSearch"><?= $e(_t('Recherche')); ?></label></h2>
	<input type="text" style="width:100%;" name="search" id="sruSearch" autocomplete="off">
	<p><button type="submit"><?= $e(_t('Chercher')); ?></button></p>
</form>
<script>
	// only the indexes the chosen catalogue declares are offered
	(function() {
		var server = document.getElementById('sruServeur'), index = document.getElementById('sruIndex');
		function refresh() {
			var known = (server.options[server.selectedIndex].getAttribute('data-indexes') || '').split(','), first = null;
			Array.prototype.forEach.call(index.options, function(o) { o.hidden = o.disabled = (known.indexOf(o.value) < 0); if (!o.disabled && !first) { first = o; } });
			if (index.options[index.selectedIndex].disabled && first) { index.value = first.value; }
		}
		server.addEventListener('change', refresh); refresh();
	})();
</script>
<?php } ?>
