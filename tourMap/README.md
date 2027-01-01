# tourMap

Sur la fiche d'un parcours de visite, une **carte de ses points d'intérêt** : chaque point porte son numéro d'ordre dans le parcours, et les points consécutifs sont reliés par un trait pointillé en ligne droite.

La carte est placée sous la liste des points d'intérêt. Un clic sur un numéro ouvre une bulle avec le nom du point, son lieu et un lien vers sa fiche.

## Plans d'étage

La carte est dessinée par le greffon de carte `MapLibreIDC` du fork idc : les plans déclarés dans `map_layers.conf` y sont des couches. Le plan d'un point se lit, comme partout, dans le code entre parenthèses à la fin du libellé de sa géoréférence : « Salle 5 (RDC) ».

- Sur le fond de carte, tous les points sont affichés et reliés.
- Sur un plan, seuls les points de ce plan (et ceux qui n'en ont pas) sont affichés ; le trait relie les points consécutifs visibles. Quand la visite change d'étage, le trait s'interrompt et les numéros indiquent où elle reprend.

Un point sans géoréférence garde son numéro et il est cité sous la carte (« Sans position »).

## Dépendance

`mapping_plugin = MapLibreIDC` dans `app.conf`. Avec un autre greffon de carte, le plugin n'affiche rien.

## Configuration

`conf/tourMap.conf`, surchargé clé par clé par `conf/local/tourMap.conf` :

| Clé | Rôle |
|---|---|
| `enabled` | `1` pour activer (défaut `0`) |
| `georeference_element` | code du champ Geocode des points d'intérêt (`tour_stop_georeference`) |
| `after_bundle` | bloc de la fiche parcours après lequel la carte est placée (`ca_tour_stops_list`) |
| `height` | hauteur de la carte (`460px`) |

## Fonctionnement technique

- **Hook utilisé :** `hookBundleFormHTML`, sur les fiches `ca_tours` déjà enregistrées.
- Ordre des points : champ `rank` des points d'intérêt, celui de la liste de la fiche parcours.
- Position d'un point : premier point de sa première géoréférence.

## Installation

1. Lier le dossier dans `app/plugins/`.
2. `conf/local/tourMap.conf` avec `enabled = 1`.

## Licence

GNU GPL v3 — voir [../LICENSE](../LICENSE).
