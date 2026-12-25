<?php
/* ----------------------------------------------------------------------
 * Mantis 0053055 : fragments d'affichage communs a ImportMobilierNational et ImportCnap.
 * ----------------------------------------------------------------------
 */
function icEchapper($ps) { return htmlspecialchars((string)$ps, ENT_QUOTES, 'UTF-8'); }

/** Formulaire de recherche. */
function icFormulaire($po_request, $ps_module, $ps_recherche, $ps_aide) {
	return "<form method='get' action='".__CA_URL_ROOT__."/index.php/{$ps_module}/Import/Search' class='icFormulaire'>"
		."<p>{$ps_aide}</p>"
		."<input type='text' name='search' value='".icEchapper($ps_recherche)."' style='width:320px' /> "
		."<button type='submit'>Chercher</button></form>";
}

/** Liens de pagination. */
function icPagination($ps_module, $ps_recherche, $pn_page, $pb_suite, $pn_total, $pn_par_page) {
	$vn_pages = max(1, (int)ceil($pn_total / $pn_par_page));
	$vs_url = __CA_URL_ROOT__."/index.php/{$ps_module}/Import/Search?search=".rawurlencode($ps_recherche).'&page=';
	$vs = "<p class='icPagination'>".icEchapper($pn_total)." notice(s), page ".(int)$pn_page." sur {$vn_pages}";
	if ($pn_page > 1) { $vs .= " · <a href='{$vs_url}".($pn_page - 1)."'>&larr; page précédente</a>"; }
	if ($pb_suite) { $vs .= " · <a href='{$vs_url}".($pn_page + 1)."'>page suivante &rarr;</a>"; }
	return $vs.'</p>';
}

/** Lien vers une fiche Objet existante. */
function icLienFiche($pn_object_id, $ps_texte = null) {
	return "<a href='".__CA_URL_ROOT__."/index.php/editor/objects/ObjectEditor/Edit/object_id/".(int)$pn_object_id."'>".icEchapper($ps_texte ?: 'fiche '.(int)$pn_object_id)."</a>";
}

/** Tableaux « repris » et « non repris » d'un apercu ou d'un import. */
function icCompteRendu($pa_res, $pb_import) {
	$vs = '';
	foreach ((array)($pa_res['avertissements'] ?? []) as $vs_a) { $vs .= "<div class='icMessage icAvertissement'>".$vs_a."</div>"; }
	if ($pb_import && sizeof($va_e = (array)($pa_res['entites_creees'] ?? []))) {
		$vs .= "<h2>Entités créées par l'import (".sizeof($va_e).")</h2><p>Auteurs absents de la base, créés comme « Individu » au format « NOM Prénom » de la base.</p><ul>";
		foreach ($va_e as $va_x) { $vs .= "<li><a href='".__CA_URL_ROOT__."/index.php/editor/entities/EntityEditor/Edit/entity_id/".(int)$va_x[0]."'>".icEchapper($va_x[1])."</a> (id ".(int)$va_x[0].")</li>"; }
		$vs .= "</ul>";
	}
	if (sizeof($pa_res['repris'])) {
		$vs .= "<h2>".($pb_import ? 'Champs renseignés dans la fiche' : 'Champs qui seront renseignés')."</h2><table class='icTable'><tr><th>Champ de la fiche Objet</th><th>Valeur</th></tr>";
		foreach ($pa_res['repris'] as $va_r) { $vs .= "<tr><td>".icEchapper($va_r[0])."</td><td>".icEchapper($va_r[1])."</td></tr>"; }
		$vs .= "</table>";
	}
	if (sizeof($pa_res['non_repris'])) {
		$vs .= "<h2>".($pb_import ? 'Informations de la source non reprises' : 'Informations de la source qui ne seront pas reprises')." (".sizeof($pa_res['non_repris']).")</h2>"
			."<p>À reporter à la main si elles sont utiles.</p><table class='icTable'><tr><th>Champ source</th><th>Valeur</th><th>Raison</th></tr>";
		foreach ($pa_res['non_repris'] as $va_n) { $vs .= "<tr><td>".icEchapper($va_n[0])."</td><td>".icEchapper($va_n[1])."</td><td>".icEchapper($va_n[2])."</td></tr>"; }
		$vs .= "</table>";
	}
	return $vs;
}

/** Feuille de style commune. */
function icStyle() {
	return "<style>
		.icTable { border-collapse: collapse; margin: 8px 0 18px 0; width: 100%; }
		.icTable th, .icTable td { border: 1px solid #ddd; padding: 4px 6px; text-align: left; vertical-align: top; }
		.icTable th { background: #f2f2f2; }
		.icMessage { padding: 8px 10px; margin: 10px 0; border: 1px solid #ccc; background: #fafafa; }
		.icErreur { border-color: #c33; background: #fbeaea; }
		.icAvertissement { border-color: #c90; background: #fff6e0; }
		.icOk { border-color: #393; background: #eaf6ea; }
		.icPagination { margin: 10px 0; }
	</style>";
}
