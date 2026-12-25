# ImportMobilierNational

Import de notices d'objets depuis le catalogue en ligne du Mobilier national
(`collection.mobilier-national.fr`) : recherche, aperçu de la notice, import dans `ca_objects`.

## Lien avec ImportCnap

Les deux plugins vont ensemble. `ImportCnap` charge deux fichiers de celui-ci :

- `lib/importObjetCulture.php` — classe `ImportObjetCulture`, le moteur d'import commun ;
- `lib/vueImportCulture.php` — fonctions d'affichage `icStyle`, `icEchapper`, `icCompteRendu`.

`ImportCnap` ne fonctionne donc pas sans `ImportMobilierNational` posé à côté de lui dans
`app/plugins/`.

## Configuration

- `conf/ImportMobilierNational.conf` : `enabled`, et `controle_action`, l'action de rôle exigée
  par le contrôleur et pour afficher l'entrée du menu (par défaut `can_batch_import_metadata`).

Les champs et codes écrits par l'import (type d'objet `en_cours`, champs `numero_inventaire`, `titre`,
`cat_typo`, `description_longue`, `date_creation`, `materiaux_tech`, relations `auteur` et `deposant`)
sont ceux de l'installation d'origine, codés dans `lib/importObjetCulture.php`.

## À savoir

- `lib/sourceMobilierNational.php` interroge le site public de la source ; aucune clé n'est requise.
- Les anciens fichiers `lib/migration_functionlib.php`, `lib/_importObject.php` et `conf/mapping.conf`,
  qu'aucun fichier n'appelait plus, ont été retirés le 26/12/2026.
