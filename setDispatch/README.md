# setDispatch

Verse les fiches d'un ensemble dans une fiche et ses parties : les objets d'une sélection brouillon
dans une exposition, chaque objet allant dans la salle choisie pour lui.

Sur la fiche d'un ensemble, colonne de gauche, un bouton par destination déclarée (« Verser dans une
exposition »). Premier écran : choisir l'exposition. Second écran : chaque objet de l'ensemble avec sa
salle (ou l'exposition elle-même, ou « laisser de côté »), et « Tout mettre dans » pour aller vite.
Les liens sont créés avec le type de relation déclaré ; un objet déjà lié à la salle choisie n'est pas
lié deux fois. Le plugin ajoute des liens et n'en retire aucun : changer un objet de salle laisse
l'ancien lien en place.

## Installation

1. `conf/local/setDispatch.conf` avec `enabled = 1`, puis `caUtils clear-caches`.
2. Donner le droit `can_dispatch_sets` aux rôles concernés.

Aucune table n'est créée. Aucun type n'est écrit dans le code : les destinations se déclarent dans
`conf/setDispatch.conf` (clé `targets` : genre de fiches de l'ensemble, table et types de la
destination, types des parties, type de relation).
