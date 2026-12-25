<?php
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/vueImportCulture.php');
print icStyle();
$va_res = $this->getVar('resultat');
?>
<h1>Import Mobilier national <?= icEchapper($this->getVar('inventaire')) ?></h1>
<div class="icMessage <?= $va_res['object_id'] ? 'icOk' : 'icErreur' ?>"><?= $va_res['message'] ?>
<?php if ($va_res['object_id']) { print ' '.icLienFiche($va_res['object_id'], 'Ouvrir la fiche créée'); } ?></div>
<?php if ($va_res['object_id']) { print icCompteRendu($va_res, true); } ?>
<p><a href="<?= icEchapper($this->getVar('lien_public')) ?>" target="_blank">Notice source</a> · <a href="<?= __CA_URL_ROOT__ ?>/index.php/ImportMobilierNational/Import/Index">Nouvelle recherche</a></p>
<div style="height:60px"></div>
