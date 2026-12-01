#!/bin/bash
# Recette de bout en bout de la double authentification au DOCIP.
#
# Monte un compte JETABLE, éprouve les quatre cas qui comptent, puis le
# supprime. Rien n'est touché sur les comptes réels.
#
#   1. compte NON enrôlé, bon mot de passe            -> doit PASSER
#      (c'est la non-régression : sans ce cas, on aurait pu casser la
#       connexion de tout le monde sans le voir)
#   2. compte enrôlé, bon mot de passe, bon code      -> doit PASSER
#   3. compte enrôlé, bon mot de passe, code faux     -> doit ÉCHOUER
#   4. compte enrôlé, bon mot de passe, code absent   -> doit ÉCHOUER
#
# ⚠️ Le formulaire porte un jeton anti-rejeu : il faut rejouer la page de
#    connexion et son cookie avant CHAQUE tentative, sinon tout échoue pour
#    une raison qui n'a rien à voir avec le second facteur.
set -u
R=/var/www/docip/collectiveaccess/providence
URL=https://docip.ideesculture.fr/gestion/index.php
CPT=recette2fa
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

php_ca() { sudo -u www-data php -r "define('__CA_APP_TYPE__','PROVIDENCE'); require_once('$R/setup.php'); require_once(__CA_APP_DIR__.'/plugins/doubleFacteur/lib/otp.php'); $1" 2>&1; }

# ⚠️ ca_users::delete() rend « pas d'erreur » sans forcément libérer le nom
#    d'utilisateur : la création suivante échoue alors sur l'unicité, et toute
#    la recette se joue contre l'ANCIEN compte, dont le mot de passe a changé.
#    On contrôle donc la disparition de la ligne, et pas le code de retour.
menage() {
  php_ca "
\$u = new ca_users();
if (\$u->load(['user_name'=>'$CPT'])) {
  \$u->setMode(ACCESS_WRITE); \$u->delete(true);
  if (\$u->numErrors()) { print '    ⚠️ suppression refusée : '.join('; ', \$u->getErrors()).\"\n\"; }
}
\$v = new ca_users();
print \$v->load(['user_name'=>'$CPT'])
  ? \"    ⚠️ la ligne existe TOUJOURS (id \".\$v->getPrimaryKey().\")\n\"
  : \"    aucun compte de recette en base\n\";
"
}

echo "  --- ménage préalable"
menage

MDP='Rc!2fa-'$(tr -dc 'A-Za-z0-9' </dev/urandom | head -c 12)
echo "  --- compte jetable"
# Si la ligne survit à la suppression, on la réutilise en lui posant un mot de
# passe connu : sans cela la recette se jouerait contre un compte dont on
# ignore le mot de passe, et TOUT échouerait pour une mauvaise raison.
php_ca "
\$u = new ca_users();
\$existe = \$u->load(['user_name'=>'$CPT']);
\$u->setMode(ACCESS_WRITE);
\$u->set('password', '$MDP');
\$u->set('active', 1); \$u->set('userclass', 0);
if (\$existe) {
  \$u->update();
  print \$u->numErrors() ? '    ⛔ '.join('; ', \$u->getErrors()).\"\n\" : \"    compte $CPT réutilisé (id \".\$u->getPrimaryKey().\"), mot de passe reposé\n\";
} else {
  \$u->set('user_name', '$CPT');
  \$u->set('email', 'recette2fa@ideesculture.com');
  \$u->set('fname', 'Recette'); \$u->set('lname', 'DoubleFacteur');
  \$u->insert();
  print \$u->numErrors() ? '    ⛔ '.join('; ', \$u->getErrors()).\"\n\" : \"    compte $CPT créé (id \".\$u->getPrimaryKey().\")\n\";
}
"

# ----------------------------------------------------------------------
# Une tentative de connexion : rejoue la page, son cookie et son jeton.
tentative() {
  local LIBELLE=$1 CODE=$2
  local J=$TMP/j_$RANDOM
  local PAGE=$(curl -sk -c $J "$URL/system/auth/login")
  # ⚠️ CollectiveAccess écrit ses champs cachés en APOSTROPHES SIMPLES :
  #    chercher value="…" ne trouve rien. Et trois champs sont exigés, pas
  #    seulement le jeton : _formName et form_timestamp aussi.
  champ() { printf '%s' "$PAGE" | grep -oE "name='?\"?$1'?\"?[^>]*value='?\"?[^'\"]*" | head -1 | sed "s/.*value=['\"]\?//"; }
  local JETON=$(champ csrfToken)
  local HORO=$(champ form_timestamp)
  [ -z "$JETON" ] && { printf "    %-44s ⛔ jeton introuvable dans le formulaire\n" "$LIBELLE"; return; }

  local REP=$(curl -sk -b $J -c $J -o $TMP/corps -w '%{http_code}|%{redirect_url}' \
    -d "csrfToken=$JETON" -d "_formName=login" -d "form_timestamp=$HORO" \
    -d "username=$CPT" -d "password=$MDP" -d "otp_code=$CODE" \
    -d "redirect=" -d "local=0" "$URL/system/Auth/DoLogin")
  local HTTP=${REP%%|*}
  # ⚠️ Ne PAS chercher le message d'échec : l'interface est en français, le
  #    message « Login was invalid » est traduit, et un grep sur la version
  #    anglaise rend tous les cas « indéterminés ». Le critère sûr est la
  #    présence du FORMULAIRE de connexion dans la réponse : s'il est encore
  #    là, la connexion a été refusée.
  local MOTIF=""
  grep -q 'double authentification est obligatoire' $TMP/corps 2>/dev/null && MOTIF=" [mode obligatoire]"
  if grep -q 'name="username"' $TMP/corps 2>/dev/null; then
    printf "    %-44s REFUSÉE   (HTTP %s)%s\n" "$LIBELLE" "$HTTP" "$MOTIF"
  else
    printf "    %-44s ACCEPTÉE  (HTTP %s)\n" "$LIBELLE" "$HTTP"
  fi
}

echo "  --- 1. compte NON enrôlé (non-régression)"
tentative "mot de passe seul, sans code" ""

echo "  --- enrôlement"
SECRET=$(php_ca "print caOtpEnroler('$CPT');")
echo "    secret posé : ${SECRET:0:8}… (${#SECRET} caractères)"

echo "  --- 2. compte enrôlé"
tentative "bon mot de passe + bon code"   "$(php_ca "print caOtpCode('$SECRET', (int)floor(time()/caOtpPas()));")"
tentative "bon mot de passe + code faux"  "000000"
tentative "bon mot de passe + aucun code" ""

echo "  --- désenrôlement (procédure de secours) puis nouvelle tentative"
php_ca "print caOtpDesenroler('$CPT') ? \"    second facteur retiré\n\" : \"    ⛔ échec du retrait\n\";"
tentative "après désenrôlement, sans code" ""

echo "  --- ménage"
menage
