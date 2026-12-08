# etatsMTE

<img src="../documentation/icons/etatsmte.png" alt="" height="120" align="right" />

Plugin Providence développé pour le **ministère de la Transition écologique** (MTE), sur l'instance des mobiliers classés. Il produit des constats d'état et des catalogues depuis l'interface, et automatise plusieurs champs propres à ce projet.

> ⚠️ **Plugin spécifique à un client.** Les identifiants de types, de listes et d'éléments sont ceux de l'instance MTE, en dur dans le code ou dans `conf/etatsMTE.conf`. Il n'est pas réutilisable tel quel sur une autre installation. Sa double authentification en a été extraite sous forme générique : [doubleFacteur](../doubleFacteur/).

## Fonctionnalités

### Constat d'état

L'action `Generer/ConstatDetat` produit un rapport **DOCX** pour un objet, à partir du modèle `templates/constat-detat.docx` (contrôleur `GenererController`). Le plugin ne pose pas lui-même de bouton dans l'inspecteur : le lien vers cette action vient de l'instance.

### Catalogues

Un menu **Catalogue** dans la barre de navigation, réservé aux rôles qui portent l'action `can_use_etatsMTE_catalogues` :

- *Standard* et *Spécifique* — deux formulaires de génération, filtrés par déposant, site, bâtiment, catégorie, type ; le catalogue spécifique ajoute l'adresse et le constat de présence ;
- *Téléchargements* — catalogues déjà produits.

La génération PDF tourne **en arrière-plan** : `generate_pdf.php` traite un fichier de job JSON et tient à jour un fichier `.status`, puis `stamp_pages.py` pose les pieds de page (titre du chapitre, foliotage) sur le PDF assemblé. Contrôleur : `CatalogueController`.

### Champs calculés à l'enregistrement (`hookSaveItem`)

- champs Oui/Non *inventorié*, *récolé*, *restauré*, *restitué* ;
- classement **Objet / Mobilier** (`calc_objet_mobilier`), déduit de la dénomination selon les listes `objet_denomination_ids` et `mobilier_denomination_ids` de la configuration ;
- **dernière localisation** (`calc_derniere_localisation`), aussi affichée dans l'inspecteur ;
- **numéro d'inventaire du déposant** au format `MTE_<n>`, posé s'il est resté vide ;
- **déposant** relié automatiquement selon le type d'objet (MTE, Mobilier national, CNAP, Sèvres, Versailles, musée national de la Marine), résolu par le nom de l'entité.

Des scripts `init_*.php` permettent de recalculer ces champs sur l'existant.

### Autres écrans

- recherche avancée propre au projet (`RechercheAvanceeController`) ;
- retrait d'une photo depuis la fiche (`MediaController`, réservé à `can_edit_ca_objects`) ;
- double authentification par code à usage unique (`SecuriteController`, `lib/otp.php`, `otp_admin.php`), entrée « Two-factor authentication » sous *My account*. Pour un usage hors MTE, préférer [doubleFacteur](../doubleFacteur/).

## Fichiers

| Fichier | Rôle |
|---|---|
| `etatsMTEPlugin.php` | hooks `hookAppendToEditorInspector`, `hookSaveItem`, `hookRenderMenuBar` |
| `conf/etatsMTE.conf` | activation et listes de dénominations Objet / Mobilier |
| `templates/constat-detat.docx` | modèle du constat d'état |
| `generate_pdf.php`, `stamp_pages.py` | génération des catalogues en arrière-plan |
| `REPRISE_controle_champs_obligatoires.md` | notes de reprise sur le contrôle des champs obligatoires, traité dans le contrôleur de l'éditeur d'objet de l'instance et non dans le plugin |

## Permissions

| Action | Effet |
|---|---|
| `can_use_etatsMTE_catalogues` | affiche le menu Catalogue et autorise la génération |

## Licence

GNU GPL v3 — voir [../LICENSE](../LICENSE).
