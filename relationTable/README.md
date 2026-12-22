# relationTable

Partie serveur de l'affichage des relations en tableau du thème Providence `ideesculture`.

Le thème (`themes/ideesculture/assets/ideesculture/relationtable.js` et `.css`, dans le dépôt Providence) présente chaque bundle de relation en lignes : fiche liée, type de relation, puis les champs portés par la relation quand un écran d'édition interstitiel est configuré pour elle. Ce plugin fournit ce que le cœur n'offre pas :

| Action | Méthode | Rôle |
|---|---|---|
| `relationTable/Relation/Info/t/<table de relation>` | GET | colonnes (champs de la relation) configurées pour cette table |
| `relationTable/Relation/Cells/t/<table>/ids/<id,id,…>` | GET | champs de plusieurs relations existantes, rendus par le code natif des bundles |
| `relationTable/Relation/Create` | POST | crée une relation seule entre deux fiches enregistrées |
| `relationTable/Relation/SetType` | POST | change le type d'une relation existante |

L'enregistrement des champs d'une relation ne passe pas par ce plugin : le thème les poste à l'action native `editor/Interstitial/Save`.

Plugin désactivé : le thème laisse les bundles de relation tels que le cœur les affiche.

## Configuration

`conf/relationTable.conf`, à surcharger par `conf/local/relationTable.conf` :

- `enabled` : 0 par défaut ;
- `excluded_related_tables` : tables liées jamais mises en tableau (représentations par défaut) ;
- `max_rows_per_request` : nombre de relations rendues par requête.

## Droits

- `Create` : l'utilisateur doit pouvoir enregistrer la fiche en cours et avoir le bundle de la table liée en modification ; POST avec jeton de session uniquement.
- `Cells`, `SetType` : même règle que l'éditeur interstitiel natif (pouvoir enregistrer l'une des deux fiches liées).

## Limites connues

- Les colonnes viennent du premier écran de l'interface d'édition de la table de relation ; sans interface, le tableau s'arrête au type.
- Une relation créée l'est immédiatement : quitter l'écran sans enregistrer ne l'annule pas.
