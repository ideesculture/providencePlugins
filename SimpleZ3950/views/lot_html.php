<?php
/** Batch import: one search per line, the first notice found for each line is imported */
$va_servers = $this->getVar('servers');
$vn_max = (int)$this->getVar('max_lines');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>

<h1>Import par lot Z3950</h1>
<p style="max-width:760px;color:#555;">Saisissez une recherche par ligne (un ISBN, le plus souvent). Pour chaque ligne, la première notice trouvée sur le serveur choisi est importée ; une notice déjà présente n'est pas importée une seconde fois. Au plus <?php print $vn_max; ?> lignes par lot.</p>

<?php if ((bool)$this->getVar('import_disabled')): ?>
<p><strong>L'import est désactivé sur cette instance.</strong></p>
<?php else: ?>
<form action="<?php print __CA_URL_ROOT__."/index.php/SimpleZ3950/SimpleZ3950/LotImport"; ?>" method="post">
	<h2>Serveur</h2>
	<?php
		$i=1;
		foreach($va_servers as $key=>$server):
			print "<input type=\"radio\" id=\"lotServeur$i\" name=\"serveur\" ".($i==1 ? "checked=\"checked\"" : "")." value=\"".$e($key)."\" /><label for=\"lotServeur$i\"> ".$e($server["label"] ?? $key)." <span style=\"color:#777;\">(".$e($server["target"] ?? '').")</span></label> ";
			$i++;
		endforeach; ?>
	<h2><label for="lotSearch">Recherches, une par ligne</label></h2>
	<textarea style="width:100%;height:300px;" name="search" id="lotSearch"></textarea>
	<p><button type="submit">Chercher et importer</button></p>
</form>
<?php endif; ?>

<p style="margin-top:24px;"><a href="<?php print __CA_URL_ROOT__."/index.php/SimpleZ3950/SimpleZ3950/Index"; ?>">← Recherche d'une notice</a></p>
