# ImportCnap

Import de notices d'objets depuis un fichier tableur, avec une **table de
correspondance déclarée en configuration** plutôt que codée dans le plugin.

⚠️ Le nom du répertoire dit `Cnap`, mais la configuration livrée annonce
`export_display = Import Mobilier National`. Les deux institutions sont
distinctes : le plugin a vraisemblablement été écrit pour l'une puis réemployé
pour l'autre. Vérifier à quel usage il sert avant de s'appuyer sur son nom.

## La table de correspondance

`conf/mapping.conf` associe chaque colonne du fichier source à une cible
CollectiveAccess, avec un libellé affiché à l'écran et, s'il y a lieu, la liste
d'autorité qui contraint la valeur :

    mapping = {
        title_or_designation = {
            title  = "Titre de l'objet",
            target = ca_objects.preferred_labels
        },
        denomination = {
            title  = "Dénomination",
            target = ca_objects.denomination_meta,
            list   = denomination_list
        },
        ...
    }

Adapter cette table suffit pour servir un autre jeu de colonnes : le code n'a
pas à être touché.

## Pose

Déposer le répertoire dans `app/plugins/`, puis :

    # app/plugins/ImportCnap/conf/ImportCnap.conf
    enabled = 1
    export_display = Import Mobilier National
    delete_export_files_older_than = 86400
    controle_action = can_batch_import_metadata

`controle_action` est le droit exigé pour atteindre l'écran, et
`delete_export_files_older_than` la durée de vie des fichiers déposés, en
secondes — un jour par défaut.

## Compatibilité

Providence **2.0.12**, PHP 8.4. Étend `BaseApplicationPlugin`.

⚠️ `lib/migration_functionlib.php` employait `create_function`, **supprimé en
PHP 8.0** : remplacé par une fonction fléchée le 22/12/2026. Sans ce correctif,
l'appel à `cls()` provoquait une erreur fatale.

## Dépendance : ImportMobilierNational

Le contrôleur charge `lib/sourceCnap.php` (classe `SourceCnap`, interrogation de l'API de la
collection en ligne du Cnap) et deux fichiers du plugin `ImportMobilierNational` :
`lib/importObjetCulture.php` (classe `ImportObjetCulture`) et `lib/vueImportCulture.php`
(fonctions `icStyle`, `icEchapper`, `icCompteRendu`). Les deux plugins se posent ensemble.
