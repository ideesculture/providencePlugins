<?php
/* ----------------------------------------------------------------------
 * app/plugins/doubleFacteur/otp_admin.php
 * ----------------------------------------------------------------------
 * Administration de la double authentification, en ligne de commande.
 *
 *   sudo -u www-data php otp_admin.php <chemin_instance> etat
 *   sudo -u www-data php otp_admin.php <chemin_instance> enroler <utilisateur>
 *   sudo -u www-data php otp_admin.php <chemin_instance> desenroler <utilisateur>
 *   sudo -u www-data php otp_admin.php <chemin_instance> verifier <utilisateur> <code>
 *
 * « desenroler » est la procédure de secours en cas de perte du téléphone :
 * le compte redevient un compte à mot de passe simple, sans intervention en
 * base de données. C'est aussi le seul chemin de déblocage quand le mode
 * obligatoire est actif.
 * ----------------------------------------------------------------------
 */

if (php_sapi_name() !== 'cli') { die("À lancer en ligne de commande.\n"); }

// Le chemin de l'instance est EXIGÉ en premier argument, et ne se déduit pas
// de __DIR__ : app/plugins/doubleFacteur peut être un lien symbolique vers le
// dépôt partagé providencePlugins, si bien que __DIR__ ne désigne pas
// l'instance. Le même répertoire de greffon pouvant servir plusieurs
// instances, il faut de toute façon dire explicitement sur laquelle on agit.
$instance = $argv[1] ?? '';
if ($instance === '' || !is_file($instance . '/setup.php')) {
	fwrite(STDERR,
		"Usage : php otp_admin.php <chemin_instance> <commande> [arguments]\n\n" .
		"  commandes : etat | enroler <utilisateur> | desenroler <utilisateur> | verifier <utilisateur> <code>\n\n" .
		"  exemple :\n" .
		"    sudo -u www-data php otp_admin.php /var/www/docip/collectiveaccess/providence etat\n\n");
	exit(1);
}

define("__CA_APP_TYPE__", "PROVIDENCE");
require_once($instance . '/setup.php');
require_once(__CA_APP_DIR__ . '/plugins/doubleFacteur/lib/otp.php');

$commande = $argv[2] ?? 'etat';
$cible    = $argv[3] ?? null;

function idc_otp_sortie_qr(string $uri, string $fichier) : ?string {
	// tc-lib-barcode est livré avec CollectiveAccess ; s'il manque, on se
	// contente de la saisie manuelle de la clé, qui suffit à toutes les
	// applications d'authentification.
	if (!class_exists('\\Com\\Tecnick\\Barcode\\Barcode')) { return null; }
	try {
		$b = new \Com\Tecnick\Barcode\Barcode();
		$code = $b->getBarcodeObj('QRCODE,M', $uri, -6, -6, 'black', [0, 0, 0, 0]);
		file_put_contents($fichier, $code->getPngData());
		return file_exists($fichier) ? $fichier : null;
	} catch (\Throwable $e) {
		return null;
	}
}

switch ($commande) {

	case 'enroler':
		if (!$cible) { die("Usage : enroler <utilisateur>\n"); }
		$secret = caOtpEnroler($cible);
		if (!$secret) { die("Compte introuvable, ou enregistrement refusé : $cible\n"); }
		$uri = caOtpUriEnrolement($cible, $secret);
		$png = sys_get_temp_dir() . '/otp_' . preg_replace('/[^A-Za-z0-9_-]/', '', $cible) . '.png';
		$qr  = idc_otp_sortie_qr($uri, $png);

		echo "\n  Compte enrôlé : $cible\n\n";
		echo "  Clé à saisir dans l'application (« Saisir une clé de configuration ») :\n";
		echo "      " . chunk_split($secret, 4, ' ') . "\n\n";
		echo "  Type de clé : « Par code temporel ».\n\n";
		echo "  Adresse otpauth, pour fabriquer le QR code autrement :\n      $uri\n\n";
		if ($qr) { echo "  QR code écrit dans : $qr\n\n"; }
		echo "  Code valable à cet instant : " . caOtpCode($secret, (int)floor(time() / caOtpPas())) . "\n";
		echo "  (il change toutes les " . caOtpPas() . " secondes)\n\n";
		echo "  ⚠️ Cette clé vaut le second facteur : la transmettre par un canal\n";
		echo "     sûr, et ne pas la laisser dans un courriel.\n\n";
		break;

	case 'desenroler':
		if (!$cible) { die("Usage : desenroler <utilisateur>\n"); }
		echo caOtpDesenroler($cible)
			? "  Second facteur retiré de : $cible\n  Ce compte se connecte de nouveau avec son seul mot de passe.\n"
			: "  Échec : compte introuvable ou enregistrement refusé ($cible)\n";
		break;

	case 'verifier':
		$code = $argv[4] ?? '';
		if (!$cible || $code === '') { die("Usage : verifier <utilisateur> <code>\n"); }
		$secret = caOtpSecretUtilisateur($cible);
		if ($secret === '') { die("  Ce compte n'est pas enrôlé : $cible\n"); }
		echo caOtpVerifier($secret, $code) ? "  Code ACCEPTÉ\n" : "  Code REFUSÉ\n";
		break;

	case 'etat':
	default:
		echo "\n  Réglages : actif=" . (caOtpActif() ? 'oui' : 'non')
			. ", obligatoire=" . (caOtpObligatoire() ? 'oui' : 'non')
			. ", tolérance=" . caOtpTolerance()
			. ", pas=" . caOtpPas() . "s"
			. ", fenêtre=±" . (caOtpFenetre() * caOtpPas()) . "s"
			. ", émetteur « " . caOtpEmetteur() . " »\n";

		$m = new mysqli(__CA_DB_HOST__, __CA_DB_USER__, __CA_DB_PASSWORD__, __CA_DB_DATABASE__);
		$m->set_charset('utf8mb4');
		$r = $m->query("SELECT user_name FROM ca_users WHERE active = 1 AND userclass <> 255 ORDER BY user_id");
		echo "\n  Comptes actifs et état du second facteur :\n\n";
		$n = 0;
		while ($x = $r->fetch_assoc()) {
			$enrole = caOtpEstEnrole($x['user_name']);
			$n += $enrole ? 1 : 0;
			$tolerees = caOtpConnexionsTolerees($x['user_name']);
			printf("      %-24s %-8s %s\n", $x['user_name'],
				$enrole ? 'ENRÔLÉ' : '—',
				(!$enrole && caOtpObligatoire()) ? "($tolerees connexion(s) tolérée(s) consommée(s) sur " . caOtpTolerance() . ")" : '');
		}
		echo "\n  $n compte(s) enrôlé(s). Les autres se connectent avec leur seul mot de passe.\n\n";
		break;
}
