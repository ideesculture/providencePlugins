<?php
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/vueImportCulture.php');
print icStyle();
$va_p = $this->getVar('produit');
$va_ap = $this->getVar('apercu');
?>
<h1>Notice du Mobilier national <?= icEchapper($this->getVar('inventaire')) ?></h1>
<?php if ($vs_err = $this->getVar('erreur')) { print "<div class='icMessage icErreur'>".icEchapper($vs_err)."</div>"; return; } ?>
<p><a href="<?= icEchapper($this->getVar('lien_public')) ?>" target="_blank">Voir la notice sur collection.mobilier-national.fr</a></p>
<?php if (isset($va_p['images'][0]['path'])) { ?><img src="<?= SourceMobilierNational::BASE ?>/media/xl/<?= icEchapper($va_p['images'][0]['path']) ?>" style="float:right;width:250px;margin:0 0 10px 20px" alt=""/><?php } ?>
<?php if (!empty($va_ap['doublon'])) { ?>
	<div class="icMessage icErreur"><?= $va_ap['message'] ?></div>
<?php } else { ?>
	<?= icCompteRendu($va_ap, false) ?>
	<form method="post" action="<?= __CA_URL_ROOT__ ?>/index.php/ImportMobilierNational/Import/Import/idno/<?= rawurlencode($this->getVar('inventaire')) ?>">
		<button type="submit">Importer cette notice</button>
	</form>
<?php } ?>
<div style="height:60px"></div>
