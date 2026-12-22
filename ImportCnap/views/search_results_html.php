<?php
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/vueImportCulture.php');
$va_res = $this->getVar('resultats');
print icStyle();
?>
<h1>Import Cnap : résultats</h1>
<?= icFormulaire($this->request, 'ImportCnap', $this->getVar('recherche'), 'Numéro d\'inventaire, auteur ou mots à chercher.') ?>
<?php if ($vs_err = $this->getVar('erreur')) { print "<div class='icMessage icErreur'>".icEchapper($vs_err)."</div>"; return; } ?>
<?= icPagination('ImportCnap', $this->getVar('recherche'), $va_res['page'], $va_res['suite'], $va_res['total'], SourceCnap::PAR_PAGE) ?>
<table class="icTable">
	<tr><th></th><th>Numéro</th><th>Dénomination / titre</th><th>Auteur</th><th>Date</th><th>Dans la base</th><th></th></tr>
<?php foreach ($va_res['notices'] as $va_n) {
	$va_a = $va_n['_source']['ua']['artwork'] ?? [];
	$va_m = $va_n['_source']['ua']['medias'][0] ?? ($va_a['medias'][0] ?? null);
	$vs_img = (is_array($va_m) && isset($va_m['file_name'], $va_m['url_template'])) ? "<img src='".icEchapper(str_replace(['{size}', '{file_name}'], ['300', $va_m['file_name']], $va_m['url_template']))."' style='width:50px' alt=''/>" : '';
?>
	<tr>
		<td><?= $vs_img ?></td>
		<td><?= icEchapper($va_n['_numero']) ?></td>
		<td><?= icEchapper($va_a['domain_deno'] ?? '') ?><?= ($va_a['title_notice'] ?? '') ? '<br/><i>'.icEchapper($va_a['title_notice']).'</i>' : '' ?></td>
		<td><?= icEchapper($va_a['authors_notice'] ?? '') ?></td>
		<td><?= icEchapper($va_a['date_creation'] ?? '') ?></td>
		<td><?= $va_n['_existante'] ? 'oui : '.icLienFiche($va_n['_existante']['object_id']) : 'non' ?></td>
		<td><a href="<?= __CA_URL_ROOT__ ?>/index.php/ImportCnap/Import/Details/id/<?= rawurlencode($va_n['_id'] ?? '') ?>">Voir la notice</a></td>
	</tr>
<?php } ?>
</table>
<?= icPagination('ImportCnap', $this->getVar('recherche'), $va_res['page'], $va_res['suite'], $va_res['total'], SourceCnap::PAR_PAGE) ?>
