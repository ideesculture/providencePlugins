<?php

$set_id = $this->getVar('set_id');
$location_id = $this->getVar('location_id');
$nb_objects = $this->getVar('nb_objets');
?>
<h1>Traitement terminé</h1>

<p>Le traitement de <?= $nb_objects ?> objets de <a href="/gestion/index.php/manage/sets/SetEditor/Edit/set_id/<?=$set_id?>">l'ensemble.</a></p>    