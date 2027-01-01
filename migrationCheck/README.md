# migrationCheck

Rapprochement d'une migration. Une liste d'identifiants tirée de l'ancien système (un fichier CSV, une
fiche par ligne) est comparée aux fiches de la base :

- retrouvés dans la base ;
- dans le fichier, absents de la base ;
- dans la base, absents du fichier ;
- doublons dans le fichier ; doublons dans la base.

Chaque liste s'exporte en CSV. Rien n'est écrit dans la base ; la dernière comparaison de chaque
utilisateur est gardée dans `app/tmp/migrationCheck/` pour les exports.

La comparaison ignore la casse et les espaces en trop. Le séparateur du fichier est reconnu
(point-virgule, virgule, tabulation), ainsi que l'encodage (UTF-8 ou Windows-1252).

## Installation

1. `conf/local/migrationCheck.conf` avec `enabled = 1`, puis `caUtils clear-caches`.
2. Donner le droit `can_check_migration`. Les listes montrent les identifiants de toutes les fiches,
   quels que soient les accès de l'utilisateur : à réserver aux personnes qui pilotent la migration.

Clé `tables` : les genres de fiches proposés et, pour chacun, les champs comparables (champ natif comme
`idno`, ou code d'un champ de métadonnées qui porte l'ancien numéro).
