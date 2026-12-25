<?php
/* ----------------------------------------------------------------------
 * ImportMobilierNational : recherche, apercu et import d'une notice du Mobilier national
 * (API JSON de collection.mobilier-national.fr). Mantis 0053055.
 * ----------------------------------------------------------------------
 */
require_once(__CA_APP_DIR__.'/plugins/ImportMobilierNational/lib/sourceMobilierNational.php');

class ImportController extends ActionController {
	# -------------------------------------------------------
	protected $config;		// plugin configuration file

	# -------------------------------------------------------
	/**
	 * Mantis 0053055 : acces reserve aux comptes portant l'action de la cle controle_action de
	 * conf/ImportMobilierNational.conf. Sans ce droit, redirection vers la page "Access denied"
	 * (2320) : l'action n'est pas executee.
	 */
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$this->config = Configuration::load(__CA_APP_DIR__.'/plugins/ImportMobilierNational/conf/ImportMobilierNational.conf');
		$vs_action = trim((string)$this->config->get('controle_action'));
		if (!$po_request->getUser() || ($vs_action === '') || !$po_request->getUser()->canDoAction($vs_action)) {
			$po_response->setRedirect($po_request->config->get('error_display_url').'/n/2320?r='.urlencode($po_request->getFullUrlPath()));
			return;
		}
	}
	# -------------------------------------------------------
	public function Index() {
		$this->view->setVar('recherche', '');
		$this->render("index_html.php");
	}
	# -------------------------------------------------------
	public function Search() {
		$vs_recherche = trim($this->request->getParameter("search", pString));
		$vn_page = max(1, (int)$this->request->getParameter("page", pInteger));
		$this->view->setVar('recherche', $vs_recherche);
		$this->view->setVar('page', $vn_page);
		$this->view->setVar('erreur', null);
		$this->view->setVar('resultats', null);
		if ($vs_recherche === '') {
			$this->view->setVar('erreur', 'Saisissez un numéro d\'inventaire ou des mots à chercher.');
		} elseif (!($va_res = SourceMobilierNational::rechercher($vs_recherche, $vn_page, $vs_erreur))) {
			$this->view->setVar('erreur', $vs_erreur);
		} else {
			foreach ($va_res['notices'] as $vn_i => $va_n) {
				$va_res['notices'][$vn_i]['_numero'] = SourceMobilierNational::numero($va_n['inventory_id'] ?? '');
				$va_res['notices'][$vn_i]['_existante'] = ImportObjetCulture::ficheExistante($va_res['notices'][$vn_i]['_numero']);
			}
			$this->view->setVar('resultats', $va_res);
		}
		$this->render("search_results_html.php");
	}
	# -------------------------------------------------------
	public function Details() {
		$vs_inv = $this->request->getParameter("idno", pString);
		$this->view->setVar('inventaire', $vs_inv);
		if (!($va_p = SourceMobilierNational::notice($vs_inv, $vs_erreur))) {
			$this->view->setVar('erreur', $vs_erreur);
			$this->render("details_html.php");
			return;
		}
		$this->view->setVar('erreur', null);
		$this->view->setVar('produit', $va_p);
		$this->view->setVar('lien_public', SourceMobilierNational::lienPublic($vs_inv));
		$this->view->setVar('apercu', ImportObjetCulture::previsualiser(SourceMobilierNational::fiche($va_p)));
		$this->render("details_html.php");
	}
	# -------------------------------------------------------
	public function Import() {
		$vs_inv = $this->request->getParameter("idno", pString);
		$this->view->setVar('inventaire', $vs_inv);
		$this->view->setVar('lien_public', SourceMobilierNational::lienPublic($vs_inv));
		if (strtoupper((string)$this->request->getRequestMethod()) !== 'POST') {
			$this->view->setVar('resultat', ['ok' => false, 'object_id' => null, 'message' => 'L\'import se lance depuis le bouton « Importer » de la notice.', 'repris' => [], 'non_repris' => []]);
		} elseif (!($va_p = SourceMobilierNational::notice($vs_inv, $vs_erreur))) {
			$this->view->setVar('resultat', ['ok' => false, 'object_id' => null, 'message' => $vs_erreur, 'repris' => [], 'non_repris' => []]);
		} else {
			$this->view->setVar('resultat', ImportObjetCulture::importer(SourceMobilierNational::fiche($va_p)));
		}
		$this->render("import_resultat_html.php");
	}
	# -------------------------------------------------------
}
