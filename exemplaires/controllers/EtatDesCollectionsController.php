<?php
/**
 * EtatDesCollectionsController
 *
 * Controller for the etat_des_collections plugin.
 * Editeur CKEditor 4 en popup, parametrable par champ (liste blanche) :
 *   - etat_collections_revue (type « Etat des collections »)
 *   - notes_dossiersdoc      (type « Documentation publicitaire » = « Description du contenu »)
 */

class EtatDesCollectionsController extends ActionController {

	// Liste blanche des elements editables via ce popup. Empeche d'editer un
	// attribut arbitraire via le parametre ?element.
	private $opa_allowed_elements = array('etat_collections_revue', 'notes_dossiersdoc');

	private function _ckElement($ps_code) {
		return in_array($ps_code, $this->opa_allowed_elements, true) ? $ps_code : 'etat_collections_revue';
	}

    /**
     * Index action - displays the etat_des_collections_popup_html view
     */
    public function Index() {
		$id = $this->request->getParameter('id', pInteger);
		$element = $this->_ckElement($this->request->getParameter('element', pString));
		$this->view->setVar('id', $id);
		$this->view->setVar('element', $element);

        return $this->render('etat_des_collections_popup_html.php');
    }

	public function Update() {
		// Garde-fou : des donnees ont ete envoyees (Content-Length > 0) mais $_POST est
		// vide. Deux causes possibles : (a) depassement de post_max_size, ou (b) PHP n'a
		// pas pu bufferiser le POST (repertoire temporaire injoignable -- ex. montage
		// PrivateTmp d'Apache perime : redemarrer Apache). Dans les deux cas on remonte
		// une vraie erreur au lieu d'un "faux" succes silencieux.
		if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
			@error_log("EtatDesCollections: POST vide, CONTENT_LENGTH=".($_SERVER['CONTENT_LENGTH']??0)." (post_max_size=".ini_get('post_max_size')." / repertoire temporaire PHP ?)");
			$this->response->setHTTPResponseCode(500, 'POST not received');
			print "Enregistrement impossible : le serveur n'a pas recu les donnees (repertoire temporaire PHP injoignable ou contenu trop volumineux). Contactez l'administrateur.";
			return;
		}

		$id = $this->request->getParameter('id', pInteger);
		$element = $this->_ckElement($this->request->getParameter('element', pString));
		$value = $this->request->getParameter('value', pString);

		$vt_object = new ca_objects($id);
		if(!$vt_object->getPrimaryKey()) {
			$this->response->setHTTPResponseCode(404, 'Not Found');
			print "Notice introuvable (id ".(int)$id.").";
			return;
		}
		$vt_object->setMode(ACCESS_WRITE);
		$current_value = $vt_object->getWithTemplate("^ca_objects.".$element);
		if($current_value != $value) {
			$vt_object->removeAttributes($element);
			$vt_object->addAttribute(array($element => $value), $element);
			$vt_object->update();
			// On ne masque plus les echecs : si update() a produit des erreurs, on
			// remonte un HTTP 500 pour que le .fail() cote JS s'affiche vraiment.
			if($vt_object->numErrors() > 0) {
				$this->response->setHTTPResponseCode(500, 'Save failed');
				print "Erreur d'enregistrement : ".join('; ', $vt_object->getErrors());
				return;
			}
		}
		$this->view->setVar('id', $id);
		return $this->render('etat_collections_revue_updated_html.php');
	}
}
