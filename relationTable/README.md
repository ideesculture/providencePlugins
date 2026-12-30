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

## Colonnes par écran, lecture seule, remplissage en série

- **Champ sur une ligne à lui** : les champs listés pour une table de relation dans la variable d'application
  `relationTable_wide_columns` (`[table => [codes]]`, écrite par l'écran de réglage de `profileSetup`) sont
  envoyés en dernier avec `wide: true` ; le thème les pose sous la ligne, sur toute la largeur.

- **Colonnes par écran** : la clé `columns` de la configuration garde, pour un écran de saisie donné, une
  partie des champs de la relation, dans l'ordre écrit (`columns = { gest_exposition = { ca_objects_x_occurrences
  = [rel_statut_objet, ...] } }`). Sans entrée, le tableau montre tous les champs de l'écran de la relation.
  La grille simple peut ainsi montrer trois colonnes là où la grille avancée les montre toutes.
- **Lecture seule** : sur une fiche ouverte en lecture seule, ou pour une relation que l'utilisateur ne peut
  pas modifier, les valeurs de la relation s'affichent en texte, sans champ de saisie.
- **Remplissage en série** : une case par ligne (et une case « toutes » en tête). Lignes cochées, on modifie
  un champ dans l'une : un bandeau propose de recopier la valeur dans les autres lignes cochées ; chaque ligne
  est enregistrée par le mécanisme habituel.

## Volume

Essai du 23 décembre 2026 sur une exposition fictive de 300 relations avec des objets (`EXP.2026.9300`,
onze champs par relation) : page servie en 2,3 s ; le bloc natif affiche les 100 premières relations puis
charge la suite au défilement ou par le lien « Afficher les N suivantes » (réglage « nombre par page » du
bloc) ; les champs sont rendus par lots de 25 lignes, 0,5 s et environ 670 Ko par lot.
