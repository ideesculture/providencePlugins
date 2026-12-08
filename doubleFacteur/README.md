# doubleFacteur — double authentification TOTP pour Providence

<img src="../documentation/icons/doublefacteur.svg" alt="" height="120" align="right" />

Second facteur par code à usage unique (TOTP, RFC 6238), compatible Google
Authenticator, Microsoft Authenticator, FreeOTP, Aegis…

Repris du greffon `etatsMTE` (Mobiliers classés, 10/2026), où la mécanique
était mêlée à ce client : constantes figées dans le code, nom d'émetteur en
dur, caractère obligatoire non débrayable, écran de changement de mot de passe
dans le même contrôleur. Ici le greffon est autonome et tout vient de
`conf/double_facteur.conf`.

## Pourquoi un greffon

CollectiveAccess **2.0.x n'offre aucun second facteur** : ni dans le code, ni
en base, ni dans les bibliothèques livrées. Tout est donc ici.

⚠️ **Les versions plus récentes en embarquent un** (`app/lib/Auth/MFA/`,
réglages `mfa_*` dans `authentication.conf`, écran
`themes/default/views/system/preferences_mfa_html.php`), avec codes de secours
et repli par courriel. Il est présent sur gedepats et les instances de
démonstration du parc. **Le jour où une instance monte sur cette version, ce
greffon doit céder la place** : désenrôler les comptes avec `otp_admin.php
desenroler`, retirer les trois greffes ci-dessous, puis activer `mfa_enabled`.
Les deux mécanismes vérifieraient sinon deux codes différents sur le même
écran.

## Ce que le greffon ne peut pas faire seul

La vérification a lieu **à la connexion**, dans un contrôleur du cœur :
`BaseApplicationPlugin` n'expose aucun point d'accroche à cet endroit. Trois
greffes sont donc nécessaires **sur l'instance**, et à reporter après chaque
montée de version :

| Fichier | Greffe |
|---|---|
| `app/controllers/system/AuthController.php` | vérification du code dans `DoLogin()` |
| `themes/<thème>/views/system/login_html.php` | champ `otp_code` dans le formulaire |
| `app/conf/navigation.conf` | entrée de menu vers l'écran d'enrôlement |

Le script `install/pose_greffes.sh` les pose, les vérifie et sait les retirer
(`--retirer`). Il refuse de s'exécuter sur une version qui embarque son propre
MFA. Chaque greffe est **idempotente** et sauvegarde le fichier
d'origine.

⚠️ La greffe d'`AuthController.php` est écrite pour qu'un greffon absent ou
désactivé **ne bloque pas la connexion** : elle teste `file_exists()` puis
`function_exists()` avant d'appeler quoi que ce soit. Supprimer le répertoire
du greffon ne peut donc pas enfermer tout le monde dehors — ce qui n'était pas
vrai de la version MTE, qui faisait un `require_once` sec.

## Réglages

Voir `conf/double_facteur.conf`, commenté ligne à ligne. Les deux qui comptent :

- `enabled` : coupe-circuit. À 0, plus aucun code n'est demandé, même aux
  comptes enrôlés.
- `obligatoire` : à 0 (valeur de départ), le second facteur est **facultatif,
  compte par compte** — un compte sans secret se connecte exactement comme
  avant. À 1, un compte non enrôlé dispose de `tolerance` connexion(s) pour
  s'enrôler, puis se voit refusé.

Les autres clés :

| Clé | Rôle |
|---|---|
| `emetteur` | nom affiché dans l'application du téléphone, à côté du compte ; n'entre pas dans le calcul du code |
| `pas` | pas de temps en secondes (30, la valeur attendue par toutes les applications courantes) |
| `chiffres` | longueur du code (6) |
| `fenetre` | tolérance de dérive d'horloge, en nombre de pas de part et d'autre de l'instant courant (2 = ±60 s ; à ±30 s, des téléphones légèrement décalés voyaient tous leurs codes refusés) |
| `tolerance` | nombre de connexions sans second facteur laissées à un compte non enrôlé quand `obligatoire = 1` |

Une conf locale, si elle existe, prime : `conf/local/double_facteur.conf`.

Côté code : contrôleur `SecuriteController` (écran d'enrôlement, `/index.php/doubleFacteur/Securite/Index`) ; `hookRenderMenuBar` et `hookRenderWidgets` sont déclarés sans effet.

## Où vit le secret

Dans `ca_users.vars` (`setVar`/`getVar`), clé `idc_otp_secret`. Aucune
modification de schéma, donc aucun conflit à la montée de version. Le compteur
de connexions tolérées vit à côté (`idc_otp_connexions_tolerees`) : **en base**,
pour qu'il ne se contourne ni en changeant de navigateur, ni en vidant les
cookies, ni en passant sur un autre poste.

## Utilisation

- **Un utilisateur s'enrôle lui-même** : menu *Gérer → Double
  authentification*, ou `/index.php/doubleFacteur/Securite/Index`. Le secret
  n'est posé qu'**après** qu'un code valide a été saisi : on ne peut pas
  s'enfermer dehors en quittant la page.
- **Dépannage** (téléphone perdu, compte bloqué en mode obligatoire) :
  ```
  sudo -u www-data php app/plugins/doubleFacteur/otp_admin.php \
      /var/www/<instance>/collectiveaccess/providence desenroler <utilisateur>
  ```
- **État du parc de comptes** : la même commande avec `etat`.

## Pièges relevés

- **Fenêtre de tolérance.** À ±30 s, une utilisatrice du MTE voyait *tous* ses
  codes refusés (horloge de téléphone décalée). `fenetre = 2`, soit ±60 s, est
  la valeur retenue. La RFC 6238 l'admet explicitement.
- **Message d'erreur.** Un code faux rend le même message qu'un mot de passe
  faux : il ne doit pas révéler si c'est le mot de passe ou le code qui a
  manqué, ni si le compte existe.
- **Décompte de la tolérance.** Il n'a lieu qu'après validation du mot de
  passe, et **avant** `doAuthentication()` : à cet endroit cette méthode émet
  la réponse et appelle `exit`, donc rien de ce qui la suit ne s'exécute. Sans
  la validation préalable, quelqu'un connaissant un simple identifiant pourrait
  épuiser la tolérance d'un tiers en se trompant volontairement de mot de passe.
- **Cache de vues.** Après la pose, vider `app/tmp/caCompiledView*`, sinon la
  vue de connexion servie reste l'ancienne.

## Recette

`install/recette.sh` éprouve la chaîne complète sur l'instance, avec un compte
jetable, et rend un verdict par cas :

```
1. compte NON enrôlé, bon mot de passe          -> doit PASSER (non-régression)
2. compte enrôlé, bon mot de passe, bon code    -> doit PASSER
3. compte enrôlé, bon mot de passe, code faux   -> doit ÉCHOUER
4. compte enrôlé, bon mot de passe, aucun code  -> doit ÉCHOUER
5. après désenrôlement, sans code               -> doit PASSER (dépannage)
```

Résultat au DOCIP le 01/12/2026 : les cinq cas conformes.

### Pièges de la recette, à ne pas réapprendre

- **`ca_users::delete()` ne supprime pas la ligne** : il bascule `userclass` à
  255 et met à jour. Le nom d'utilisateur reste donc pris, la création suivante
  échoue sur l'unicité, et toute la recette se joue alors contre l'ANCIEN
  compte — dont le mot de passe a changé. Le script réutilise la ligne en lui
  reposant un mot de passe connu.
- **Les champs cachés de CollectiveAccess sont écrits en apostrophes simples**
  (`name='csrfToken'`) : une extraction qui cherche `value="…"` ne trouve rien.
  Et trois champs sont exigés, pas seulement le jeton : `csrfToken`,
  `_formName` et `form_timestamp`.
- **Ne pas chercher le message d'échec** : l'interface est traduite, un grep sur
  « Login was invalid » rend tous les cas indéterminés sur une installation
  française. Le critère sûr est la présence du *formulaire* de connexion dans
  la réponse.
- Le calcul TOTP a été confronté à une implémentation indépendante sur six pas
  de temps : identique.
