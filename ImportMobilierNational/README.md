# ImportMobilierNational

Import de notices d'objets depuis le catalogue en ligne du Mobilier national
(`collection.mobilier-national.fr`) : recherche, aperçu de la notice, import dans `ca_objects`
selon la table de correspondance `conf/mapping.conf`.

## Lien avec ImportCnap

Les deux plugins vont ensemble. `ImportCnap` charge deux fichiers de celui-ci :

- `lib/importObjetCulture.php` — classe `ImportObjetCulture`, le moteur d'import commun ;
- `lib/vueImportCulture.php` — fonctions d'affichage `icStyle`, `icEchapper`, `icCompteRendu`.

`ImportCnap` ne fonctionne donc pas sans `ImportMobilierNational` posé à côté de lui dans
`app/plugins/`.

## Configuration

- `conf/ImportMobilierNational.conf` : `enabled`, et `controle_action`, l'action de rôle exigée
  par le contrôleur et pour afficher l'entrée du menu (par défaut `can_batch_import_metadata`).
- `conf/mapping.conf` : correspondance entre les champs de la source et les champs
  CollectiveAccess. Les codes de champs et de listes livrés (`denomination_meta`, `domaine_meta`,
  `epoque_meta`, `style_meta`, `materiaux_tech`, types de relation 101 et 89) sont ceux de
  l'installation d'origine : à adapter au profil de l'instance.

## À savoir

- `lib/sourceMobilierNational.php` interroge le site public de la source ; aucune clé n'est requise.
- `lib/migration_functionlib.php` est le même fichier que dans `ImportCnap`, avec `create_function`
  remplacée par une fonction fléchée pour PHP 8.
