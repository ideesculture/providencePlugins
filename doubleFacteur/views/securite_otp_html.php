<?php
/* ----------------------------------------------------------------------
 * app/plugins/doubleFacteur/views/securite_otp_html.php
 * Écran d'enrôlement en double authentification.
 * ----------------------------------------------------------------------
 */
$enrole          = (bool)$this->getVar('enrole');
$actif           = (bool)$this->getVar('actif');
$obligatoire     = (bool)$this->getVar('obligatoire');
$secret_attente  = $this->getVar('secret_en_attente');
$secret_lisible  = $this->getVar('secret_lisible');
$qr              = $this->getVar('qr_code');
$uri             = $this->getVar('uri_enrolement');
$message         = $this->getVar('message');
$type            = $this->getVar('message_type');
$nom             = $this->getVar('nom_utilisateur');

$couleurs = ['succes' => '#1e7a34', 'erreur' => '#b0312e', 'info' => '#002060'];
?>
<div class="sectionBox" style="max-width:720px;">
	<h1><?= _t("Double authentification"); ?></h1>

	<p style="color:#555;">
		<?= _t("Compte"); ?> : <strong><?= htmlspecialchars((string)$nom); ?></strong>
	</p>

<?php if ($message) { ?>
	<div style="margin:14px 0; padding:10px 12px; border-left:4px solid <?= $couleurs[$type] ?? '#888'; ?>; background:#f6f6f6;">
		<?= htmlspecialchars((string)$message); ?>
	</div>
<?php } ?>

<?php if (!$actif) { ?>
	<!-- Coupe-circuit posé dans conf/double_facteur.conf : on le dit, plutôt
	     que de proposer une activation qui ne serait pas vérifiée à la
	     connexion. -->
	<p style="padding:10px 12px; background:#f6f6f6; border-left:4px solid #888;">
		<?= _t("La double authentification est désactivée sur cette installation. Aucun code n'est demandé à la connexion."); ?>
	</p>
<?php } elseif ($secret_attente) { ?>
	<!-- Activation en cours : le secret n'est PAS encore posé sur le compte. -->
	<h2><?= _t("Étape 1 — ajoutez le compte dans votre application"); ?></h2>
	<p><?= _t("Ouvrez Google Authenticator (ou une application équivalente) sur votre téléphone et scannez ce QR code."); ?></p>
<?php   if ($qr) { ?>
	<p><img src="<?= $qr; ?>" alt="<?= _t("QR code"); ?>" style="width:220px; height:220px; border:1px solid #ddd; padding:8px; background:#fff;"/></p>
<?php   } else { ?>
	<p style="color:#b0312e;"><?= _t("Le QR code n'a pas pu être produit. Utilisez la clé ci-dessous."); ?></p>
<?php   } ?>
	<p style="color:#555;">
		<?= _t("Si vous ne pouvez pas le scanner, choisissez « Saisir une clé de configuration » et tapez :"); ?><br/>
		<code style="font-size:15px; letter-spacing:1px;"><?= htmlspecialchars((string)$secret_lisible); ?></code><br/>
		<span style="font-size:12px;"><?= _t("Type de clé : par code temporel."); ?></span>
	</p>

	<h2><?= _t("Étape 2 — confirmez"); ?></h2>
	<p><?= _t("Saisissez le code à six chiffres affiché par l'application. L'activation ne prend effet qu'une fois ce code accepté."); ?></p>
	<?= caFormTag($this->request, 'Confirmer', 'caOtpConfirmForm', 'doubleFacteur/Securite', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false]); ?>
		<input type="text" name="otp_code" size="10" maxlength="6" inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code" style="font-size:16px; letter-spacing:3px;"/>
		<button type="submit" class="form-button"><?= _t("Confirmer"); ?></button>
	</form>

<?php } elseif ($enrole) { ?>
	<p style="padding:10px 12px; background:#eef6ee; border-left:4px solid #1e7a34;">
		<?= _t("La double authentification est active sur votre compte. Un code à usage unique est demandé à chaque connexion."); ?>
	</p>

	<h2><?= _t("La désactiver"); ?></h2>
	<p><?= _t("Saisissez un code en cours pour confirmer. Si vous avez perdu votre téléphone, contactez votre administrateur."); ?></p>
	<?= caFormTag($this->request, 'Desactiver', 'caOtpOffForm', 'doubleFacteur/Securite', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false]); ?>
		<input type="text" name="otp_code" size="10" maxlength="6" inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code" style="font-size:16px; letter-spacing:3px;"/>
		<button type="submit" class="form-button"><?= _t("Désactiver"); ?></button>
	</form>

<?php } else { ?>
	<p>
		<?= _t("La double authentification ajoute un contrôle à la connexion : en plus de votre mot de passe, vous saisissez un code à six chiffres affiché par une application sur votre téléphone."); ?>
	</p>
<?php   if ($obligatoire) { ?>
	<p style="padding:10px 12px; background:#fdf3e7; border-left:4px solid #b0312e;">
		<?= _t("Elle est obligatoire sur cette installation : activez-la dès maintenant, sans quoi votre prochaine connexion sera refusée."); ?>
	</p>
<?php   } else { ?>
	<p style="color:#555;">
		<?= _t("Elle n'est pas active sur votre compte. Vous pouvez vous connecter avec votre seul mot de passe."); ?>
	</p>
<?php   } ?>
	<?= caFormTag($this->request, 'Activer', 'caOtpOnForm', 'doubleFacteur/Securite', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false]); ?>
		<button type="submit" class="form-button"><?= _t("Activer"); ?></button>
	</form>
<?php } ?>
</div>
