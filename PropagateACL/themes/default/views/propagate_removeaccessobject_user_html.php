<?php 
	$item_id = $this->getVar("item_id");
?>

<h1>Retrait exception aux droits d'accès</h1>
<h3>Utilisateur</h3>

<a href="<?= __CA_URL_ROOT__ ?>/index.php/editor/objects/ObjectEditor/Access/object_id/<?= $item_id ?>">Retour</a>