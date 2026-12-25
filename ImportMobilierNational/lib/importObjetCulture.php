<?php
/* ----------------------------------------------------------------------
 * Mantis 0053055 : moteur d'import commun a ImportMobilierNational et ImportCnap.
 *
 * Chaque source fournit une fiche normalisee (voir ImportObjetCulture::importer()) et la liste
 * des champs source qu'elle n'a pas pu reprendre. Le moteur cree la fiche Objet dans les champs
 * du profil actuel et renvoie le compte rendu : champs repris, champs non repris avec la raison.
 * Rien n'est ignore en silence.
 * ----------------------------------------------------------------------
 */
require_once(__CA_MODELS_DIR__.'/ca_objects.php');
require_once(__CA_MODELS_DIR__.'/ca_lists.php');
require_once(__CA_MODELS_DIR__.'/ca_list_items.php');
require_once(__CA_MODELS_DIR__.'/ca_entities.php');
require_once(__CA_MODELS_DIR__.'/ca_locales.php');
require_once(__CA_MODELS_DIR__.'/ca_metadata_elements.php');
require_once(__CA_LIB_DIR__.'/Parsers/TimeExpressionParser.php');

class ImportObjetCulture {
	# -------------------------------------------------------
	const TYPE_OBJET      = 'en_cours';     // type des fiches Objet creees (affiche « En cours »)
	const TYPE_ENTITE     = 'ind';          // type des entites auteurs creees (affiche « Individu »)
	const LISTE_CAT_TYPO  = 'Categorie';    // liste de l'element cat_typo
	const REL_AUTEUR      = 'auteur';       // type de relation objet -> entite
	const ELEMENT_PROPRIETAIRE = 'proprietaire';  // « Propriétaire (nouveau) », liste deposant_list
	const LISTE_PROPRIETAIRE   = 'deposant_list';
	const REL_PROPRIETAIRE     = 'deposant';      // relation objet -> entite, affichee « Propriétaire (ancien) »
	const LOCALE          = 'fr_FR';
	# -------------------------------------------------------
	/** Texte en minuscules, sans accents ni ponctuation, pour comparer des libelles. */
	static public function normaliser($ps_texte) {
		$vs = mb_strtolower(trim(strip_tags((string)$ps_texte)), 'UTF-8');
		$vs = strtr($vs, ['à'=>'a','â'=>'a','ä'=>'a','á'=>'a','ç'=>'c','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','î'=>'i','ï'=>'i','ô'=>'o','ö'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ÿ'=>'y','œ'=>'oe','æ'=>'ae','’'=>"'"]);
		$vs = preg_replace('![^a-z0-9]+!', ' ', $vs);
		return trim($vs);
	}
	# -------------------------------------------------------
	/**
	 * Fiche Objet active portant deja ce numero d'inventaire (numero_inventaire), ou null.
	 * S'appuie sur le plugin numeroInventaireUnique (ticket 0053060) quand il est present.
	 */
	static public function ficheExistante($ps_numero) {
		$vs_numero = trim((string)$ps_numero);
		if ($vs_numero === '') { return null; }
		$vs_chemin = __CA_APP_DIR__.'/plugins/numeroInventaireUnique';
		if (file_exists($vs_chemin.'/numeroInventaireUniquePlugin.php')) {
			require_once($vs_chemin.'/numeroInventaireUniquePlugin.php');
			$o_plugin = new numeroInventaireUniquePlugin($vs_chemin);
			return $o_plugin->ficheExistante($vs_numero, 0);
		}
		$q = (new Db())->query("
			SELECT o.object_id FROM ca_attribute_values v
			INNER JOIN ca_attributes a ON a.attribute_id = v.attribute_id AND a.table_num = 57
			INNER JOIN ca_objects o ON o.object_id = a.row_id AND o.deleted = 0
			WHERE v.element_id = ? AND TRIM(v.value_longtext1) = ? LIMIT 1
		", [(int)ca_metadata_elements::getElementID('numero_inventaire'), $vs_numero]);
		return $q->nextRow() ? ['object_id' => (int)$q->get('object_id'), 'libelle' => '', 'titre' => ''] : null;
	}
	# -------------------------------------------------------
	/** Message de refus pour un numero deja present, avec le lien vers la fiche existante. */
	static public function messageDoublon($ps_numero, $pa_fiche) {
		$vs_nom = trim((string)($pa_fiche['titre'] ?: $pa_fiche['libelle']));
		return 'Le numéro d\'inventaire « '.htmlspecialchars($ps_numero).' » est déjà porté par la fiche '
			.($vs_nom !== '' ? '« '.htmlspecialchars($vs_nom).' » ' : '').'(id '.(int)$pa_fiche['object_id'].'). '
			.'<a href="'.__CA_URL_ROOT__.'/index.php/editor/objects/ObjectEditor/Edit/object_id/'.(int)$pa_fiche['object_id'].'">Ouvrir la fiche existante</a>. '
			.'Aucune fiche n\'a été créée.';
	}
	# -------------------------------------------------------
	/**
	 * Fiches Objet actives dont le numero appartient au meme ensemble que $ps_racine :
	 * « GML 158 », « GML 158/3 », « FNAC 04-611 (2) », « FNAC 04-611 (1 à 3) ». Au plus 10.
	 */
	static public function fichesMemeRacine($ps_racine) {
		$vs_r = trim((string)$ps_racine);
		if ($vs_r === '') { return []; }
		$q = (new Db())->query("
			SELECT DISTINCT o.object_id, TRIM(v.value_longtext1) numero FROM ca_attribute_values v
			INNER JOIN ca_attributes a ON a.attribute_id = v.attribute_id AND a.table_num = 57
			INNER JOIN ca_objects o ON o.object_id = a.row_id AND o.deleted = 0
			WHERE v.element_id = ? AND (TRIM(v.value_longtext1) = ? OR v.value_longtext1 LIKE ? OR v.value_longtext1 LIKE ?)
			ORDER BY o.object_id LIMIT 10
		", [(int)ca_metadata_elements::getElementID('numero_inventaire'), $vs_r, $vs_r.'/%', $vs_r.' (%']);
		$va = []; while ($q->nextRow()) { $va[] = ['object_id' => (int)$q->get('object_id'), 'numero' => (string)$q->get('numero')]; }
		return $va;
	}
	# -------------------------------------------------------
	static private function listeFiches($pa_fiches) {
		return join(', ', array_map(function($f) { return '<a href="'.__CA_URL_ROOT__.'/index.php/editor/objects/ObjectEditor/Edit/object_id/'.(int)$f['object_id'].'">'.htmlspecialchars($f['numero']).'</a>'; }, $pa_fiches));
	}
	# -------------------------------------------------------
	/**
	 * Item de la liste cat_typo correspondant au premier candidat reconnu (du plus precis au plus
	 * general), compare sur le libelle ou l'idno normalise. Renvoie [item_id, libelle] ou null.
	 */
	static public function trouverCatTypo($pa_candidats) {
		static $s_index = null;
		if ($s_index === null) {
			$s_index = [];
			$q = (new Db())->query("
				SELECT i.item_id, i.idno, i.parent_id, l.name_singular, p.parent_id grand_parent
				FROM ca_list_items i
				INNER JOIN ca_lists li ON li.list_id = i.list_id AND li.list_code = ?
				INNER JOIN ca_list_item_labels l ON l.item_id = i.item_id AND l.is_preferred = 1
				LEFT JOIN ca_list_items p ON p.item_id = i.parent_id
				WHERE i.deleted = 0 AND i.parent_id IS NOT NULL
			", [self::LISTE_CAT_TYPO]);
			while ($q->nextRow()) {
				// typologies (niveau 2) prioritaires sur les categories (niveau 1) a libelle egal
				$vn_niveau = $q->get('grand_parent') ? 2 : 1;
				foreach ([self::normaliser($q->get('name_singular')), self::normaliser($q->get('idno'))] as $vs_cle) {
					if ($vs_cle === '') { continue; }
					if (!isset($s_index[$vs_cle]) || ($s_index[$vs_cle][2] < $vn_niveau)) {
						$s_index[$vs_cle] = [(int)$q->get('item_id'), (string)$q->get('name_singular'), $vn_niveau];
					}
				}
			}
		}
		foreach ($pa_candidats as $vs_candidat) {
			$vs_cle = self::normaliser($vs_candidat);
			if ($vs_cle === '') { continue; }
			foreach ([$vs_cle, preg_replace('!s$!', '', $vs_cle)] as $vs_essai) {
				if (isset($s_index[$vs_essai])) { return [$s_index[$vs_essai][0], $s_index[$vs_essai][1]]; }
			}
		}
		// second passage : premier mot de chaque candidat (« Fauteuil Jockey » -> « fauteuil »)
		foreach ($pa_candidats as $vs_candidat) {
			$va_mots = explode(' ', self::normaliser($vs_candidat));
			if ((sizeof($va_mots) < 2) || (strlen($va_mots[0]) < 4)) { continue; }
			foreach ([$va_mots[0], preg_replace('!s$!', '', $va_mots[0])] as $vs_essai) {
				if (isset($s_index[$vs_essai])) { return [$s_index[$vs_essai][0], $s_index[$vs_essai][1]]; }
			}
		}
		return null;
	}
	# -------------------------------------------------------
	/**
	 * Entites existantes dont le nom et le prenom correspondent, sans casse ni accents. L'ordre est
	 * indifferent : dans la base, le NOM est le plus souvent range dans forename et le prenom dans
	 * surname. Renvoie [[entity_id, nom affiche], ...] (vide si aucune).
	 */
	static public function trouverEntites($pa_auteur) {
		$va_cherche = array_values(array_filter([self::normaliser($pa_auteur['nom'] ?? ''), self::normaliser($pa_auteur['prenom'] ?? '')], 'strlen'));
		if (!sizeof($va_cherche)) { return []; }
		sort($va_cherche);
		$vs_cle = join(' ', $va_cherche);
		$va_mots = explode(' ', self::normaliser($pa_auteur['nom'] ?? '') ?: $va_cherche[0]);
		$q = (new Db())->query("
			SELECT DISTINCT l.entity_id, l.forename, l.surname, l.displayname FROM ca_entity_labels l
			INNER JOIN ca_entities e ON e.entity_id = l.entity_id AND e.deleted = 0
			WHERE l.forename LIKE ? OR l.surname LIKE ? OR l.displayname LIKE ?
		", ['%'.$va_mots[0].'%', '%'.$va_mots[0].'%', '%'.$va_mots[0].'%']);
		$va_res = [];
		while ($q->nextRow()) {
			$va_l = array_values(array_filter([self::normaliser($q->get('forename')), self::normaliser($q->get('surname'))], 'strlen'));
			sort($va_l);
			$va_d = explode(' ', self::normaliser($q->get('displayname'))); sort($va_d);
			$va_c = explode(' ', $vs_cle); sort($va_c);
			if ((join(' ', $va_l) === $vs_cle) || ($va_d === $va_c)) { $va_res[(int)$q->get('entity_id')] = [(int)$q->get('entity_id'), (string)$q->get('displayname')]; }
		}
		return array_values($va_res);
	}
	# -------------------------------------------------------
	/** Nom affiche d'une entite creee, selon la convention de la base : « NOM Prénom ». */
	static public function nomEntite($pa_auteur) {
		return trim(mb_strtoupper(trim((string)($pa_auteur['nom'] ?? '')), 'UTF-8').' '.trim((string)($pa_auteur['prenom'] ?? '')));
	}
	# -------------------------------------------------------
	/** Cree une entite de type personne (Individu) selon la convention de la base. [id, nom] ou null. */
	static private function creerEntite($pa_auteur, $pn_locale, &$ps_erreur) {
		$vs_nom = mb_strtoupper(trim((string)($pa_auteur['nom'] ?? '')), 'UTF-8');
		$vs_prenom = trim((string)($pa_auteur['prenom'] ?? ''));
		$vs_aff = self::nomEntite($pa_auteur);
		$t_ent = new ca_entities();
		$t_ent->setMode(ACCESS_WRITE);
		$t_ent->set(['type_id' => self::TYPE_ENTITE, 'idno' => $vs_aff, 'locale_id' => $pn_locale]);
		$t_ent->insert();
		if ($t_ent->numErrors()) { $ps_erreur = join(' ; ', $t_ent->getErrors()); return null; }
		// convention de la base : NOM dans forename, prenom dans surname
		$t_ent->addLabel(['forename' => $vs_nom, 'surname' => $vs_prenom, 'displayname' => $vs_aff], $pn_locale, null, true);
		if ($t_ent->numErrors()) { $ps_erreur = join(' ; ', $t_ent->getErrors()); $t_ent->delete(true, ['hard' => true]); return null; }
		return [(int)$t_ent->getPrimaryKey(), $vs_aff];
	}
	# -------------------------------------------------------
	/**
	 * Proprietaire de la source : item de la liste « Propriétaire (nouveau) » designe par son idno,
	 * entite existante designee par son id. Rien n'est cree : introuvable vaut null.
	 * Renvoie ['item' => [item_id, libelle]|null, 'entite' => [entity_id, nom]|null].
	 */
	static public function trouverProprietaire($pa_prop) {
		$va_res = ['item' => null, 'entite' => null];
		$q = (new Db())->query("
			SELECT i.item_id, l.name_singular FROM ca_list_items i
			INNER JOIN ca_lists li ON li.list_id = i.list_id AND li.list_code = ?
			INNER JOIN ca_list_item_labels l ON l.item_id = i.item_id AND l.is_preferred = 1
			WHERE i.deleted = 0 AND i.idno = ? LIMIT 1
		", [self::LISTE_PROPRIETAIRE, (string)($pa_prop['item'] ?? '')]);
		if ($q->nextRow()) { $va_res['item'] = [(int)$q->get('item_id'), (string)$q->get('name_singular')]; }
		$q = (new Db())->query("
			SELECT e.entity_id, l.displayname FROM ca_entities e
			INNER JOIN ca_entity_labels l ON l.entity_id = e.entity_id AND l.is_preferred = 1
			WHERE e.deleted = 0 AND e.entity_id = ? LIMIT 1
		", [(int)($pa_prop['entite'] ?? 0)]);
		if ($q->nextRow()) { $va_res['entite'] = [(int)$q->get('entity_id'), (string)$q->get('displayname')]; }
		return $va_res;
	}
	# -------------------------------------------------------
	/**
	 * Longueur (nombre en metres) au format des fiches saisies a la main : virgule decimale, espace,
	 * unite. En metres : deux decimales, trois si besoin, aucune pour un entier (0.6 -> "0,60 m",
	 * 1.045 -> "1,045 m", 2 -> "2 m"). En centimetres : decimales utiles seulement (0.48 -> "48 cm",
	 * 0.785 -> "78,5 cm").
	 */
	static public function longueur($pn_metres, $ps_unite = 'm') {
		if ($ps_unite === 'cm') {
			return rtrim(rtrim(number_format((float)$pn_metres * 100, 2, ',', ''), '0'), ',').' cm';
		}
		$vs = number_format((float)$pn_metres, 3, ',', '');
		if (substr($vs, -4) === ',000') { return substr($vs, 0, -4).' m'; }
		return ((substr($vs, -1) === '0') ? substr($vs, 0, -1) : $vs).' m';
	}
	# -------------------------------------------------------
	/**
	 * Previsualisation : ce que l'import ecrirait, sans rien ecrire. Meme format que importer().
	 */
	static public function previsualiser($pa_fiche) {
		return self::traiter($pa_fiche, false);
	}
	# -------------------------------------------------------
	/**
	 * Cree la fiche Objet. $pa_fiche :
	 *  numero        numero d'inventaire (numero_inventaire)
	 *  libelle       libelle prefere (ecran : Description)
	 *  titre         titre (element titre), facultatif
	 *  cat_typo      candidats pour cat_typo, du plus precis au plus general
	 *  description   description_longue (HTML simple)
	 *  date          date_creation (expression de date)
	 *  materiaux     materiaux_tech (texte)
	 *  dimensions    ['hauteur' => m, 'largeur' => m, 'longueur' => m] (metres)
	 *  unite_dimensions  unite ecrite dans la fiche : 'm' (defaut) ou 'cm'
	 *  proprietaire  ['item' => idno dans deposant_list, 'entite' => entity_id, 'nom' => nom affiche], facultatif
	 *  auteurs       noms d'auteurs (relation auteur vers une entite existante)
	 *  non_repris    [ [champ source, valeur, raison], ... ] fournis par la source
	 * Renvoie ['ok' => bool, 'object_id' => int|null, 'message' => string,
	 *          'repris' => [ [champ CA, valeur], ... ], 'non_repris' => [ [champ, valeur, raison], ... ]]
	 */
	static public function importer($pa_fiche) {
		return self::traiter($pa_fiche, true);
	}
	# -------------------------------------------------------
	static private function traiter($pa_fiche, $pb_ecrire) {
		$va_res = ['ok' => false, 'object_id' => null, 'message' => '', 'repris' => [], 'non_repris' => (array)($pa_fiche['non_repris'] ?? [])];
		$vs_numero = trim((string)($pa_fiche['numero'] ?? ''));
		if ($vs_numero === '') { $va_res['message'] = 'La notice source n\'a pas de numéro d\'inventaire : aucune fiche créée.'; return $va_res; }
		if ($va_existante = self::ficheExistante($vs_numero)) {
			$va_res['message'] = self::messageDoublon($vs_numero, $va_existante);
			$va_res['doublon'] = $va_existante;
			return $va_res;
		}
		// ensembles : la base numerote souvent les pieces (« GML 158/3 », « FNAC 04-611 (2) ») quand la
		// source publie l'ensemble (« GML-158-000 », « FNAC 04-611 (1 à 3) »)
		$va_res['avertissements'] = [];
		if (($vs_racine = trim((string)($pa_fiche['racine'] ?? ''))) !== '' && sizeof($va_freres = self::fichesMemeRacine($vs_racine))) {
			if (!empty($pa_fiche['ensemble'])) {
				$va_res['message'] = 'La notice « '.htmlspecialchars($vs_numero).' » décrit l\'ensemble '.htmlspecialchars($vs_racine).', dont des éléments sont déjà dans la base : '
					.self::listeFiches($va_freres).'. Aucune fiche n\'a été créée.';
				$va_res['doublon'] = $va_freres[0];
				return $va_res;
			}
			$va_res['avertissements'][] = 'D\'autres éléments de l\'ensemble '.htmlspecialchars($vs_racine).' sont déjà dans la base : '.self::listeFiches($va_freres)
				.'. Vérifiez qu\'il ne s\'agit pas du même bien avant d\'importer.';
		}
		$vn_locale = ca_locales::codeToID(self::LOCALE);

		// calcul des valeurs, communes a la previsualisation et a l'import
		$vs_libelle = trim(strip_tags((string)($pa_fiche['libelle'] ?? '')));
		if ($vs_libelle === '') { $vs_libelle = trim(strip_tags((string)($pa_fiche['titre'] ?? ''))); }
		if ($vs_libelle === '') { $vs_libelle = $vs_numero; }
		$va_attr = [];   // element => [valeurs, libelle affiche]
		$va_attr['numero_inventaire'] = [['numero_inventaire' => $vs_numero], $vs_numero];
		if (($vs_titre = trim((string)($pa_fiche['titre'] ?? ''))) !== '') {
			$va_attr['titre'] = [['titre' => '<em>'.htmlspecialchars($vs_titre, ENT_NOQUOTES).'</em>'], $vs_titre];
		}
		if (sizeof($va_cand = array_values(array_filter((array)($pa_fiche['cat_typo'] ?? []), 'strlen')))) {
			if ($va_item = self::trouverCatTypo($va_cand)) {
				$va_attr['cat_typo'] = [['cat_typo' => $va_item[0]], $va_item[1]];
			} else {
				$va_res['non_repris'][] = ['Dénomination / domaine', join(' ; ', array_unique($va_cand)), 'aucune entrée correspondante dans la liste « Catégories et typologies »'];
			}
		}
		if (($vs_desc = trim((string)($pa_fiche['description'] ?? ''))) !== '') {
			$va_attr['description_longue'] = [['description_longue' => $vs_desc], mb_substr(strip_tags($vs_desc), 0, 120).(mb_strlen(strip_tags($vs_desc)) > 120 ? '…' : '')];
		}
		if (($vs_date = trim((string)($pa_fiche['date'] ?? ''))) !== '') {
			$o_tep = new TimeExpressionParser(null, self::LOCALE);
			if ($o_tep->parse($vs_date)) {
				$va_attr['date_creation'] = [['date_creation' => $vs_date], $vs_date];
			} else {
				$va_res['non_repris'][] = ['Date', $vs_date, 'date non reconnue par CollectiveAccess'];
			}
		}
		if (($vs_mat = trim((string)($pa_fiche['materiaux'] ?? ''))) !== '') {
			$va_attr['materiaux_tech'] = [['materiaux_tech' => $vs_mat], $vs_mat];
		}
		$va_dim = []; $va_dim_aff = [];
		foreach (['hauteur' => 'dimensions_height', 'largeur' => 'dimensions_width', 'longueur' => 'dimensions_length'] as $vs_cle => $vs_el) {
			if (isset($pa_fiche['dimensions'][$vs_cle]) && is_numeric($pa_fiche['dimensions'][$vs_cle]) && ((float)$pa_fiche['dimensions'][$vs_cle] > 0)) {
				$va_dim[$vs_el] = self::longueur($pa_fiche['dimensions'][$vs_cle], $pa_fiche['unite_dimensions'] ?? 'm');
				$va_dim_aff[] = $vs_cle.' '.$va_dim[$vs_el];
			}
		}
		if (sizeof($va_dim)) { $va_attr['dimensions'] = [$va_dim, join(', ', $va_dim_aff)]; }
		// proprietaire : item de la liste « Propriétaire (nouveau) » et relation « Propriétaire » vers
		// l'entite existante, comme l'import Donnees (importCulture). Rien n'est cree.
		$va_prop = ['item' => null, 'entite' => null];
		if (is_array($pa_fiche['proprietaire'] ?? null)) {
			$va_prop = self::trouverProprietaire($pa_fiche['proprietaire']);
			$vs_nom_prop = (string)($pa_fiche['proprietaire']['nom'] ?? '');
			if ($va_prop['item']) {
				$va_attr[self::ELEMENT_PROPRIETAIRE] = [[self::ELEMENT_PROPRIETAIRE => $va_prop['item'][0]], $va_prop['item'][1]];
			} else {
				$va_res['non_repris'][] = ['Propriétaire (nouveau)', $vs_nom_prop, 'aucune entrée correspondante dans la liste « Propriétaire (nouveau) », rien n\'est créé'];
			}
			if (!$va_prop['entite']) {
				$va_res['non_repris'][] = ['Propriétaire (ancien)', $vs_nom_prop, 'entité absente de la base, rien n\'est créé'];
			}
		}
		// auteurs : entite existante unique -> relation ; plusieurs -> signale, sans choix ; aucune -> creee (personne)
		$va_auteurs = [];   // [entity_id|null, nom affiche, auteur source]
		foreach ((array)($pa_fiche['auteurs'] ?? []) as $va_aut) {
			if (!is_array($va_aut) || (trim(($va_aut['nom'] ?? '').($va_aut['prenom'] ?? '')) === '')) { continue; }
			$vs_src = trim(($va_aut['prenom'] ?? '').' '.($va_aut['nom'] ?? ''));
			if (!empty($va_aut['non_personne'])) {
				$va_res['non_repris'][] = ['Auteur', $vs_src, 'auteur collectif ou groupe : aucune entité « personne » n\'est créée pour lui, à rattacher à la main'];
				continue;
			}
			$va_cand = self::trouverEntites($va_aut);
			if (sizeof($va_cand) === 1) {
				$va_auteurs[] = [$va_cand[0][0], $va_cand[0][1], $vs_src];
			} elseif (sizeof($va_cand) > 1) {
				$va_noms_c = array_map(function($c) { return $c[1].' (id '.$c[0].')'; }, $va_cand);
				$va_res['non_repris'][] = ['Auteur', $vs_src, 'plusieurs entités correspondent, aucune n\'est rattachée : '.join(', ', $va_noms_c)];
				$va_res['avertissements'][] = 'Auteur « '.htmlspecialchars($vs_src).' » : plusieurs entités correspondent ('.htmlspecialchars(join(', ', $va_noms_c)).'). Aucune n\'est rattachée, à choisir à la main dans la fiche.';
			} else {
				$va_auteurs[] = [null, self::nomEntite($va_aut), $vs_src, $va_aut];
			}
		}

		$va_res['repris'][] = ['Numéro d\'inventaire', $vs_numero];
		$va_res['repris'][] = ['Description (libellé)', $vs_libelle];
		$va_noms = ['titre' => 'Titre', 'cat_typo' => 'Catégories et typologies', 'description_longue' => 'Description longue',
			'date_creation' => 'Date de création', 'materiaux_tech' => 'Matériaux et techniques', 'dimensions' => 'Dimensions',
			self::ELEMENT_PROPRIETAIRE => 'Propriétaire (nouveau)'];
		foreach ($va_noms as $vs_el => $vs_nom) { if (isset($va_attr[$vs_el])) { $va_res['repris'][] = [$vs_nom, $va_attr[$vs_el][1]]; } }
		foreach ($va_auteurs as $va_ent) { $va_res['repris'][] = $va_ent[0] ? ['Auteur (entité existante)', $va_ent[1]] : ['Auteur (nouvelle entité « Individu »)', $va_ent[1]]; }
		if ($va_prop['entite']) { $va_res['repris'][] = ['Propriétaire (ancien), entité existante', $va_prop['entite'][1]]; }

		if (!$pb_ecrire) { $va_res['ok'] = true; return $va_res; }

		// ecriture
		$t_objet = new ca_objects();
		$t_objet->setMode(ACCESS_WRITE);
		$t_objet->set(['type_id' => self::TYPE_OBJET, 'idno' => '', 'locale_id' => $vn_locale]);
		$t_objet->insert();
		if ($t_objet->numErrors()) { $va_res['message'] = 'Création de la fiche impossible : '.join(' ; ', $t_objet->getErrors()); return $va_res; }
		$va_res['object_id'] = $vn_id = (int)$t_objet->getPrimaryKey();

		$va_echecs = [];
		$t_objet->addLabel(['name' => $vs_libelle], $vn_locale, null, true);
		if ($t_objet->numErrors()) { $va_echecs[] = ['Description (libellé)', $vs_libelle, join(' ; ', $t_objet->getErrors())]; $t_objet->clearErrors(); }
		$va_laisses = [];   // champs deja remplis a la creation (prepopulate...), laisses tels quels
		foreach ($va_attr as $vs_el => $va_val) {
			if (($vs_el === self::ELEMENT_PROPRIETAIRE) && sizeof($t_objet->getAttributesByElement($vs_el))) {
				$va_laisses[] = [$va_noms[$vs_el], $va_val[1]];
				continue;
			}
			// dimensions ecrites avec la virgule : lues en fr_FR quelle que soit la langue de l'interface
			global $g_ui_locale;
			$vs_locale_ui = $g_ui_locale;
			if ($vs_el === 'dimensions') { $g_ui_locale = self::LOCALE; }
			$t_objet->addAttribute(array_merge($va_val[0], ['locale_id' => $vn_locale]), $vs_el);
			$t_objet->update();
			$g_ui_locale = $vs_locale_ui;
			if ($t_objet->numErrors()) { $va_echecs[] = [$va_noms[$vs_el] ?? $vs_el, $va_val[1], join(' ; ', $t_objet->getErrors())]; $t_objet->clearErrors(); }
		}
		if ($va_prop['entite']) {
			if (sizeof($t_objet->getRelatedItems('ca_entities', ['restrictToRelationshipTypes' => [self::REL_PROPRIETAIRE]]))) {
				$va_laisses[] = ['Propriétaire (ancien), entité existante', $va_prop['entite'][1]];
			} else {
				$t_objet->addRelationship('ca_entities', $va_prop['entite'][0], self::REL_PROPRIETAIRE);
				if ($t_objet->numErrors()) { $va_echecs[] = ['Propriétaire (ancien), entité existante', $va_prop['entite'][1], join(' ; ', $t_objet->getErrors())]; $t_objet->clearErrors(); }
			}
		}
		$va_res['entites_creees'] = [];
		foreach ($va_auteurs as $va_ent) {
			$vs_lib = $va_ent[0] ? 'Auteur (entité existante)' : 'Auteur (nouvelle entité « Individu »)';
			if (!$va_ent[0]) {
				if (!($va_cree = self::creerEntite($va_ent[3], $vn_locale, $vs_err))) { $va_echecs[] = [$vs_lib, $va_ent[1], 'entité non créée : '.$vs_err]; continue; }
				$va_ent[0] = $va_cree[0];
				$va_res['entites_creees'][] = $va_cree;
			}
			$t_objet->addRelationship('ca_entities', $va_ent[0], self::REL_AUTEUR);
			if ($t_objet->numErrors()) { $va_echecs[] = [$vs_lib, $va_ent[1], join(' ; ', $t_objet->getErrors())]; $t_objet->clearErrors(); }
		}
		// un champ refuse a l'ecriture passe de « repris » a « non repris »
		foreach ($va_echecs as $va_e) {
			foreach ($va_res['repris'] as $vn_i => $va_r) { if ($va_r[0] === $va_e[0] && $va_r[1] === $va_e[1]) { unset($va_res['repris'][$vn_i]); } }
			$va_res['non_repris'][] = [$va_e[0], $va_e[1], 'refusé par CollectiveAccess : '.$va_e[2]];
		}
		foreach ($va_laisses as $va_l) {
			foreach ($va_res['repris'] as $vn_i => $va_r) { if ($va_r[0] === $va_l[0] && $va_r[1] === $va_l[1]) { unset($va_res['repris'][$vn_i]); } }
			$va_res['non_repris'][] = [$va_l[0], $va_l[1], 'champ déjà rempli à la création, laissé tel quel'];
		}
		$va_res['repris'] = array_values($va_res['repris']);
		$va_res['ok'] = true;
		$va_res['message'] = 'Fiche créée (id '.$vn_id.').';
		return $va_res;
	}
	# -------------------------------------------------------
	/** Liste des champs source non vides que la source n'a pas consommes : [champ, valeur, raison]. */
	static public function champsRestants($pa_source, $pa_consommes, $pa_ignores_techniques, $ps_raison = 'pas de champ correspondant dans la fiche Objet') {
		$va_res = [];
		foreach ($pa_source as $vs_cle => $vm_val) {
			if (in_array($vs_cle, $pa_consommes, true) || in_array($vs_cle, $pa_ignores_techniques, true)) { continue; }
			$vs_val = is_array($vm_val) ? self::aplatir($vm_val) : trim(strip_tags((string)$vm_val));
			if ($vs_val === '' || $vs_val === '[]') { continue; }
			$va_res[] = [$vs_cle, mb_substr($vs_val, 0, 300).(mb_strlen($vs_val) > 300 ? '…' : ''), $ps_raison];
		}
		return $va_res;
	}
	# -------------------------------------------------------
	static public function aplatir($pa_val) {
		$va = [];
		array_walk_recursive($pa_val, function($v, $k) use (&$va) { if (in_array($k, ['name', 'notice', 'path', 'file_name'], true) || is_int($k)) { if (is_scalar($v) && trim((string)$v) !== '') { $va[] = trim((string)$v); } } });
		return join(' ; ', array_unique($va));
	}
	# -------------------------------------------------------
	/** Lecture JSON d'une URL, avec delai et message d'erreur lisible. */
	static public function lireJSON($ps_url, &$ps_erreur = null) {
		$o_curl = curl_init($ps_url);
		curl_setopt_array($o_curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30,
			CURLOPT_HTTPHEADER => ['Accept: application/json'], CURLOPT_USERAGENT => 'CollectiveAccess ministere de la Culture (import)']);
		$vs_corps = curl_exec($o_curl);
		$vn_code = (int)curl_getinfo($o_curl, CURLINFO_HTTP_CODE);
		$vs_err = curl_error($o_curl);
		curl_close($o_curl);
		if ($vs_corps === false || $vn_code >= 400) { $ps_erreur = 'Le service distant ne répond pas correctement ('.($vs_err ?: 'code HTTP '.$vn_code).').'; return null; }
		$va = json_decode($vs_corps, true);
		if (!is_array($va)) { $ps_erreur = 'Réponse illisible du service distant.'; return null; }
		return $va;
	}
	# -------------------------------------------------------
}
