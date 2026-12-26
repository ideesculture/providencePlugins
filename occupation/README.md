# occupation

Taux d'occupation des réserves : en **mètres linéaires** pour les archives, en **mètres cubes**
pour l'archéologie, à partir des mesures des contenants rangés dans chaque emplacement.

Le plugin lit les contenants du plugin `contenants` (fiches objet, relation « est contenu dans »,
historique d'emplacement) par leurs codes, réglés en configuration ; il ne charge pas son code.

## Ce que l'on saisit

Sur la fiche d'un emplacement :

- **Unité d'occupation** : ml ou m³. Vide, elle est héritée de l'emplacement parent.
- **Capacité utile** : un nombre, dans l'unité de l'emplacement (longueur utile de tablette, ou
  volume utile). Elle se saisit au niveau voulu : tablette, travée, salle, dépôt.

Sur un contenant : l'épaisseur du dos (ml), ou hauteur, largeur et profondeur (m³).

## Règles

**Capacité**

- Un niveau additionne ses sous-emplacements, sauf si une capacité y est saisie : elle prime.
- Si une partie seulement des sous-emplacements a une capacité, le niveau est dit « partiel »
  (« 2 sous-emplacements renseignés sur 3 »), sans taux.
- Sans capacité : « capacité non renseignée », jamais 0 %.
- Un niveau qui réunit des ml et des m³ n'a pas de taux global.

**Occupation**

- Somme des mesures des contenants dont l'emplacement courant est l'emplacement ou l'un de ses
  sous-emplacements de même unité.
- Un contenant qui a sa mesure compte pour elle ; ce qu'il contient est ignoré.
- Un contenant sans sa mesure (palette sans hauteur, par exemple) compte pour les contenants
  placés **directement** dedans, selon la même règle, sur six niveaux au plus.
- Un contenant sans mesure et sans contenant à l'intérieur est signalé à part (« plus 12
  contenant(s) sans mesure », avec leur liste). Exception : une palette nue (largeur et
  profondeur, pas de hauteur, rien dessus) compte pour zéro et n'est pas signalée.
- `exclusion_element` et `exclusion_values` écartent les contenants qui ne prennent plus de place
  (un contenant versé, par exemple).
- Hors contenants, seul le **métrage hors boîte** des archives compte (voir ci-dessous) : un objet
  rangé directement sur une tablette ne compte pas.

**Métrage hors boîte (archives)**

- Un champ nombre, en mètres linéaires, saisi sur un fonds ou un dossier pour la part qui n'est
  pas en boîte (`loose_element`, `loose_types`).
- Il s'ajoute, en ml, à l'emplacement courant de la fiche. L'écran le distingue : « dont 0,5 ml
  hors boîte ».
- **Une seule source par fonds** : le chiffre d'un niveau englobe les niveaux inférieurs. Quand un
  fonds (ou tout niveau supérieur) porte un chiffre, ceux de ses dossiers ne sont pas comptés.
- Une fiche chiffrée sans emplacement n'est comptée nulle part : l'écran la liste à part.

## Écrans

- **Outils > Occupation des réserves** : emplacements saturés, puis tout l'arbre, avec pour chaque
  niveau le taux, l'occupé, la capacité et le reste. La couleur est toujours doublée du chiffre et
  d'un mot (« place disponible », « à surveiller », « saturé »).
- **Fiche d'un emplacement** : la même ligne dans la colonne de gauche, avec la date du calcul.
- **Contenants sans mesure** d'un emplacement et de ses sous-emplacements.
- **Widget « Réserves saturées »** du tableau de bord (`Widgets/occupation`, à lier dans
  `app/widgets/`).

## Calcul

- Une table du plugin garde, par emplacement, la somme de ce qui y est rangé directement. Les
  totaux des niveaux supérieurs sont additionnés à l'affichage. **La fiche de l'emplacement n'est
  jamais enregistrée par le calcul.**
- Au déplacement d'un contenant, l'emplacement de départ et celui d'arrivée sont marqués et
  recalculés juste après la réponse (quelques secondes). Il en va de même quand ses mesures
  changent, ou quand il entre dans un autre contenant ou en sort.
- La tâche de fond (`caUtils process-task-queue`) traite les emplacements marqués, compare le
  nombre de contenants de chaque emplacement à celui du dernier calcul (une suppression n'envoie
  aucun signal) et fait un passage complet une fois par jour, à partir de `full_run_hour`.
- « Tout recalculer maintenant » lance le passage complet à la demande.

## Installation

```bash
ln -s /chemin/vers/providencePlugins/occupation /chemin/vers/providence/app/plugins/occupation
ln -s /chemin/vers/providencePlugins/Widgets/occupation /chemin/vers/providence/app/widgets/occupation
```

Le plugin est **désactivé par défaut** : créer `conf/local/occupation.conf` (non versionné) avec
`enabled = 1` et les clés qui diffèrent de `conf/occupation.conf`. Ses trois tables
(`plugin_occupation_values`, `plugin_occupation_dirty`, `plugin_occupation_unmeasured`) sont
créées à la première ouverture de l'écran ou au premier passage de la tâche de fond.

Le profil doit porter, sur les emplacements, un champ nombre (`occ_capacite`) et un champ liste
(`occ_unite`, valeurs `ml` et `m3`) ; leurs codes se règlent dans la configuration. Pour le métrage hors
boîte : un champ nombre sur les types fonds et dossier (`arch_metrage_hb`), et le bloc d'historique
d'emplacement sur leur écran de saisie.

## Droits

| Action de rôle | Effet |
|---|---|
| `can_view_occupation` | écran, ligne de la fiche emplacement, widget, entrée du menu Outils |
| `can_recompute_occupation` | bouton « Tout recalculer maintenant » |

## Limites connues

- Pas de prévision (entrées annoncées, sorties prévues) : lot suivant.
- Le chiffre saisi sur un fonds change ce que comptent ses dossiers à leur propre emplacement :
  cet effet est pris en compte au passage suivant de la tâche de fond (trois minutes au plus).
- Pas de recherche d'une place libre, une seule jauge par emplacement.
- La jauge n'apparaît pas dans le navigateur d'emplacements de CollectiveAccess, seulement sur
  l'écran du plugin et sur la fiche.
- L'emplacement d'un contenant est la dernière entrée de son historique d'emplacement : un
  contenant parti en prêt ou en mouvement continue d'occuper sa place.
- Un changement des règles d'exclusion ne vaut qu'au calcul suivant de chaque emplacement.

## Compatibilité

Providence 2.0.12, PHP 8.4.
