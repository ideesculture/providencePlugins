<?php 
	$item_id = $this->getVar("item_id");
?>

<h1>Propagation des droits d'accès</h1>
<h3>Groupe</h3>
<p>Redirection vers la page de droits d'accès dans 2 secondes...</p>
<a href="<?= __CA_URL_ROOT__ ?>/index.php/editor/objects/ObjectEditor/Access/object_id/<?= $item_id ?>">Retour</a>
<script>
	$(document).ready(function() {
		// redirect to the object editor page after 2 seconds
		setTimeout(function() {
			window.location.href = "<?= __CA_URL_ROOT__ ?>/index.php/editor/objects/ObjectEditor/Access/object_id/<?= $item_id ?>";
		}, 2000);
	});
</script>