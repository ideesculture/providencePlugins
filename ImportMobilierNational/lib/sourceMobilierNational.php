<?php
/* ----------------------------------------------------------------------
 * Mantis 0053055 : source Mobilier national, API JSON publique de collection.mobilier-national.fr
 *   recherche : /api/search?q=<texte>&page=<n>   (25 notices par page, champ hasMore)
 *   notice    : /api/product/<inventory_id>       ({"product": {...}})
 * ----------------------------------------------------------------------
 */
require_once(__DIR__.'/importObjetCulture.php');

class SourceMobilierNational {
	# -------------------------------------------------------
	const BASE = 'https://collection.mobilier-national.fr';
	const PAR_PAGE = 25;
	# -------------------------------------------------------
	/** ['notices' => [...], 'total' => n, 'page' => n, 'suite' => bool] ou null avec $ps_erreur. */
	static public function rechercher($ps_texte, $pn_page, &$ps_erreur = null) {
		$vn_page = max(1, (int)$pn_page);
		$va = ImportObjetCulture::lireJSON(self::BASE.'/api/search?q='.rawurlencode(trim((string)$ps_texte)).'&page='.$vn_page, $ps_erreur);
		if (!$va) { return null; }
		return ['notices' => (array)($va['hits'] ?? []), 'total' => (int)($va['totalHits'] ?? 0), 'page' => $vn_page, 'suite' => (bool)($va['hasMore'] ?? false)];
	}
	# -------------------------------------------------------
	/** Notice complete d'un numero du Mobilier national (ex. GMT-12467-001), ou null. */
	static public function notice($ps_inventaire, &$ps_erreur = null) {
		if (!preg_match('!^[A-Za-z0-9-]+$!', (string)$ps_inventaire)) { $ps_erreur = 'Numéro d\'inventaire invalide.'; return null; }
		$va = ImportObjetCulture::lireJSON(self::BASE.'/api/product/'.$ps_inventaire, $ps_erreur);
		if (!$va || !isset($va['product']) || !is_array($va['product'])) { $ps_erreur = $ps_erreur ?: 'Notice introuvable au Mobilier national.'; return null; }
		return $va['product'];
	}
	# -------------------------------------------------------
	/** GMT-12467-001 -> « GMT 12467/1 », GMT-4057-000 -> « GMT 4057 » (forme utilisee dans la base). */
	static public function numero($ps_inventaire) {
		if (preg_match('!^([A-Z]+)-(\d+)-(\d+)$!', (string)$ps_inventaire, $m)) {
			return $m[1].' '.$m[2].(((int)$m[3] > 0) ? '/'.(int)$m[3] : '');
		}
		return str_replace('-', ' ', (string)$ps_inventaire);
	}
	# -------------------------------------------------------
	/** Racine de l'ensemble : GMT-12467-001 -> « GMT 12467 ». */
	static public function racine($ps_inventaire) {
		return preg_match('!^([A-Z]+)-(\d+)(?:-\d+)?$!', (string)$ps_inventaire, $m) ? $m[1].' '.$m[2] : '';
	}
	# -------------------------------------------------------
	/** Vrai si la notice decrit un ensemble (suffixe 000 ou absent) et non un element numerote. */
	static public function estEnsemble($ps_inventaire) {
		return (bool)preg_match('!^[A-Z]+-\d+(?:-0+)?$!', (string)$ps_inventaire);
	}
	# -------------------------------------------------------
	/** Lien vers la notice publique. */
	static public function lienPublic($ps_inventaire) {
		return self::BASE.'/objet/'.rawurlencode($ps_inventaire);
	}
	# -------------------------------------------------------
	/**
	 * Fiche normalisee pour ImportObjetCulture. $ps_numero_force remplace le numero calcule
	 * (essais : TEST-0053055-MN-1).
	 */
	static public function fiche($pa_p, $ps_numero_force = null) {
		$va_consommes = ['inventory_id', 'title_or_designation', 'denomination', 'product_types', 'description', 'historic',
			'conception_year', 'period_name', 'style', 'materials', 'length_or_diameter', 'depth_or_width', 'height_or_thickness', 'authors'];
		$va_techniques = ['id', 'formatted_inventory_id', 'inventory_id_as_keyword', 'conception_year_as_text', 'period_start_year',
			'period_end_year', 'image_quality_score', 'formatted_dimensions'];

		// dénomination / domaine : typologie MN la plus precise d'abord, puis la denomination
		$va_cat = [];
		$va_types = array_values(array_filter((array)($pa_p['product_types'] ?? []), 'is_array'));
		usort($va_types, function($a, $b) { return substr_count((string)$b['mapping_key'], '>') - substr_count((string)$a['mapping_key'], '>'); });
		foreach ($va_types as $va_t) { $va_cat[] = (string)$va_t['name']; }
		array_splice($va_cat, sizeof($va_cat) ? 1 : 0, 0, [(string)($pa_p['denomination'] ?? '')]);

		// description longue : description, historique, epoque, style
		$va_desc = [];
		if (trim((string)($pa_p['description'] ?? '')) !== '') { $va_desc[] = '<p>'.nl2br(htmlspecialchars(trim($pa_p['description']), ENT_NOQUOTES)).'</p>'; }
		if (trim((string)($pa_p['historic'] ?? '')) !== '') { $va_desc[] = '<p><b>Historique</b><br/>'.nl2br(htmlspecialchars(trim($pa_p['historic']), ENT_NOQUOTES)).'</p>'; }
		if (trim((string)($pa_p['period_name'] ?? '')) !== '') { $va_desc[] = '<p>Époque : '.htmlspecialchars(trim($pa_p['period_name']), ENT_NOQUOTES).'</p>'; }
		if (is_array($pa_p['style'] ?? null) && trim((string)($pa_p['style']['name'] ?? '')) !== '') { $va_desc[] = '<p>Style : '.htmlspecialchars(trim($pa_p['style']['name']), ENT_NOQUOTES).'</p>'; }

		// date : annee de conception, sinon l'epoque
		$vs_date = trim((string)($pa_p['conception_year'] ?? ''));
		if ($vs_date === '') { $vs_date = trim((string)($pa_p['period_name'] ?? '')); }
		// « 20e siècle, 2e quart » n'est pas lu par CollectiveAccess : ramene au siecle (« XXe siècle »),
		// le libelle exact de l'epoque restant dans la description longue
		if (preg_match('!^(\d{1,2})e siècle\b!u', $vs_date, $m) && !preg_match('!^\d{4}!', $vs_date)) {
			$va_romains = [1=>'I',2=>'II',3=>'III',4=>'IV',5=>'V',6=>'VI',7=>'VII',8=>'VIII',9=>'IX',10=>'X',11=>'XI',12=>'XII',13=>'XIII',14=>'XIV',15=>'XV',16=>'XVI',17=>'XVII',18=>'XVIII',19=>'XIX',20=>'XX',21=>'XXI'];
			if (isset($va_romains[(int)$m[1]])) { $vs_date = $va_romains[(int)$m[1]].'e siècle'; }
		}

		// materiaux : feuilles de l'arborescence MN
		$va_mat = [];
		foreach ((array)($pa_p['materials'] ?? []) as $va_m) { if (is_array($va_m) && !empty($va_m['is_leaf'])) { $va_mat[] = trim(str_replace(' > ', ' / ', (string)($va_m['mapping_key'] ?? $va_m['name']))); } }

		$va_auteurs = [];
		foreach ((array)($pa_p['authors'] ?? []) as $va_a) { if (is_array($va_a)) { $va_auteurs[] = ['nom' => trim((string)($va_a['last_name'] ?? '')), 'prenom' => trim((string)($va_a['first_name'] ?? ''))]; } }

		$va_non_repris = ImportObjetCulture::champsRestants($pa_p, $va_consommes, $va_techniques);
		if (is_array($pa_p['images'] ?? null) && sizeof($pa_p['images'])) {
			foreach ($va_non_repris as $vn_i => $va_n) { if ($va_n[0] === 'images') { $va_non_repris[$vn_i][1] = sizeof($pa_p['images']).' image(s) sur collection.mobilier-national.fr'; $va_non_repris[$vn_i][2] = 'les images ne sont pas importées : à ajouter à la main dans l\'onglet Média si besoin'; } }
		}
		$va_libelles = ['historic' => 'historique', 'about_author' => 'notice sur l\'auteur', 'bibliography' => 'bibliographie', 'acquisition_origin' => 'origine d\'acquisition',
			'acquisition_date' => 'date d\'acquisition', 'acquisition_mode' => 'mode d\'acquisition', 'production_origin' => 'lieu de production', 'legacy_inventory_number' => 'ancien numéro / marques', 'images' => 'images'];
		foreach ($va_non_repris as $vn_i => $va_n) { if (isset($va_libelles[$va_n[0]])) { $va_non_repris[$vn_i][0] = $va_libelles[$va_n[0]].' ('.$va_n[0].')'; } }

		return [
			'numero'      => $ps_numero_force ?: self::numero($pa_p['inventory_id'] ?? ''),
			'racine'      => $ps_numero_force ? '' : self::racine($pa_p['inventory_id'] ?? ''),
			'ensemble'    => self::estEnsemble($pa_p['inventory_id'] ?? ''),
			'libelle'     => trim((string)($pa_p['denomination'] ?? '')),
			'titre'       => trim((string)($pa_p['title_or_designation'] ?? '')),
			'cat_typo'    => $va_cat,
			'description' => join("\n", $va_desc),
			'date'        => $vs_date,
			'materiaux'   => join(', ', array_unique(array_filter($va_mat, 'strlen'))),
			'dimensions'  => ['hauteur' => $pa_p['height_or_thickness'] ?? null, 'largeur' => $pa_p['depth_or_width'] ?? null, 'longueur' => $pa_p['length_or_diameter'] ?? null],
			// format des fiches Mobilier national saisies a la main : « 0,60 m »
			'unite_dimensions' => 'm',
			// item « Mobilier national » de « Propriétaire (nouveau) » et entite 2493 (celle d'importCulture)
			'proprietaire' => ['item' => 'Mobilier national', 'entite' => 2493, 'nom' => 'Mobilier national'],
			'auteurs'     => $va_auteurs,
			'non_repris'  => $va_non_repris,
			'source'      => 'Mobilier national '.($pa_p['inventory_id'] ?? '')
		];
	}
	# -------------------------------------------------------
}
