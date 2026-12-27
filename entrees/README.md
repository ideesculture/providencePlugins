# entrees

Ce qui est **annoncé** et ce qui est **reçu** : dons, dépôts, versements d'archives, arrivages de
mobilier archéologique.

Une entrée est *annoncée* tant que sa date de réception est vide, *reçue* dès qu'elle est remplie.
Il n'y a ni champ de statut, ni bouton, ni enchaînement : c'est la date qui fait l'état.

Le plugin ne stocke rien. Il lit les fiches à chaque affichage.

## Deux supports, un même comportement

| Ce qui arrive | Support | Une entrée = |
|---|---|---|
| Œuvres, objets, fonds d'archives | le **lot** (`ca_object_lots`) | le lot |
| Mobilier et documentation de fouille | un **bloc répétable** sur une collection (`ca_collections`) | une ligne du bloc |

Sur le lot, le plugin lit ce que le lot offre déjà : les entités liées (« Versé par »), l'emplacement
lié (« Emplacement visé »), et quatre champs simples (date prévue, date de réception, quantité
annoncée avec son unité, nombre de contenants). Sur le bloc, ce sont ses sous-champs.

## Ce que fait le plugin

- **Colonne de gauche du lot** : annoncé pour telle date, ou reçu le ; quantité annoncée ; ce qui est
  réellement arrivé (mesure des contenants rattachés au lot) ; écart.
- **Colonne de gauche de l'opération** : versements annoncés, versements reçus et leur total
  annoncé, contenants de l'opération, écart **au total de l'opération**. Le bloc ne dit pas quel
  contenant est arrivé avec quel versement : c'est voulu.
- **Outils > Entrées annoncées et reçues** : les entrées annoncées (la plus proche d'abord, celles
  sans date en tête), puis les 200 dernières reçues avec leur écart.
- **Prévision** : le plugin `occupation` lit les entrées annoncées pour sa prévision à une date.

L'écart est affiché, il ne bloque rien. Il n'y a pas de calcul « partiel » ou « complet ».

Les contenants reçus se créent depuis le lot ou l'opération avec le plugin `contenants`
(bouton « Créer » de la colonne de gauche). Un contenant créé depuis un lot est rattaché au lot par
son champ natif « lot ».

## Dépendances

- `occupation` (facultatif) : mesure les contenants. Sans lui, les entrées sont listées sans
  comparaison, et un message le dit.
- `contenants` (facultatif) : création des contenants en série depuis un lot ou une opération.
- `documentTemplates` (facultatif) : accusé de réception. Deux modèles Word sont livrés dans
  `modeles/`, à déposer dans « Modèles de documents » : un pour le lot, un pour l'opération.

## Configuration (`conf/entrees.conf`)

Aucun code de type, de champ ou de relation n'est écrit dans le code. `conf/local/entrees.conf`
(non versionné) surcharge clé par clé ; `records` et `blocks` se remplacent en entier.

| Clé | Rôle |
|---|---|
| `enabled` | `1` pour activer (livré à `0`) |
| `records` | par table (`ca_object_lots`) : types concernés, champs de date, de quantité, d'unité, de nombre de contenants, relation vers l'emplacement visé, relations vers qui verse |
| `blocks` | par table (`ca_collections`) : types concernés, code du bloc, codes de ses sous-champs, relation entre un contenant et la fiche |
| `unit_codes` | code de chaque unité (ml, m³) dans la liste des unités |

## Paramétrage

`parametrage/lots.json` décrit ce qui est posé sur les lots du profil Musées de France v4 : les
quatre champs, le champ `note` étendu aux lots, le type de relation `emplacement_vise`, et l'écran
principal de l'éditeur de lots. Les lots n'ont qu'un éditeur (`object_lots_cataloguers_ui`) : son
écran principal ne reçoit que ce qui fait la prévision (versé par, date prévue, date de réception,
quantité et unité, emplacement visé), et un second écran « Réception » porte le nombre de
contenants, les documents et la note. C'est une spécification pour l'outil de paramétrage
d'idéesculture ; elle sert aussi de référence pour reporter le socle dans un profil d'installation.
L'unité réutilise la liste `occ_unites` du plugin `occupation`.

Trois retraits ne sont pas faits par l'outil, qui n'enlève rien : le second éditeur de lots du
profil (`standard_object_lots_ui`, doublon), le champ natif « Statut d'acquisition » de l'écran
principal (le plugin n'a pas de statut), et le bloc « autres noms » qui y tenait la place du nom.

Le bloc « Versement » des opérations archéologiques est décrit dans le dépôt `archeologie`.

## Droit

`can_view_entrees` : voir la liste et les lignes de la colonne de gauche. Une entrée d'une fiche que
l'utilisateur ne peut pas lire n'est pas listée.

## Limites

- Un lot ne porte qu'une entrée. Une arrivée en plusieurs fois se décrit par plusieurs lots, ou par
  un bloc sur une collection.
- L'écart en mètres linéaires suppose des boîtes dont le dos est mesuré.
- Tant que la date de réception n'est pas saisie, des contenants déjà rattachés comptent dans
  l'occupation **et** l'entrée compte dans la prévision : la colonne de gauche le signale
  (« Déjà rattaché au lot »).

## Numérotation des lots

Le plugin ne numérote pas les lots : c'est la numérotation native de Providence. Pour un numéro généré par type, sous la forme `<préfixe>.<année>.<compteur>` (par exemple `ACQ.2026.001` pour une acquisition, `ENT.2026.001` pour une entrée temporaire), déclarer dans `app/conf/local/multipart_id_numbering.conf` un format par type de lot sous `ca_object_lots`, avec trois éléments : `CONSTANT` (le préfixe), `YEAR` et `SERIAL`. Les numéros déjà attribués ne sont pas modifiés.
