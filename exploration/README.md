# exploration

**Exploration visuelle** : les emplacements dessinés sur les plans de l'établissement. Chaque salle est colorée
selon son taux d'occupation ; un clic l'agrandit et montre ses objets, ceux à surveiller, et ouvre leur liste
dans la recherche.

## Ce qu'est une salle

Une salle est un **emplacement dont la géoréférence est un contour**. On le trace dans la fiche de
l'emplacement, avec l'outil « Tracé » du champ Géoréférence. Le plan sur lequel la salle se lit est donné, comme
partout, par le code du plan entre parenthèses à la fin du libellé de la géoréférence : « Salle 12 (RDC) ».
Sans code, la salle est dessinée sur le fond de carte.

Le champ Géoréférence doit donc être ouvert aux emplacements et placé dans leur éditeur (c'est le cas dans le
profil « Musées de France » v4).

## Accès

| Où | Quoi |
|---|---|
| Menu **Chercher > Exploration visuelle** | la page des plans |
| Tableau de bord | le widget « Exploration visuelle » (`Widgets/exploration`) |
| Fiche d'un emplacement qui est une salle | dans la colonne de gauche, le nombre d'objets et « Voir sur le plan » |

## Sur le plan

- **Couleur** : celle du taux d'occupation du plugin `occupation`, avec ses seuils — vert (place disponible),
  orange (se remplit), rouge (saturée). Le pourcentage est toujours écrit dans l'étiquette de la salle : la
  couleur ne porte jamais l'information seule. Une salle sans taux reste grise.
- **Clic sur une salle** : zoom, taux, nombre d'objets, objets à surveiller, vignettes, puis trois boutons :
  ouvrir la liste dans la recherche, ouvrir le plan intérieur, ouvrir la fiche de l'emplacement.
- **Plan intérieur** : quand les salles situées sous une salle sont dessinées sur un autre plan, le bouton
  « Ouvrir le plan intérieur » y conduit. Un bâtiment tracé sur le plan du site ouvre ainsi le plan de son étage.
- **Liste des salles** : à côté du plan, plan par plan. Elle fait la même chose qu'un clic et sert au clavier.
- **Objets non situés** : leur nombre est écrit sous le plan.

## Comptage : un mode par base

Clé `mode` de la configuration :

| Mode | Objets retenus |
|---|---|
| `emplacement` (défaut) | rangés dans la salle et ses sous-emplacements : dernier emplacement en date de l'objet, et contenu des contenants qui y sont rangés. C'est la règle du plugin `occupation` |
| `contour` | dont le point de géoréférence tombe dans le contour, **avec le même code de plan** |

Sans la condition sur le plan, deux étages superposés se mélangeraient : ils ont les mêmes coordonnées.

Les nombres affichés comptent tous les objets, sans tenir compte des droits de lecture fiche par fiche. Les
vignettes et la liste des objets à surveiller, elles, ne montrent que les fiches que l'utilisateur peut lire.

## Objets à surveiller

Bloc `watch` de la configuration. Chaque règle nomme :

- soit un champ liste de l'objet et les valeurs à surveiller (`element`, `values`) — la raison affichée est la
  valeur elle-même, par exemple « En restauration » ;
- soit des fiches liées à l'objet (`table`, `types`) dans l'un des états donnés (`status_element`, `statuses`).

Les règles livrées suivent le profil « Musées de France » et les machines à états du plugin `stateMachine` :
situation de l'objet (en prêt, sorti pour exposition, en restauration, en transit), prêt sortant parti,
intervention en cours.

## Liste dans la recherche

« Ouvrir la liste dans la recherche » met les objets de la salle dans un ensemble de l'utilisateur
(`exploration_<utilisateur>_<salle>`, remis à jour à chaque appel) et ouvre la recherche d'objets sur cet
ensemble. La recherche montre ainsi exactement les objets comptés sur le plan, sous-emplacements et contenants
compris.

## Dépendances

- `mapping_plugin = MapLibreIDC` dans `app.conf` : la carte, les plans (`map_layers.conf`) et la bibliothèque
  de carte sont ceux du fork idc. Aucune bibliothèque n'est chargée depuis un hôte tiers.
- Plugin `occupation` (facultatif) : sans lui, toutes les salles restent grises.
- Plugin `stateMachine` (facultatif) : il tient à jour les états que lisent les règles livrées.

## Configuration

`conf/exploration.conf`, surchargé clé par clé par `conf/local/exploration.conf` (listes et blocs remplacés
en entier) :

| Clé | Rôle |
|---|---|
| `enabled` | `1` pour activer (défaut `0`) |
| `mode` | `emplacement` ou `contour` |
| `georeference_element` | code du champ Geocode des emplacements et des objets (`georeference`) |
| `location_relationship` | type de relation objet-emplacement compté (vide : tous) |
| `content_relationship` | type de relation contenu-contenant (vide : les contenants ne sont pas ouverts) |
| `object_types` | types d'objets comptés (vide : tous) |
| `watch` | règles des objets à surveiller |
| `thumbnails` | nombre de vignettes d'une salle (24) |
| `height` | hauteur du plan (`640px`) |

Droit : **can_use_exploration**. Sans lui, ni le menu, ni la page, ni le widget.

## Mesures

Sur la base d'essai (49 800 objets, 1 100 liens objet-emplacement, 9 salles sur 3 plans) : comptage de toutes
les salles en 0,17 seconde, détail d'une salle de 70 objets en 0,17 seconde.

## Installation

1. Lier le dossier dans `app/plugins/`, et `Widgets/exploration` dans `app/widgets/`.
2. `conf/local/exploration.conf` avec `enabled = 1`.
3. Accorder `can_use_exploration` aux rôles concernés.

## Licence

GNU GPL v3 — voir [../LICENSE](../LICENSE).
