<?php
/* ----------------------------------------------------------------------
 * app/plugins/doubleFacteur/lib/otp.php
 * ----------------------------------------------------------------------
 * Double authentification par code à usage unique (TOTP, RFC 6238),
 * compatible Google Authenticator.
 *
 * Repris du greffon « etatsMTE » (Mobiliers classés, 10/2026), où la
 * mécanique était mêlée à ce client : constantes figées dans le code, nom
 * d'émetteur en dur, caractère obligatoire non débrayable. Ici tout vient de
 * conf/double_facteur.conf, et le greffon est autonome.
 *
 * CollectiveAccess 2.0.12 n'offre AUCUN mécanisme de second facteur : ni dans
 * le code, ni en base, ni dans les bibliothèques livrées. Tout est donc ici.
 * (Les versions plus récentes en embarquent un, app/lib/Auth/MFA — présent par
 * exemple sur gedepats et les instances de démonstration. Le jour où le Docip
 * montera dessus, ce greffon devra céder la place : voir le README.)
 *
 * PRINCIPE DE SÛRETÉ, à ne pas perdre de vue en modifiant ce fichier :
 * un compte qui ne porte PAS de secret se connecte exactement comme avant.
 * Le second facteur s'active compte par compte. Le réglage `obligatoire`
 * permet de l'imposer, mais il part à 0 : une erreur de configuration ne
 * peut pas enfermer dehors l'ensemble des utilisateurs.
 *
 * Le secret est rangé dans ca_users.vars (setVar/getVar), ce qui évite toute
 * modification de schéma et donc tout conflit à la montée de version.
 * ----------------------------------------------------------------------
 */

require_once(__CA_MODELS_DIR__ . '/ca_users.php');

define('__IDC_OTP_VAR__', 'idc_otp_secret');
define('__IDC_OTP_VAR_TOLEREES__', 'idc_otp_connexions_tolerees');

# ----------------------------------------------------------------------
/**
 * Configuration du greffon. Une conf locale prime sur celle livrée.
 */
function caOtpConf() {
	static $conf = null;
	if ($conf === null) {
		$base = __CA_APP_DIR__ . '/plugins/doubleFacteur';
		$f = file_exists($base . '/conf/local/double_facteur.conf')
			? $base . '/conf/local/double_facteur.conf'
			: $base . '/conf/double_facteur.conf';
		$conf = Configuration::load($f);
	}
	return $conf;
}

# ----------------------------------------------------------------------
/**
 * Un réglage, avec sa valeur de repli.
 *
 * ⚠️ Configuration::get() renvoie une chaîne vide pour une clé absente, pas
 *    null : tester l'un sans l'autre laisse passer la chaîne vide et fait
 *    retomber les calculs sur 0 (pas de temps nul, code toujours faux).
 */
function caOtpReglage(string $cle, $defaut) {
	$v = caOtpConf()->get($cle);
	return (is_null($v) || $v === '' || $v === false) ? $defaut : $v;
}

function caOtpActif() : bool        { return (bool)(int)caOtpReglage('enabled', 1); }
function caOtpObligatoire() : bool  { return (bool)(int)caOtpReglage('obligatoire', 0); }
function caOtpPas() : int           { $v = (int)caOtpReglage('pas', 30);        return $v > 0 ? $v : 30; }
function caOtpChiffres() : int      { $v = (int)caOtpReglage('chiffres', 6);    return ($v >= 6 && $v <= 8) ? $v : 6; }
function caOtpFenetre() : int       { $v = (int)caOtpReglage('fenetre', 2);     return ($v >= 0 && $v <= 10) ? $v : 2; }
function caOtpTolerance() : int     { $v = (int)caOtpReglage('tolerance', 1);   return $v >= 0 ? $v : 1; }
function caOtpEmetteur() : string   { return (string)caOtpReglage('emetteur', 'CollectiveAccess'); }

# ----------------------------------------------------------------------
/**
 * Encode une chaîne binaire en base32 (RFC 4648), sans remplissage.
 * C'est le format attendu par les applications d'authentification.
 */
function caOtpBase32Encode(string $donnees) : string {
	$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	$bits = '';
	foreach (str_split($donnees) as $octet) {
		$bits .= str_pad(decbin(ord($octet)), 8, '0', STR_PAD_LEFT);
	}
	$sortie = '';
	foreach (str_split($bits, 5) as $morceau) {
		$sortie .= $alphabet[bindec(str_pad($morceau, 5, '0', STR_PAD_RIGHT))];
	}
	return $sortie;
}

# ----------------------------------------------------------------------
function caOtpBase32Decode(string $base32) : string {
	$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	$base32 = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $base32));
	$bits = '';
	foreach (str_split($base32) as $caractere) {
		$position = strpos($alphabet, $caractere);
		if ($position === false) { continue; }
		$bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
	}
	$sortie = '';
	foreach (str_split($bits, 8) as $morceau) {
		if (strlen($morceau) === 8) { $sortie .= chr(bindec($morceau)); }
	}
	return $sortie;
}

# ----------------------------------------------------------------------
/**
 * Fabrique un secret aléatoire, rendu en base32.
 * 20 octets, soit 160 bits : la taille recommandée par la RFC 4226.
 */
function caOtpNouveauSecret() : string {
	return caOtpBase32Encode(random_bytes(20));
}

# ----------------------------------------------------------------------
/**
 * Calcule le code TOTP d'un secret pour un pas de temps donné.
 */
function caOtpCode(string $secret_base32, int $compteur) : string {
	$cle = caOtpBase32Decode($secret_base32);
	if ($cle === '') { return ''; }

	// Le compteur est transmis sur 8 octets, gros-boutiste.
	$compteur_binaire = pack('N*', 0, $compteur);
	$empreinte = hash_hmac('sha1', $compteur_binaire, $cle, true);

	// Troncature dynamique (RFC 4226, §5.3).
	$decalage = ord($empreinte[strlen($empreinte) - 1]) & 0x0F;
	$valeur = ((ord($empreinte[$decalage])     & 0x7F) << 24)
	        | ((ord($empreinte[$decalage + 1]) & 0xFF) << 16)
	        | ((ord($empreinte[$decalage + 2]) & 0xFF) << 8)
	        |  (ord($empreinte[$decalage + 3]) & 0xFF);

	$chiffres = caOtpChiffres();
	$code = $valeur % pow(10, $chiffres);
	return str_pad((string)$code, $chiffres, '0', STR_PAD_LEFT);
}

# ----------------------------------------------------------------------
/**
 * Vérifie un code saisi, avec la tolérance d'horloge de la configuration
 * (`fenetre` pas de part et d'autre). La comparaison est à temps constant.
 */
function caOtpVerifier(string $secret_base32, string $code_saisi) : bool {
	$code_saisi = preg_replace('/[^0-9]/', '', $code_saisi);
	if (strlen($code_saisi) !== caOtpChiffres()) { return false; }

	$pas = caOtpPas();
	$fenetre = caOtpFenetre();
	$pas_courant = (int)floor(time() / $pas);
	for ($decalage = -$fenetre; $decalage <= $fenetre; $decalage++) {
		$attendu = caOtpCode($secret_base32, $pas_courant + $decalage);
		if ($attendu !== '' && hash_equals($attendu, $code_saisi)) { return true; }
	}
	return false;
}

# ----------------------------------------------------------------------
/**
 * Charge un compte depuis un nom d'utilisateur ou un identifiant numérique.
 */
function caOtpCharger($utilisateur) : ?ca_users {
	$u = new ca_users();
	$charge = is_numeric($utilisateur)
		? $u->load((int)$utilisateur)
		: $u->load(['user_name' => (string)$utilisateur]);
	return $charge ? $u : null;
}

# ----------------------------------------------------------------------
/**
 * Secret d'un compte, ou chaîne vide s'il n'est pas enrôlé.
 */
function caOtpSecretUtilisateur($utilisateur) : string {
	if (!($u = caOtpCharger($utilisateur))) { return ''; }
	$secret = $u->getVar(__IDC_OTP_VAR__);
	return is_string($secret) ? trim($secret) : '';
}

# ----------------------------------------------------------------------
/**
 * Le compte est-il enrôlé ? C'est la seule question posée au moment de la
 * connexion quand `obligatoire` vaut 0 : si la réponse est non, rien ne
 * change pour lui.
 */
function caOtpEstEnrole($utilisateur) : bool {
	return caOtpSecretUtilisateur($utilisateur) !== '';
}

# ----------------------------------------------------------------------
/**
 * Nombre de connexions déjà accordées à ce compte SANS second facteur.
 */
function caOtpConnexionsTolerees($utilisateur) : int {
	if (!($u = caOtpCharger($utilisateur))) { return 0; }
	$n = $u->getVar(__IDC_OTP_VAR_TOLEREES__);
	return is_numeric($n) ? (int)$n : 0;
}

# ----------------------------------------------------------------------
/**
 * Enregistre qu'une connexion sans second facteur vient d'être accordée.
 *
 * Écrit dans `vars`, donc en base : le compteur survit à la déconnexion, au
 * changement de navigateur et au changement de poste. Un cookie ou une
 * variable de session ne tiendraient pas cette promesse.
 */
function caOtpCompterConnexionToleree($utilisateur) : void {
	if (!($u = caOtpCharger($utilisateur))) { return; }
	$n = $u->getVar(__IDC_OTP_VAR_TOLEREES__);
	$u->setVar(__IDC_OTP_VAR_TOLEREES__, (is_numeric($n) ? (int)$n : 0) + 1);
	$u->update();
}

# ----------------------------------------------------------------------
/**
 * Le second facteur est-il EXIGIBLE pour ce compte ?
 *
 * Toujours faux quand `obligatoire` vaut 0 : c'est ce qui garantit qu'aucun
 * compte ne peut se retrouver enfermé dehors tant que le mode obligatoire
 * n'a pas été décidé explicitement.
 */
function caOtpEstExigible($utilisateur) : bool {
	if (!caOtpObligatoire()) { return false; }
	if (caOtpEstEnrole($utilisateur)) { return false; }
	return caOtpConnexionsTolerees($utilisateur) >= caOtpTolerance();
}

# ----------------------------------------------------------------------
/**
 * Enrôle un compte et renvoie son secret. Sans secret fourni, en fabrique un.
 */
function caOtpEnroler($utilisateur, ?string $secret = null) : ?string {
	if (!($u = caOtpCharger($utilisateur))) { return null; }
	$secret = $secret ?: caOtpNouveauSecret();
	$u->setVar(__IDC_OTP_VAR__, $secret);
	$u->update();
	return $u->numErrors() ? null : $secret;
}

# ----------------------------------------------------------------------
/**
 * Retire le second facteur d'un compte. C'est la procédure de secours en cas
 * de perte du téléphone : le compte redevient un compte à mot de passe simple.
 *
 * Remet aussi le compteur de tolérance à zéro, sans quoi un compte désenrôlé
 * en mode obligatoire serait immédiatement refusé à la connexion suivante —
 * le dépannage n'en serait pas un.
 */
function caOtpDesenroler($utilisateur) : bool {
	if (!($u = caOtpCharger($utilisateur))) { return false; }
	$u->setVar(__IDC_OTP_VAR__, '');
	$u->setVar(__IDC_OTP_VAR_TOLEREES__, 0);
	$u->update();
	return !$u->numErrors();
}

# ----------------------------------------------------------------------
/**
 * Adresse otpauth:// à encoder en QR code pour l'enrôlement.
 * L'étiquette sert uniquement à ce que l'utilisateur reconnaisse la bonne
 * ligne dans son application ; elle n'entre pas dans le calcul du code.
 */
function caOtpUriEnrolement(string $nom_utilisateur, string $secret_base32, ?string $emetteur = null) : string {
	$emetteur = $emetteur ?: caOtpEmetteur();
	$etiquette = rawurlencode($emetteur) . ':' . rawurlencode($nom_utilisateur);
	return 'otpauth://totp/' . $etiquette
		. '?secret=' . $secret_base32
		. '&issuer=' . rawurlencode($emetteur)
		. '&algorithm=SHA1'
		. '&digits=' . caOtpChiffres()
		. '&period=' . caOtpPas();
}
