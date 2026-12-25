# ImportCnap

Recherche une œuvre dans la collection en ligne du **Cnap** (Centre national des arts plastiques,
API publique navigart), montre ce que l'import écrirait, puis crée la fiche Objet.

## Fonctionnement

1. **Recherche** par numéro d'inventaire, auteur ou mots : liste des notices, avec l'indication
   de celles qui sont déjà dans la base.
2. **Aperçu** d'une notice : champs repris, champs non repris avec la raison. Rien n'est écrit.
3. **Import** : création de la fiche et compte rendu. Les images ne sont pas importées.

Le moteur d'import (`ImportObjetCulture`) et les fonctions d'affichage du compte rendu sont dans
le plugin **ImportMobilierNational** (`lib/importObjetCulture.php`, `lib/vueImportCulture.php`) :
ce plugin doit être présent dans `app/plugins/`, même désactivé.

## État au 26/12/2026

Le moteur écrit dans les champs de l'installation d'origine (type d'objet `en_cours`, champs
`numero_inventaire`, `titre`, `cat_typo`, `description_longue`, `date_creation`,
`materiaux_tech`, relations `auteur` et `deposant`). Sur un autre profil, la recherche et la
lecture d'une notice fonctionnent, pas la création de la fiche. L'adaptation au profil Musées de
France est en cours.

## Configuration

`conf/ImportCnap.conf` :

| Clé | Effet |
|---|---|
| `enabled` | `1` active le plugin, `0` le désactive |
| `controle_action` | action de rôle exigée pour voir l'entrée du menu Importer et atteindre les écrans (`can_batch_import_metadata` par défaut) |

## Compatibilité

Providence 2.0.12, PHP 8.4.
