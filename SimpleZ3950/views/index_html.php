<?php
/** Z39.50 search form: server, words */
$va_servers = $this->getVar('servers');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>

<h1>Import Z3950</h1>

<form action="<?php print __CA_URL_ROOT__."/index.php/SimpleZ3950/SimpleZ3950/Search"; ?>" method="post">
	<h2>Serveur</h2>
	<?php
		$i=1;
		foreach($va_servers as $key=>$server):
			$authority = SimpleZ3950Controller::isAuthorityServer($server);
			print "<input type=\"radio\" class=\"serveur\" id=\"serveur$i\" name=\"serveur\" ".($i==1 ? "checked=\"checked\"" : "")." value=\"".$e($key)."\" data-searchtarget=\"".$e($server["target"] ?? '')."\" data-authority=\"".($authority ? 1 : 0)."\" /><label for=\"serveur$i\"> ".$e($server["label"] ?? $key)."</label> ";
			$i++;
		endforeach; ?>

	<h2>Recherche</h2>
	<p>La recherche porte sur <b><span id='searchtarget'>...</span></b><span id="searchauthority" style="display:none;"> — ce serveur rend des <b>notices d'autorité</b> : l'import crée des fiches d'entités.</span></p>
	<input type="text" style="width:100%;" name="search">
	<button type="submit">Chercher</button>
</form>

<p style="margin-top:24px;"><a href="<?php print __CA_URL_ROOT__."/index.php/SimpleZ3950/SimpleZ3950/Lot"; ?>">Import par lot : une recherche par ligne →</a></p>

<script>
	(function() {
		var show = function(el) {
			jQuery('#searchtarget').text(jQuery(el).data("searchtarget"));
			jQuery('#searchauthority').toggle(String(jQuery(el).data("authority")) === '1');
		};
		show(jQuery('#serveur1'));
		jQuery(".serveur").on("click", function() { show(this); });
	})();
</script>
