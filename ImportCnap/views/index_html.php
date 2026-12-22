<?php
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/vueImportCulture.php');
print icStyle();
?>
<h1>Import Cnap</h1>
<?= icFormulaire($this->request, 'ImportCnap', $this->getVar('recherche'), "Chercher dans la collection en ligne du Centre national des arts plastiques (navigart) : numéro d'inventaire (ex. <b>FNAC 93192</b>), auteur ou mots (ex. <b>fauteuil starck</b>).") ?>
