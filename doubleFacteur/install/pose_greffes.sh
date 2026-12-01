#!/bin/bash
# Pose la double authentification TOTP sur une instance Providence.
#
# Le greffon app/plugins/doubleFacteur porte la mécanique, mais la
# vérification a lieu à la CONNEXION, dans un contrôleur du cœur :
# BaseApplicationPlugin n'offre aucun point d'accroche à cet endroit. Trois
# greffes sont donc nécessaires sur l'instance :
#
#   1. app/controllers/system/AuthController.php   vérification du code
#   2. themes/<thème>/views/system/login_html.php  champ otp_code
#   3. app/conf/navigation.conf                    entrée de menu
#
# Chaque greffe est IDEMPOTENTE et sauvegarde le fichier d'origine.
# Simulation par défaut ; --apply pour agir ; --retirer pour défaire.
#
# ⚠️ La greffe d'AuthController teste file_exists() puis function_exists()
#    avant d'appeler le greffon : retirer le répertoire du greffon ne peut pas
#    enfermer tout le monde dehors.
# ⚠️ Vider app/tmp/caCompiledView* après la pose, sinon la vue de connexion
#    servie reste l'ancienne.
set -u
R=${R:-/var/www/docip/collectiveaccess/providence}
SRC=${SRC:-/tmp/doubleFacteur}
MODE=${1:-}
H=$(date +%Y%m%d-%H%M%S)

[ -f "$R/setup.php" ] || { echo "  ⛔ pas d'instance Providence en $R"; exit 1; }
THEME=$(grep -hoP '^\s*theme\s*=\s*\K\S+' "$R/app/conf/app.conf" 2>/dev/null | tail -1)
THEME=${THEME:-default}
LOGIN="$R/themes/$THEME/views/system/login_html.php"
AUTH="$R/app/controllers/system/AuthController.php"
NAV="$R/app/conf/navigation.conf"

echo "  instance : $R"
echo "  thème    : $THEME"
for f in "$AUTH" "$LOGIN" "$NAV"; do
  [ -f "$f" ] || { echo "  ⛔ fichier attendu absent : $f"; exit 1; }
done

etat() {
  printf "    %-26s %s\n" "greffon"            "$([ -d $R/app/plugins/doubleFacteur ] && echo présent || echo absent)"
  printf "    %-26s %s\n" "AuthController"     "$(grep -q 'doubleFacteur' $AUTH  && echo greffé || echo intact)"
  printf "    %-26s %s\n" "login_html.php"     "$(grep -q 'otp_code'      $LOGIN && echo greffé || echo intact)"
  printf "    %-26s %s\n" "navigation.conf"    "$(grep -q 'double_authentification' $NAV && echo greffé || echo intact)"
}

echo "  --- état avant"; etat

# ----------------------------------------------------------------------
if [ "$MODE" = "--retirer" ]; then
  echo "  --- retrait"
  if [ "${2:-}" != "--apply" ]; then echo "    SIMULATION (ajouter --apply)"; exit 0; fi
  python3 - "$AUTH" "$LOGIN" "$NAV" <<'PY'
import re, sys, shutil, time
h = time.strftime('%Y%m%d-%H%M%S')
auth, login, nav = sys.argv[1:4]
for p, deb, fin in (
    (auth,  '\t\t// --- doubleFacteur : début',  '\t\t// --- doubleFacteur : fin\n'),
    (login, '<?php /* --- doubleFacteur : début', '<?php /* --- doubleFacteur : fin */ ?>\n'),
    (nav,   '\t\t\t# --- doubleFacteur : début', '\t\t\t# --- doubleFacteur : fin\n')):
    s = open(p, encoding='utf-8').read()
    if deb not in s:
        print("      %-28s rien à retirer" % p.split('/')[-1]); continue
    shutil.copy2(p, p + '.avant-retrait-' + h)
    i = s.index(deb); j = s.index(fin, i) + len(fin)
    open(p, 'w', encoding='utf-8').write(s[:i] + s[j:])
    print("      %-28s greffe retirée" % p.split('/')[-1])
PY
  php -l "$AUTH" | sed 's/^/      /'
  php -l "$LOGIN" | sed 's/^/      /'
  rm -rf "$R"/app/tmp/caCompiledView* 2>/dev/null
  echo "  --- état après"; etat
  exit 0
fi

# ----------------------------------------------------------------------
# 1. contrôles préalables
echo "  --- contrôles"
V=$(grep -hoP "__CollectiveAccess_Version__'\s*,\s*'\K[^']+" "$R/app/version.php" 2>/dev/null)
echo "    CollectiveAccess $V"
case "$V" in 2.0*) ;; *) echo "    ⚠️ version non éprouvée pour cette greffe ($V) — vérifier AuthController à la main";; esac
[ -d "$R/app/lib/Auth/MFA" ] && echo "    ⛔ cette version embarque son PROPRE second facteur (app/lib/Auth/MFA) : utiliser mfa_enabled, pas ce greffon" && exit 1
[ -d "$R/vendor/tecnickcom/tc-lib-barcode" ] && echo "    tc-lib-barcode présent (QR code disponible)" || echo "    ⚠️ tc-lib-barcode absent : enrôlement par saisie manuelle de la clé"
[ -d "$SRC" ] || { echo "    ⛔ source du greffon absente : $SRC"; exit 1; }

# le point d'insertion doit être unique et reconnaissable
python3 - "$AUTH" "$LOGIN" "$NAV" <<'PY'
import re, sys
auth, login, nav = sys.argv[1:4]
a = open(auth, encoding='utf-8').read()
n = len(re.findall(r'global \$g_ui_locale;\s*\n\s*\n\s*\$vs_redirect_url = \$this->_getRedirectUrl\(\);', a))
print("    point d'insertion AuthController : %d occurrence(s) (doit être 1)" % n)
l = open(login, encoding='utf-8').read()
print("    point d'insertion login_html     : %d occurrence(s) (doit être 1)" % l.count('<input name="redirect" type="hidden"'))
v = open(nav, encoding='utf-8').read()
print("    point d'insertion navigation.conf: %d occurrence(s) (doit être 1)" % len(re.findall(r'^\t+"preferences" = \{', v, re.M)))
PY

if [ "$MODE" != "--apply" ]; then echo "  SIMULATION — rien écrit. Ajouter --apply."; exit 0; fi

# ----------------------------------------------------------------------
# 2. le greffon
echo "  --- greffon"
install -d -o www-data -g www-data -m 755 "$R/app/plugins/doubleFacteur"
cp -a "$SRC"/. "$R/app/plugins/doubleFacteur/"
chown -R www-data:www-data "$R/app/plugins/doubleFacteur"
find "$R/app/plugins/doubleFacteur" -type f -exec chmod 644 {} \;
find "$R/app/plugins/doubleFacteur" -type d -exec chmod 755 {} \;
ERR=0
for f in $(find "$R/app/plugins/doubleFacteur" -name '*.php'); do
  php -l "$f" >/dev/null 2>&1 || { echo "    ⛔ syntaxe : $f"; php -l "$f" | sed 's/^/      /'; ERR=1; }
done
[ $ERR -eq 0 ] && echo "    $(find $R/app/plugins/doubleFacteur -name '*.php' | wc -l) fichier(s) PHP, syntaxe vérifiée"
[ $ERR -eq 0 ] || exit 1

# ----------------------------------------------------------------------
# 3. les trois greffes
echo "  --- greffes"
python3 - "$AUTH" "$LOGIN" "$NAV" "$H" <<'PY'
import re, sys, shutil
auth, login, nav, h = sys.argv[1:5]

BLOC_AUTH = '''\t\t// --- doubleFacteur : début ------------------------------------------
\t\t// Double authentification par code à usage unique (greffon
\t\t// app/plugins/doubleFacteur). Greffe IdéesCulture du 01/12/2026.
\t\t//
\t\t//   - compte enrôlé                : le code est exigé et vérifié ;
\t\t//   - compte non enrôlé            : connexion inchangée, sauf si le mode
\t\t//                                    obligatoire est actif ;
\t\t//   - obligatoire, tolérance libre : connexion accordée, et le compteur
\t\t//                                    de tolérance est consommé ;
\t\t//   - obligatoire, tolérance usée  : connexion REFUSÉE, avec un message
\t\t//                                    qui dit quoi faire.
\t\t//
\t\t// En cas de code erroné sur un compte enrôlé, le message reste celui d'un
\t\t// identifiant invalide : il ne doit révéler ni si c'est le mot de passe ou
\t\t// le code qui a manqué, ni si le compte existe.
\t\t//
\t\t// ⚠️ Le greffon est appelé SOUS CONDITION d'existence : s'il est retiré du
\t\t//    disque ou désactivé, la connexion fonctionne comme avant au lieu de
\t\t//    tomber en erreur fatale et d'enfermer tout le monde dehors.
\t\t$idc_otp_lib = __CA_APP_DIR__ . '/plugins/doubleFacteur/lib/otp.php';
\t\tif (file_exists($idc_otp_lib)) { require_once($idc_otp_lib); }

\t\t$idc_otp_a_compter = false;
\t\t$idc_otp_nom = (string)$this->request->getParameter('username', pString);
\t\tif (function_exists('caOtpActif') && caOtpActif() && strlen($idc_otp_nom)) {
\t\t\tif (caOtpEstEnrole($idc_otp_nom)) {
\t\t\t\tif (!caOtpVerifier(caOtpSecretUtilisateur($idc_otp_nom), (string)$this->request->getParameter('otp_code', pString))) {
\t\t\t\t\t$this->notification->addNotification(_t("Login was invalid"), __NOTIFICATION_TYPE_ERROR__);
\t\t\t\t\t$this->view->setVar('notifications', $this->notification->getNotifications());
\t\t\t\t\t$this->render('login_html.php');
\t\t\t\t\treturn;
\t\t\t\t}
\t\t\t} elseif (caOtpEstExigible($idc_otp_nom)) {
\t\t\t\t$this->notification->addNotification(
\t\t\t\t\t_t("L’activation de la double authentification est obligatoire. Votre connexion de mise en route a déjà été utilisée : contactez votre administrateur pour débloquer votre compte."),
\t\t\t\t\t__NOTIFICATION_TYPE_ERROR__);
\t\t\t\t$this->view->setVar('notifications', $this->notification->getNotifications());
\t\t\t\t$this->render('login_html.php');
\t\t\t\treturn;
\t\t\t} elseif (caOtpObligatoire()) {
\t\t\t\t$idc_otp_a_compter = true;
\t\t\t}
\t\t}

\t\t// Décompte de la connexion de mise en route.
\t\t//
\t\t// Il DOIT avoir lieu ICI, avant doAuthentication() : lorsqu'on lui passe
\t\t// l'option « redirect », cette méthode émet la réponse et appelle exit.
\t\t// Tout code placé après son appel n'est jamais exécuté.
\t\t//
\t\t// On vérifie donc le mot de passe nous-mêmes, sans ouvrir de session, pour
\t\t// ne décompter que les connexions réellement valides : sans cela, quelqu'un
\t\t// connaissant un simple identifiant pourrait épuiser la tolérance d'un
\t\t// tiers en se trompant volontairement de mot de passe.
\t\tif ($idc_otp_a_compter) {
\t\t\trequire_once(__CA_LIB_DIR__ . '/Auth/PasswordHash.php');
\t\t\t$idc_otp_u = new ca_users();
\t\t\tif ($idc_otp_u->load(['user_name' => $idc_otp_nom])
\t\t\t\t&& $idc_otp_u->isActive()
\t\t\t\t&& validate_password((string)$this->request->getParameter('password', pString), (string)$idc_otp_u->get('password'))
\t\t\t) {
\t\t\t\tcaOtpCompterConnexionToleree($idc_otp_nom);
\t\t\t}
\t\t}
\t\t// --- doubleFacteur : fin
'''

BLOC_LOGIN = '''<?php /* --- doubleFacteur : début ---------------------------------------
\tGreffe IdéesCulture du 01/12/2026 — greffon app/plugins/doubleFacteur.
\tLe champ est TOUJOURS affiché, pour deux raisons : il évite de révéler quels
\tcomptes sont protégés, et il n'impose aucune étape supplémentaire à ceux qui
\tne le sont pas — laissé vide, il est simplement ignoré. */ ?>
\t\t\t\t\t\t<div class="loginFormElement"><?= _t("Code à usage unique"); ?>:<br/>
\t\t\t\t\t\t\t<input type="text" name="otp_code" size="25" autocomplete="one-time-code"
\t\t\t\t\t\t\t       inputmode="numeric" pattern="[0-9]*" maxlength="6"/>
\t\t\t\t\t\t\t<div style="font-size:11px; color:#666; margin-top:2px;">
\t\t\t\t\t\t\t\t<?= _t("Uniquement si la double authentification est activée sur votre compte."); ?>
\t\t\t\t\t\t\t</div>
\t\t\t\t\t\t</div>
<?php /* --- doubleFacteur : fin */ ?>
'''

# ⚠️ Le format de configuration de CollectiveAccess ne connaît que « # » comme
#    marque de commentaire : un « // » serait lu comme une clé et ferait
#    échouer l'analyse de TOUT le fichier de navigation.
# ⚠️ « aliased_actions » prend « = », pas « => » (la greffe du MTE écrit « => »
#    et son entrée de menu ne se surligne donc pas).
BLOC_NAV = '''\t\t\t# --- doubleFacteur : début
\t\t\t"double_authentification" = {
\t\t\t\t"displayName" = _("Double authentification"),
\t\t\t\t"default" = { module = doubleFacteur, controller = Securite, action = Index },
\t\t\t\t"requires" = {

\t\t\t\t},
\t\t\t\t"aliased_actions" = {
\t\t\t\t\tActiver = Index,
\t\t\t\t\tConfirmer = Index,
\t\t\t\t\tDesactiver = Index
\t\t\t\t}
\t\t\t},
\t\t\t# --- doubleFacteur : fin
'''

def pose(chemin, marqueur, trouve, remplace):
    s = open(chemin, encoding='utf-8').read()
    nom = chemin.split('/')[-1]
    if marqueur in s:
        print("      %-28s déjà greffé, rien à faire" % nom); return True
    m = trouve(s)
    if m is None:
        print("      %-28s ⛔ point d'insertion introuvable" % nom); return False
    shutil.copy2(chemin, chemin + '.avant-2fa-' + h)
    open(chemin, 'w', encoding='utf-8').write(remplace(s, m))
    print("      %-28s greffé (sauvegarde .avant-2fa-%s)" % (nom, h)); return True

ok = True

# 1. AuthController : juste avant le calcul de l'URL de redirection de DoLogin
def t_auth(s):
    ms = list(re.finditer(r'(global \$g_ui_locale;\s*\n\s*\n)(\s*\$vs_redirect_url = \$this->_getRedirectUrl\(\);)', s))
    return ms[0] if len(ms) == 1 else None
ok &= pose(auth, 'doubleFacteur', t_auth,
           lambda s, m: s[:m.end(1)] + BLOC_AUTH + s[m.start(2):])

# 2. login_html : juste avant les champs cachés du formulaire
def t_login(s):
    i = s.find('<input name="redirect" type="hidden"')
    if i < 0 or s.count('<input name="redirect" type="hidden"') != 1: return None
    return s.rfind('\n', 0, i) + 1
ok &= pose(login, 'otp_code', t_login,
           lambda s, i: s[:i] + BLOC_LOGIN + s[i:])

# 3. navigation.conf : juste avant « Mes préférences », dans le même menu
def t_nav(s):
    ms = list(re.finditer(r'^\t+"preferences" = \{', s, re.M))
    return ms[0] if len(ms) == 1 else None
ok &= pose(nav, 'double_authentification', t_nav,
           lambda s, m: s[:m.start()] + BLOC_NAV + s[m.start():])

sys.exit(0 if ok else 1)
PY
[ $? -eq 0 ] || { echo "  ⛔ une greffe a échoué — les autres sont sauvegardées, voir *.avant-2fa-$H"; exit 1; }

# ----------------------------------------------------------------------
# 4. contrôle
echo "  --- contrôle"
php -l "$AUTH"  | sed 's/^/    /'
php -l "$LOGIN" | sed 's/^/    /'
rm -rf "$R"/app/tmp/caCompiledView* 2>/dev/null
echo "    cache de vues vidé"
echo "  --- état après"; etat
