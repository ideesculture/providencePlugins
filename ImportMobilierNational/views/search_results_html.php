<?php
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/vueImportCulture.php');
$va_res = $this->getVar('resultats');
print icStyle();
?>
<h1>Import Mobilier national : résultats</h1>
<?= icFormulaire($this->request, 'ImportMobilierNational', $this->getVar('recherche'), 'Numéro d\'inventaire ou mots à chercher.') ?>
<?php if ($vs_err = $this->getVar('erreur')) { print "<div class='icMessage icErreur'>".icEchapper($vs_err)."</div>"; return; } ?>
<?= icPagination('ImportMobilierNational', $this->getVar('recherche'), $va_res['page'], $va_res['suite'], $va_res['total'], SourceMobilierNational::PAR_PAGE) ?>
<table class="icTable">
	<tr><th></th><th>Numéro</th><th>Dénomination</th><th>Auteur</th><th>Époque</th><th>Dans la base</th><th></th></tr>
<?php foreach ($va_res['notices'] as $va_n) {
	$va_auteurs = [];
	foreach ((array)($va_n['authors'] ?? []) as $va_a) { $va_auteurs[] = trim(($va_a['first_name'] ?? '').' '.($va_a['last_name'] ?? '')); }
	$vs_img = isset($va_n['images'][0]['path']) ? "<img src='".SourceMobilierNational::BASE."/media/xl/".icEchapper($va_n['images'][0]['path'])."' style='width:50px' alt=''/>" : '';
?>
	<tr>
		<td><?= $vs_img ?></td>
		<td><?= icEchapper($va_n['_numero']) ?><br/><small><?= icEchapper($va_n['inventory_id'] ?? '') ?></small></td>
		<td><?= icEchapper($va_n['denomination'] ?? '') ?><?= ($va_n['title_or_designation'] ?? '') ? '<br/><i>'.icEchapper($va_n['title_or_designation']).'</i>' : '' ?></td>
		<td><?= icEchapper(join(', ', array_filter($va_auteurs))) ?></td>
		<td><?= icEchapper($va_n['period_name'] ?? '') ?></td>
		<td><?= $va_n['_existante'] ? 'oui : '.icLienFiche($va_n['_existante']['object_id']) : 'non' ?></td>
		<td><a href="<?= __CA_URL_ROOT__ ?>/index.php/ImportMobilierNational/Import/Details/idno/<?= rawurlencode($va_n['inventory_id'] ?? '') ?>">Voir la notice</a></td>
	</tr>
<?php } ?>
</table>
<?= icPagination('ImportMobilierNational', $this->getVar('recherche'), $va_res['page'], $va_res['suite'], $va_res['total'], SourceMobilierNational::PAR_PAGE) ?>
