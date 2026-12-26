<?php
/**
 * bookCovers — affiche la couverture d'un livre dans l'inspecteur de l'éditeur.
 *
 * Extrait du greffon « exemplaires » du CIVA, où la fonction était mêlée à des
 * éléments propres à ce client (formulaire « Ajouter un exemplaire »,
 * type_id codé en dur, liens museesDeFrance). Ici elle est seule et
 * paramétrable.
 *
 * Deux sources, interrogées par ISBN :
 *   - OpenLibrary, en image directe ;
 *   - Google Books, en appel JavaScript, qui sert de recours si OpenLibrary
 *     ne connaît pas l'ISBN.
 *
 * ⚠️ Dans la version d'origine, la partie Google Books ne faisait RIEN : la
 *    boucle qui affecte la vignette était commentée. Seule la couverture
 *    OpenLibrary s'affichait. Elle est ici rétablie et fonctionnelle.
 * ⚠️ OpenLibrary renvoie une image de 1 pixel quand l'ISBN est inconnu. On
 *    masque donc l'image si elle est trop petite, sans quoi l'inspecteur
 *    affiche un artefact.
 *
 * IdéesCulture, 01/12/2026.
 */
class bookCoversPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $opo_config;
	private $ops_plugin_path;

	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Affiche la couverture du livre depuis OpenLibrary et Google Books');
		parent::__construct();

		$vs_base = __CA_BASE_DIR__ . "/app/plugins/bookCovers";
		// une configuration locale, si elle existe, prime sur celle livrée
		if (file_exists($vs_base . '/conf/local/book_covers.conf')) {
			$this->opo_config = Configuration::load($vs_base . '/conf/local/book_covers.conf');
		} else {
			$this->opo_config = Configuration::load($vs_base . '/conf/book_covers.conf');
		}
	}

	# -------------------------------------------------------
	public function checkStatus() {
		return array(
			'description'  => $this->getDescription(),
			'errors'       => array(),
			'warnings'     => array(),
			'available'    => ((bool)$this->opo_config->get('enabled'))
		);
	}

	# -------------------------------------------------------
	/**
	 * Ajoute la couverture dans l'inspecteur de l'éditeur d'objets.
	 */
	public function hookAppendToEditorInspector(array $va_params = array()) {
		if (!(bool)$this->opo_config->get('enabled')) { return $va_params; }

		$t_item = caGetOption('t_item', $va_params, null);
		if (!$t_item) { return $va_params; }

		// ⚠️ LA CLÉ EST « caEditorInspectorAppend ». C'est elle que lit
		//    displayHelpers.php, aussi bien en CA 1.7 qu'en 2.0. Écrire dans
		//    une autre clé ne produit AUCUNE erreur : le greffon se charge,
		//    se déclare disponible, et n'affiche simplement rien.
		// ⚠️ Cumulatif : un autre greffon a pu écrire avant nous, on ajoute
		//    à la suite au lieu d'écraser.
		$vs_buf = isset($va_params['caEditorInspectorAppend']) ? $va_params['caEditorInspectorAppend'] : '';

		if ($t_item->tableName() !== 'ca_objects') { return $va_params; }

		// restriction par type de notice, si la configuration en impose une
		$va_types = $this->opo_config->getList('types');
		if (is_array($va_types) && sizeof($va_types) && !in_array($t_item->getTypeCode(), $va_types)) {
			return $va_params;
		}

		// ne rien afficher si la notice porte déjà une image
		if ((bool)$this->opo_config->get('only_when_no_representation')) {
			// A record being created has no representation list yet (null, not an empty array)
			$va_representations = $t_item->getRepresentations(array('original'));
			if (is_array($va_representations) && sizeof($va_representations)) { return $va_params; }
		}

		$vs_champ = $this->opo_config->get('isbn_element');
		if (!$vs_champ) { $vs_champ = 'ca_objects.idno'; }
		$vs_isbn_brut = trim((string)$t_item->get($vs_champ));
		// un ISBN s'écrit avec ou sans tirets selon les saisies : on normalise
		// A field may hold several ISBN ("978-2-07-036002-4 ; 2-07-036002-4"): the first well-formed one is used
		$vs_isbn = '';
		foreach (preg_split('/[;,\/|\n]+/', $vs_isbn_brut) as $vs_candidat) {
			$vs_candidat = preg_replace('/[^0-9Xx]/', '', $vs_candidat);
			if (in_array(strlen($vs_candidat), array(10, 13), true)) { $vs_isbn = $vs_candidat; break; }
		}
		if ($vs_isbn === '') { return $va_params; }

		$vn_hauteur = (int)$this->opo_config->get('max_height');
		if ($vn_hauteur < 40) { $vn_hauteur = 200; }
		$vs_id = 'bookCover' . (int)$t_item->getPrimaryKey();

		$vs_buf .= "<div class='bookCovers' style='text-align:center;width:100%;margin:10px 0;'>"
			. "<img id='{$vs_id}' alt='' style='max-height:{$vn_hauteur}px;width:auto;display:none;'/>"
			. "</div>";

		$vs_openlibrary = "https://covers.openlibrary.org/b/isbn/" . rawurlencode($vs_isbn) . "-M.jpg";
		$vb_google = (bool)$this->opo_config->get('use_google_books');

		$vs_buf .= "<script type='text/javascript'>
jQuery(function($) {
	var cible = $('#{$vs_id}');
	var isbn = " . json_encode($vs_isbn) . ";

	// OpenLibrary renvoie une image de 1 pixel quand l'ISBN lui est inconnu :
	// on ne l'affiche que si elle a une taille plausible.
	function essaieOpenLibrary(suite) {
		var img = new Image();
		img.onload = function() {
			if (img.naturalWidth > 10 && img.naturalHeight > 10) {
				cible.attr('src', img.src).show();
			} else { suite(); }
		};
		img.onerror = suite;
		img.src = " . json_encode($vs_openlibrary) . ";
	}

	function essaieGoogleBooks() {
		" . ($vb_google ? "
		$.ajax({
			dataType: 'json',
			url: 'https://www.googleapis.com/books/v1/volumes?q=isbn:' + encodeURIComponent(isbn)
		}).done(function(reponse) {
			if (reponse && reponse.totalItems && reponse.items && reponse.items.length) {
				var info = reponse.items[0].volumeInfo || {};
				var liens = info.imageLinks || {};
				var url = liens.thumbnail || liens.smallThumbnail;
				if (url) { cible.attr('src', url.replace(/^http:/, 'https:')).show(); }
			}
		});" : "/* Google Books désactivé par la configuration */") . "
	}

	essaieOpenLibrary(essaieGoogleBooks);
});
</script>";

		$va_params['caEditorInspectorAppend'] = $vs_buf;
		return $va_params;
	}

	# -------------------------------------------------------
	public function hookRenderMenuBar($pa_menu_bar) { return $pa_menu_bar; }
	public function hookRenderWidgets($pa_widgets_config) { return $pa_widgets_config; }
	# -------------------------------------------------------
}
