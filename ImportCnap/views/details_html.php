<?php
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/vueImportCulture.php');
print icStyle();
$va_p = $this->getVar('produit');
$va_ap = $this->getVar('apercu');
$va_m = is_array($va_p) ? ($va_p['medias'][0] ?? null) : null;
?>
<h1>Notice du Cnap <?= is_array($va_p) ? icEchapper($va_p['artwork']['inventory'] ?? '') : '' ?></h1>
<?php if ($vs_err = $this->getVar('erreur')) { print "<div class='icMessage icErreur'>".icEchapper($vs_err)."</div>"; return; } ?>
<p><a href="<?= icEchapper($this->getVar('lien_public')) ?>" target="_blank">Voir la notice sur cnap.fr</a></p>
<?php if (is_array($va_m) && isset($va_m['file_name'], $va_m['url_template'])) { ?><img src="<?= icEchapper(str_replace(['{size}', '{file_name}'], ['600', $va_m['file_name']], $va_m['url_template'])) ?>" style="float:right;width:250px;margin:0 0 10px 20px" alt=""/><?php } ?>
<?php if (!empty($va_ap['doublon'])) { ?>
	<div class="icMessage icErreur"><?= $va_ap['message'] ?></div>
<?php } else { ?>
	<?= icCompteRendu($va_ap, false) ?>
	<form method="post" action="<?= __CA_URL_ROOT__ ?>/index.php/ImportCnap/Import/Import/id/<?= rawurlencode($this->getVar('inventaire')) ?>">
		<button type="submit">Importer cette notice</button>
	</form>
<?php } ?>
<div style="height:60px"></div>
