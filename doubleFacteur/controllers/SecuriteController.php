<?php
/* ----------------------------------------------------------------------
 * app/plugins/doubleFacteur/controllers/SecuriteController.php
 * ----------------------------------------------------------------------
 * Écran d'enrôlement en libre-service pour la double authentification (TOTP).
 *
 * Quatre garde-fous, à conserver en cas de modification :
 *
 *  1. Un utilisateur n'agit QUE sur son propre compte. L'identifiant vient de
 *     la session, jamais d'un paramètre de la requête.
 *  2. L'activation n'est effective qu'APRÈS saisie d'un code valide. Le secret
 *     reste en attente dans la session tant que l'utilisateur n'a pas prouvé
 *     que son téléphone le reconnaît. Sans cela, on pourrait s'enfermer dehors
 *     en quittant la page sans avoir scanné le QR code.
 *  3. La désactivation exige elle aussi un code valide, pour qu'une session
 *     volée ne puisse pas retirer la protection. En cas de perte du téléphone,
 *     c'est l'outil en ligne de commande otp_admin.php qui débloque.
 *  4. Chaque formulaire porte un jeton anti-rejeu, vérifié ici.
 * ----------------------------------------------------------------------
 */

require_once(__CA_APP_DIR__ . '/plugins/doubleFacteur/lib/otp.php');
require_once(__CA_MODELS_DIR__ . '/ca_users.php');

class SecuriteController extends ActionController {

	# -------------------------------------------------------
	/**
	 * Sans ce constructeur, le contrôleur ne déclare pas son greffon et
	 * CollectiveAccess ne sait pas où chercher la vue : l'écran tombe en
	 * erreur fatale.
	 *
	 * Aucun droit particulier n'est exigé, volontairement : tout utilisateur
	 * connecté doit pouvoir activer son propre second facteur. Le contrôle de
	 * propriété est fait dans utilisateur(), à partir de la session.
	 */
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);

		$this->ops_plugin_name = 'doubleFacteur';
		$this->ops_plugin_path = __CA_APP_DIR__ . '/plugins/' . $this->ops_plugin_name;

		$vs_conf_file = $this->ops_plugin_path . '/conf/double_facteur.conf';
		if (is_file($this->ops_plugin_path . '/conf/local/double_facteur.conf')) {
			$vs_conf_file = $this->ops_plugin_path . '/conf/local/double_facteur.conf';
		}
		if (is_file($vs_conf_file)) { $this->opo_config = Configuration::load($vs_conf_file); }
	}

	# -------------------------------------------------------
	protected function utilisateur() : ?ca_users {
		if (!$this->request->isLoggedIn()) { return null; }
		$u = new ca_users();
		return $u->load((int)$this->request->getUserID()) ? $u : null;
	}

	# -------------------------------------------------------
	/**
	 * Image PNG du QR code, en data: URI, ou null si la bibliothèque manque.
	 * La saisie manuelle de la clé reste alors possible.
	 */
	protected function qrCode(string $uri) : ?string {
		if (!class_exists('\\Com\\Tecnick\\Barcode\\Barcode')) { return null; }
		try {
			$b = new \Com\Tecnick\Barcode\Barcode();
			$png = $b->getBarcodeObj('QRCODE,M', $uri, -7, -7, 'black', [0, 0, 0, 0])->getPngData();
			return 'data:image/png;base64,' . base64_encode($png);
		} catch (\Throwable $e) {
			return null;
		}
	}

	# -------------------------------------------------------
	/**
	 * Le jeton anti-rejeu du formulaire. Un échec n'est pas une erreur de
	 * l'utilisateur : c'est presque toujours une session expirée dans un
	 * onglet resté ouvert.
	 */
	protected function jetonValide() : bool {
		return (bool)caValidateCSRFToken($this->request, null, ['notifications' => $this->notification]);
	}

	# -------------------------------------------------------
	protected function afficher(?string $message = null, ?string $type = null) {
		$u = $this->utilisateur();
		if (!$u) { $this->response->setRedirect(caNavUrl($this->request, '', 'system/auth', 'Login')); return; }

		$this->view->setVar('nom_utilisateur', $u->get('user_name'));
		$this->view->setVar('enrole', caOtpEstEnrole((int)$u->getPrimaryKey()));
		$this->view->setVar('actif', caOtpActif());
		$this->view->setVar('obligatoire', caOtpObligatoire());
		$this->view->setVar('message', $message);
		$this->view->setVar('message_type', $type);

		// Un secret en attente de confirmation ? On réaffiche son QR code.
		$en_attente = Session::getVar('idc_otp_secret_en_attente');
		if (is_string($en_attente) && strlen($en_attente)) {
			$uri = caOtpUriEnrolement($u->get('user_name'), $en_attente);
			$this->view->setVar('secret_en_attente', $en_attente);
			$this->view->setVar('secret_lisible', trim(chunk_split($en_attente, 4, ' ')));
			$this->view->setVar('qr_code', $this->qrCode($uri));
			$this->view->setVar('uri_enrolement', $uri);
		}
		$this->render('securite_otp_html.php');
	}

	# -------------------------------------------------------
	public function Index() {
		$this->afficher();
	}

	# -------------------------------------------------------
	/**
	 * Prépare un secret et affiche le QR code. Rien n'est encore enregistré
	 * sur le compte : le secret attend sa confirmation.
	 */
	public function Activer() {
		if (!$this->utilisateur()) { $this->afficher(); return; }
		if (!$this->jetonValide()) {
			$this->afficher(_t('Votre session a expiré. Rechargez la page et recommencez.'), 'erreur');
			return;
		}
		Session::setVar('idc_otp_secret_en_attente', caOtpNouveauSecret());
		$this->afficher(_t("Scannez le QR code avec votre application, puis saisissez le code affiché pour confirmer."), 'info');
	}

	# -------------------------------------------------------
	/**
	 * Confirme l'activation. C'est ici, et seulement ici, que le secret est
	 * réellement posé sur le compte.
	 */
	public function Confirmer() {
		$u = $this->utilisateur();
		if (!$u) { $this->afficher(); return; }
		if (!$this->jetonValide()) {
			$this->afficher(_t('Votre session a expiré. Rechargez la page et recommencez.'), 'erreur');
			return;
		}

		$secret = Session::getVar('idc_otp_secret_en_attente');
		if (!is_string($secret) || !strlen($secret)) {
			$this->afficher(_t("Aucune activation en cours. Reprenez depuis le début."), 'erreur');
			return;
		}
		$code = (string)$this->request->getParameter('otp_code', pString);
		if (!caOtpVerifier($secret, $code)) {
			$this->afficher(_t("Ce code n'est pas valide. Vérifiez l'heure de votre téléphone et réessayez."), 'erreur');
			return;
		}
		if (!caOtpEnroler((int)$u->getPrimaryKey(), $secret)) {
			$this->afficher(_t("L'activation n'a pas pu être enregistrée. Réessayez, ou signalez-le."), 'erreur');
			return;
		}
		Session::setVar('idc_otp_secret_en_attente', '');
		$this->afficher(_t("La double authentification est maintenant active sur votre compte."), 'succes');
	}

	# -------------------------------------------------------
	/**
	 * Désactive, sur présentation d'un code valide.
	 */
	public function Desactiver() {
		$u = $this->utilisateur();
		if (!$u) { $this->afficher(); return; }
		if (!$this->jetonValide()) {
			$this->afficher(_t('Votre session a expiré. Rechargez la page et recommencez.'), 'erreur');
			return;
		}

		$secret = caOtpSecretUtilisateur((int)$u->getPrimaryKey());
		if ($secret === '') { $this->afficher(); return; }

		$code = (string)$this->request->getParameter('otp_code', pString);
		if (!caOtpVerifier($secret, $code)) {
			$this->afficher(_t("Ce code n'est pas valide. La double authentification reste active."), 'erreur');
			return;
		}
		caOtpDesenroler((int)$u->getPrimaryKey());
		Session::setVar('idc_otp_secret_en_attente', '');
		$this->afficher(_t("La double authentification a été désactivée sur votre compte."), 'succes');
	}
	# -------------------------------------------------------
}
