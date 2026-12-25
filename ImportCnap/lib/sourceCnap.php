<?php
/* ----------------------------------------------------------------------
 * Mantis 0053055 : source Cnap, API JSON publique navigart (base 14 = Centre national des arts
 * plastiques ; la base 15 est le Musee national d'art moderne).
 *   recherche : https://api.navigart.fr/14/artworks?q=<texte>&size=<n>&from=<rang>
 *   notice    : https://api.navigart.fr/14/artworks/<_id>
 * ----------------------------------------------------------------------
 */
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/importObjetCulture.php');

class SourceCnap {
	# -------------------------------------------------------
	const BASE = 'https://api.navigart.fr/14';
	const PAR_PAGE = 25;
	# -------------------------------------------------------
	/** ['notices' => [...], 'total' => n, 'page' => n, 'suite' => bool] ou null avec $ps_erreur. */
	static public function rechercher($ps_texte, $pn_page, &$ps_erreur = null) {
		$vn_page = max(1, (int)$pn_page);
		$va = ImportObjetCulture::lireJSON(self::BASE.'/artworks?q='.rawurlencode(trim((string)$ps_texte)).'&size='.self::PAR_PAGE.'&from='.(($vn_page - 1) * self::PAR_PAGE), $ps_erreur);
		if (!$va) { return null; }
		$vn_total = (int)($va['filteredCount'] ?? 0);
		return ['notices' => (array)($va['results'] ?? []), 'total' => $vn_total, 'page' => $vn_page, 'suite' => ($vn_page * self::PAR_PAGE) < $vn_total];
	}
	# -------------------------------------------------------
	/** Notice complete d'une oeuvre du Cnap par son identifiant navigart, ou null. */
	static public function notice($ps_id, &$ps_erreur = null) {
		if (!preg_match('!^\d+$!', (string)$ps_id)) { $ps_erreur = 'Identifiant de notice invalide.'; return null; }
		$va = ImportObjetCulture::lireJSON(self::BASE.'/artworks/'.$ps_id, $ps_erreur);
		$va_ua = $va['results'][0]['_source']['ua'] ?? null;
		if (!is_array($va_ua) || !is_array($va_ua['artwork'] ?? null)) { $ps_erreur = $ps_erreur ?: 'Notice introuvable au Cnap.'; return null; }
		return $va_ua;
	}
	# -------------------------------------------------------
	/** « STARCK Philippe » -> nom STARCK, prenom Philippe (mots en capitales en tete = nom). */
	static public function nomPrenom($ps_nom) {
		$va_n = []; $va_p = [];
		foreach (preg_split('!\s+!u', trim((string)$ps_nom)) as $vs_m) {
			if (!sizeof($va_p) && ($vs_m === mb_strtoupper($vs_m, 'UTF-8')) && preg_match('!\p{L}!u', $vs_m)) { $va_n[] = $vs_m; } else { $va_p[] = $vs_m; }
		}
		if (!sizeof($va_n)) { return ['nom' => trim((string)$ps_nom), 'prenom' => '']; }
		return ['nom' => join(' ', $va_n), 'prenom' => join(' ', $va_p)];
	}
	# -------------------------------------------------------
	/** Racine de l'ensemble : « FNAC 04-611 (1 à 3) » -> « FNAC 04-611 ». */
	static public function racine($ps_inventaire) {
		return trim(preg_replace('!\s*\(.*$!u', '', (string)$ps_inventaire));
	}
	# -------------------------------------------------------
	/** Vrai si la notice decrit un ensemble : « (1 à 3) » ou numero sans element entre parentheses. */
	static public function estEnsemble($ps_inventaire) {
		$vs = trim((string)$ps_inventaire);
		return (strpos($vs, '(') === false) || (bool)preg_match('!\(\s*\d+\s*(à|a|-)\s*\d+\s*\)!u', $vs);
	}
	# -------------------------------------------------------
	/**
	 * Vrai si la notice « (1) » est le seul element de son ensemble publie par le Cnap : elle
	 * represente alors l'ensemble (constat du 02/10/2026 : « FNAC 89122 (1) » seul publie quand la
	 * base numerote les pieces (6), (28)). En cas d'erreur de l'API, faux (simple avertissement).
	 */
	static public function seulElementPublie($ps_inventaire) {
		$vs_racine = self::racine($ps_inventaire);
		$va = ImportObjetCulture::lireJSON(self::BASE.'/artworks?q='.rawurlencode('"'.$vs_racine.'"').'&size=50&from=0', $vs_err);
		if (!$va) { return false; }
		$va_inv = [];
		foreach ((array)($va['results'] ?? []) as $va_h) {
			$vs_i = trim((string)($va_h['_source']['ua']['artwork']['inventory'] ?? ''));
			if (self::racine($vs_i) === $vs_racine) { $va_inv[$vs_i] = true; }
		}
		return sizeof($va_inv) === 1;
	}
	# -------------------------------------------------------
	/** Lien vers la notice publique du Cnap. */
	static public function lienPublic($ps_id) {
		return 'https://www.cnap.fr/collection-en-ligne#/artwork/'.rawurlencode($ps_id);
	}
	# -------------------------------------------------------
	/** Valeur en metres d'un nombre et de son unite (mm, cm, m). */
	static private function versMetres($ps_nombre, $ps_unite) {
		$vn = (float)str_replace(',', '.', $ps_nombre);
		switch (mb_strtolower($ps_unite)) {
			case 'mm': return $vn / 1000;
			case 'm':  return $vn;
			default:   return $vn / 100;
		}
	}
	# -------------------------------------------------------
	/**
	 * Dimensions navigart : « 66 x 72 x 76 cm » (hauteur x largeur x profondeur) ou lignes
	 * « hauteur: 44 cm ». Profondeur et diametre vont en longueur, epaisseur en hauteur (memes
	 * regles que le Mobilier national). Renvoie [dimensions, texte non lu].
	 */
	static public function dimensions($ps_texte) {
		$vs = trim(strip_tags((string)$ps_texte));
		$va_dim = []; $va_reste = [];
		if ($vs === '') { return [$va_dim, '']; }
		$vs_nb = '(\d+(?:[.,]\d+)?)';
		foreach (preg_split('!\r?\n!', $vs) as $vs_ligne) {
			$vs_ligne = trim($vs_ligne);
			if ($vs_ligne === '') { continue; }
			if (preg_match('!^'.$vs_nb.'\s*x\s*'.$vs_nb.'(?:\s*x\s*'.$vs_nb.')?\s*(mm|cm|m)\b!iu', $vs_ligne, $m)) {
				$va_dim['hauteur'] = self::versMetres($m[1], $m[4]);
				$va_dim['largeur'] = self::versMetres($m[2], $m[4]);
				if ($m[3] !== '') { $va_dim['longueur'] = self::versMetres($m[3], $m[4]); }
			} elseif (preg_match('!^(hauteur|largeur|longueur|profondeur|diam[eè]tre|[ée]paisseur)\s*:?\s*'.$vs_nb.'\s*(mm|cm|m)\b!iu', $vs_ligne, $m)) {
				$va_cles = ['hauteur' => 'hauteur', 'largeur' => 'largeur', 'longueur' => 'longueur', 'profondeur' => 'longueur'];
				$vs_cle = $va_cles[mb_strtolower($m[1])] ?? (preg_match('!^diam!iu', $m[1]) ? 'longueur' : 'hauteur');
				if (isset($va_dim[$vs_cle])) { $va_reste[] = $vs_ligne; continue; }
				$va_dim[$vs_cle] = self::versMetres($m[2], $m[3]);
			} else {
				$va_reste[] = $vs_ligne;
			}
		}
		return [$va_dim, join(' ; ', $va_reste)];
	}
	# -------------------------------------------------------
	/** Fiche normalisee pour ImportObjetCulture. $ps_numero_force : essais (TEST-0053055-CNAP-1). */
	static public function fiche($pa_ua, $ps_numero_force = null) {
		$va_a = $pa_ua['artwork'];
		$va_consommes = ['inventory', 'title_notice', 'description', 'domain_deno', 'domain_leaf', 'domain', 'domain_denomination', 'mst', 'date_creation', 'dimensions', 'authors_notice'];
		$va_techniques = ['_id', 'type', 'title_list', 'collection_department_label_case', 'author_in_common', 'domain_description_mst', 'domain_deno_for_grid',
			'authors_list', 'authors_key', 'inventory_for_grid', 'slug', 'author', 'artwork_ref', 'nb_images', 'medias'];

		$va_cat = [(string)($va_a['domain_deno'] ?? ''), preg_replace('!\s*\[[^\]]*\]\s*$!', '', (string)($va_a['domain_leaf'] ?? ''))];
		foreach (array_reverse(explode('/', (string)($va_a['domain'] ?? ''))) as $vs_d) { $va_cat[] = $vs_d; }

		$vs_date = trim(preg_replace('!\s*/\s*!', ' - ', (string)($va_a['date_creation'] ?? '')));

		list($va_dim, $vs_dim_reste) = self::dimensions($va_a['dimensions'] ?? '');

		// auteurs : « STARCK Philippe » (NOM puis prenom) ; groupes et collectifs signales, « sans auteur » et anonymes ignores
		$va_auteurs = [];
		foreach ((array)($pa_ua['authors'] ?? []) as $va_au) {
			$vs_nom = trim((string)($va_au['name']['notice'] ?? ''));
			$vs_type = (string)($va_au['type'] ?? '');
			if ($vs_nom === '' || ImportObjetCulture::normaliser($vs_nom) === 'sans auteur' || ($vs_type === 'anonyme')) { continue; }
			$va_auteurs[] = self::nomPrenom($vs_nom) + ['non_personne' => in_array($vs_type, ['groupe', 'collectif', 'organisation'], true)];
		}
		if (!sizeof($va_auteurs) && ($vs_an = trim((string)($va_a['authors_notice'] ?? ''))) !== '' && !preg_match('!^anonyme!i', $vs_an)) {
			// authors_notice est « Prénom NOM »
			$va_mots = preg_split('!\s+!u', $vs_an); $va_n = []; $va_p = [];
			foreach ($va_mots as $vs_m) { if ($vs_m === mb_strtoupper($vs_m, 'UTF-8') && preg_match('!\p{L}!u', $vs_m)) { $va_n[] = $vs_m; } else { $va_p[] = $vs_m; } }
			$va_auteurs[] = ['nom' => join(' ', $va_n) ?: $vs_an, 'prenom' => join(' ', $va_p), 'non_personne' => !sizeof($va_p)];
		}

		$va_non_repris = ImportObjetCulture::champsRestants($va_a, $va_consommes, $va_techniques);
		if ($vs_dim_reste !== '') { $va_non_repris[] = ['dimensions', $vs_dim_reste, 'forme de dimension non reconnue'] ; }
		if ((int)($va_a['nb_images'] ?? 0) > 0) { $va_non_repris[] = ['images (medias)', (int)$va_a['nb_images'].' image(s) sur navigart', 'les images ne sont pas importées : à ajouter à la main dans l\'onglet Média si besoin']; }
		$va_libelles = ['acquisition' => 'acquisition', 'acquisition_mode' => 'mode d\'acquisition', 'acquisition_year' => 'année d\'acquisition', 'collection' => 'collection',
			'collection_department' => 'département', 'title_collection' => 'collection / série', 'collaborators_design' => 'collaborateurs', 'tirage_design' => 'tirage',
			'expositions' => 'expositions', 'bibliography' => 'bibliographie', 'copyright' => 'copyright', 'rights_management_leaf' => 'droits', 'artw_reproduction_rights' => 'droits de reproduction',
			'authors_name_complement' => 'notice sur l\'auteur', 'authors_nationality' => 'nationalité de l\'auteur', 'authors_birth_death' => 'dates de l\'auteur', 'live_and_work' => 'lieu de vie de l\'auteur'];
		foreach ($va_non_repris as $vn_i => $va_n) { if (isset($va_libelles[$va_n[0]])) { $va_non_repris[$vn_i][0] = $va_libelles[$va_n[0]].' ('.$va_n[0].')'; } }

		return [
			'numero'      => $ps_numero_force ?: trim((string)($va_a['inventory'] ?? '')),
			'racine'      => $ps_numero_force ? '' : self::racine($va_a['inventory'] ?? ''),
			'ensemble'    => self::estEnsemble($va_a['inventory'] ?? '') || (preg_match('!\\(\\s*1\\s*\\)$!u', trim((string)($va_a['inventory'] ?? ''))) && self::seulElementPublie($va_a['inventory'])),
			'libelle'     => trim((string)($va_a['domain_deno'] ?? '')),
			'titre'       => trim((string)($va_a['title_notice'] ?? '')),
			'cat_typo'    => array_values(array_filter(array_map('trim', $va_cat), 'strlen')),
			'description' => (trim((string)($va_a['description'] ?? '')) !== '') ? '<p>'.nl2br(htmlspecialchars(trim(strip_tags($va_a['description'])), ENT_NOQUOTES)).'</p>' : '',
			'date'        => $vs_date,
			'materiaux'   => trim((string)($va_a['mst'] ?? '')),
			'dimensions'  => $va_dim,
			// format des fiches Cnap saisies a la main : « 48 cm », « 99,5 cm »
			'unite_dimensions' => 'cm',
			// item « CNAP » de « Propriétaire (nouveau) » et entite 2494 (celle d'importCulture)
			'proprietaire' => ['item' => 'cnap', 'entite' => 2494, 'nom' => 'Centre national des arts plastiques'],
			'auteurs'     => $va_auteurs,
			'non_repris'  => $va_non_repris,
			'source'      => 'Cnap '.($va_a['inventory'] ?? '').' (navigart '.($va_a['_id'] ?? '').')'
		];
	}
	# -------------------------------------------------------
}
