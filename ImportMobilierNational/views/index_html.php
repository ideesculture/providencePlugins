<?php
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/vueImportCulture.php');
print icStyle();
?>
<h1>Import Mobilier national</h1>
<?= icFormulaire($this->request, 'ImportMobilierNational', $this->getVar('recherche'), "Chercher dans la collection publique du Mobilier national (collection.mobilier-national.fr) : numéro d'inventaire (ex. <b>GMT-12467-001</b>) ou mots (ex. <b>canapé bellangé</b>).") ?>
