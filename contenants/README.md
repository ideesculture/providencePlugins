# contenants

Plugin Providence (CollectiveAccess 2.0) : des **contenants** — caisses archéologiques, boîtes
d'archives — décrits comme des fiches objet. Le contenant porte l'emplacement ; ce qu'il contient
le suit, sans ressaisie.

## Ce que fait le plugin

- **Création en série** (menu Outils > Contenants, ou bouton « Créer » dans la colonne de gauche
  d'une opération, d'un fonds ou d'un lot ; un contenant créé depuis un lot lui est rattaché par
  son champ natif « lot », sans type de relation) : type, préfixe, numéro de départ, quantité, dimensions
  facultatives, emplacement facultatif. Les premiers contenants sont créés tout de suite, les
  suivants par la tâche de fond ; l'écran montre l'avancement de chaque série.
- **Rangement** (bouton « Ranger » dans la colonne de gauche d'un objet ou d'un ensemble
  d'objets) : choix d'un contenant par son numéro ou son nom. Une fiche déjà rangée ailleurs est
  d'abord sortie de son ancien contenant ; la case « Sortir ces fiches du contenant où elles se
  trouvent », cochée par défaut, se décoche pour une fiche répartie sur plusieurs contenants (un
  dossier sur deux boîtes). Un contenant peut en contenir un autre, jamais lui-même ni ce qu'il
  contient.
- **Contenu** (bouton « Voir » sur un contenant) : les fiches contenues, leur emplacement, et un
  bouton pour en sortir une. L'écran est ouvert à quiconque peut lire la fiche du contenant ; les
  fiches que l'utilisateur ne peut pas lire sont comptées, pas listées.
- **Emplacement recopié** : quand un contenant change d'emplacement, ou quand une fiche y est
  rangée, le contenu reçoit le même emplacement comme nouvelle entrée de son historique, quelques
  secondes après (ou au passage suivant de la tâche de fond). La recherche par emplacement et les
  écrans qui lisent l'historique trouvent donc le contenu sans adaptation. Une fiche sortie d'un
  contenant garde le dernier emplacement reçu.

Aucun calcul n'est fait pendant l'enregistrement d'une fiche : le contenant est seulement inscrit
dans une file, traitée après la réponse et par la tâche périodique (`caUtils process-task-queue`).

## Paramétrage attendu

Le plugin ne crée ni type ni champ ; il les désigne par leur code dans sa configuration.

| Élément | Valeur livrée |
|---|---|
| Types d'objet « contenant » | `contenant_archeo`, `boite_archives` |
| Type de relation objet–objet, du contenu vers le contenant | `contenu_dans` (« est contenu dans » / « contient ») |
| Type de relation objet–emplacement de l'historique | `related` |
| Dimensions (conteneur et sous-champs numériques) | `dimensions` : `dimensions_height`, `dimensions_width`, `dimensions_depth` |
| Épaisseur du dos, pour les boîtes d'archives | `cont_dos` |
| Fiches depuis lesquelles une série se crée | collections (relation `part_of`), objets de type `fonds`, `subfonds`, `series`, `subseries` (relation `related`) |

Les dimensions se saisissent à la main, sur la série ou sur chaque contenant.

Deux réglages de l'instance, hors du plugin, comptent pour lui :

- **Déplacer un contenant depuis sa fiche** (bloc « Historique », bouton « Localiser ») suppose
  que la politique d'historique d'`app.conf` nomme le type de relation à créer :
  `trackingRelationshipType = related` dans l'élément `ca_storage_locations` de la politique (ou
  la clé globale `object_storage_location_tracking_relationship_type`). Sans cela l'éditeur
  enregistre sans rien écrire, pour toutes les fiches objet.
- **Le bloc des objets liés** de l'écran des contenants gagne à être limité aux types de relation
  `contenu_dans` et `related` : la liste livrée par le profil propose sinon deux « contient »
  (celui-ci, et l'inverse de « fait partie de », qui ne déplace rien).

## Installation

```bash
ln -s /chemin/vers/providencePlugins/contenants /chemin/vers/providence/app/plugins/contenants
```

Le plugin est **désactivé par défaut**. Pour l'activer, créer `conf/local/contenants.conf`
(non versionné) avec `enabled = 1` et les clés qui diffèrent de `conf/contenants.conf`. Les deux
tables du plugin (`plugin_contenants_queue`, `plugin_contenants_jobs`) sont créées à la première
ouverture d'un de ses écrans.

## Droits

| Action de rôle | Effet |
|---|---|
| `can_create_contenants` | création en série, entrée du menu Outils |
| `can_fill_contenants` | ranger une fiche dans un contenant, l'en sortir |

Voir ce que contient un contenant ne demande aucun de ces deux droits : il suffit de pouvoir
lire sa fiche. Les écrans vérifient en plus que l'utilisateur peut lire, et pour ranger modifier,
chaque fiche. Les actions qui écrivent ne s'exécutent qu'en POST avec le jeton de la session. Les
contenants créés par la tâche de fond sont inscrits au journal au nom de la personne qui a demandé
la série.

## Limites connues

- Pas de liste de modèles de contenants : les dimensions sont saisies.
- Le calcul d'occupation des réserves (mètres linéaires, m³) n'est pas dans ce plugin.
- Un contenant sans emplacement ne change rien à l'emplacement de son contenu.
- Une fiche répartie sur plusieurs contenants prend l'emplacement du dernier contenant traité.
- Un contenant supprimé n'est plus compté ni affiché ; ce qu'il contenait garde son dernier
  emplacement.
- Seul l'**emplacement** d'un contenant se reporte sur son contenu. Un contenant ajouté à un
  mouvement ou à un prêt y figure seul : son contenu n'y est pas ajouté et garde son dernier
  emplacement, comme la ligne « Emplacement » des écrans du plugin.
- Une fiche que l'utilisateur ne peut pas lire (accès par type ou par fiche) est comptée, jamais
  listée, et ne peut être ni rangée ni sortie par lui. Quand il déplace le contenant, les fiches
  qu'il ne peut pas modifier suivent par la tâche de fond (quelques minutes), les autres aussitôt.
- Un ensemble se range en entier quelle que soit sa taille (260 fiches essayées) ; l'écran n'en
  liste que les 200 premières et le dit.
- L'entrée du menu Outils suit le cache du menu, propre à chaque session : après activation,
  désactivation ou changement de droits, elle se met à jour au bout de dix minutes, ou à la
  connexion suivante. Entre-temps, l'entrée d'un plugin désactivé mène à la page d'erreur générique.

## Modèles de contenants

L'écran de création en série propose une liste « Modèle ». Choisir un modèle remplit la hauteur, la largeur, la profondeur et l'épaisseur du dos ; ces valeurs restent modifiables avant la création, et sont enregistrées dans les champs numériques de chaque contenant. Seuls les modèles du type choisi sont proposés.

Les modèles se décrivent dans la clé `models` de `conf/contenants.conf` (nom, types concernés, dimensions). Le plugin en livre sept : trois boîtes d'archives (dos de 8, 10 et 12 cm), trois caisses à la norme Europe (60 × 40 cm, hauteurs 12, 22 et 32 cm) et la palette Europe de 120 × 80 cm, sans hauteur. Un fichier `conf/local/contenants.conf` remplace la liste entière.

