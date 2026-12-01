<?php
/* ----------------------------------------------------------------------
 * app/plugins/doubleFacteur/doubleFacteurPlugin.php
 * ----------------------------------------------------------------------
 * Double authentification par code à usage unique (TOTP), compatible
 * Google Authenticator.
 *
 * La classe de greffon ne porte aucune logique : elle sert à ce que
 * CollectiveAccess déclare le greffon et sache router son contrôleur
 * (module `doubleFacteur`). Sans ce fichier, app/plugins/doubleFacteur
 * existe sur le disque mais l'écran d'enrôlement répond « introuvable ».
 *
 * La mécanique est dans lib/otp.php, la vérification à la connexion dans
 * app/controllers/system/AuthController.php (greffe documentée sur place).
 *
 * IdéesCulture, 01/12/2026.
 * ----------------------------------------------------------------------
 */
class doubleFacteurPlugin extends BaseApplicationPlugin {
	# -------------------------------------------------------
	private $opo_config;
	private $ops_plugin_path;

	# -------------------------------------------------------
	public function __construct($ps_plugin_path) {
		$this->ops_plugin_path = $ps_plugin_path;
		$this->description = _t('Double authentification par code à usage unique (TOTP)');
		parent::__construct();

		$vs_base = __CA_BASE_DIR__ . '/app/plugins/doubleFacteur';
		$this->opo_config = Configuration::load(
			file_exists($vs_base . '/conf/local/double_facteur.conf')
				? $vs_base . '/conf/local/double_facteur.conf'
				: $vs_base . '/conf/double_facteur.conf'
		);
	}

	# -------------------------------------------------------
	public function checkStatus() {
		$va_avertissements = array();

		// Sans tc-lib-barcode, l'enrôlement reste possible — par saisie
		// manuelle de la clé — mais sans QR code. Autant le dire ici plutôt
		// que de laisser l'utilisateur devant un cadre vide.
		if (!class_exists('\\Com\\Tecnick\\Barcode\\Barcode')) {
			$va_avertissements[] = _t('tc-lib-barcode est absent : pas de QR code, seule la saisie manuelle de la clé sera proposée.');
		}
		if ((bool)(int)$this->opo_config->get('obligatoire')) {
			$va_avertissements[] = _t('Mode obligatoire actif : un compte non enrôlé sera refusé après %1 connexion(s).', (int)$this->opo_config->get('tolerance'));
		}

		return array(
			'description' => $this->getDescription(),
			'errors'      => array(),
			'warnings'    => $va_avertissements,
			'available'   => ((bool)(int)$this->opo_config->get('enabled'))
		);
	}

	# -------------------------------------------------------
	public function hookRenderMenuBar($pa_menu_bar) { return $pa_menu_bar; }
	public function hookRenderWidgets($pa_widgets_config) { return $pa_widgets_config; }
	# -------------------------------------------------------
}
