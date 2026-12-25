# contenants

Plugin Providence (CollectiveAccess 2.0) : des **contenants** — caisses archéologiques, boîtes
d'archives — décrits comme des fiches objet. Le contenant porte l'emplacement ; ce qu'il contient
le suit, sans ressaisie.

## Ce que fait le plugin

- **Création en série** (menu Outils > Contenants, ou bouton « Créer » dans la colonne de gauche
  d'une opération ou d'un fonds) : type, préfixe, numéro de départ, quantité, dimensions
  facultatives, emplacement facultatif. Les premiers contenants sont créés tout de suite, les
  suivants par la tâche de fond ; l'écran montre l'avancement de chaque série.
- **Rangement** (bouton « Ranger » dans la colonne de gauche d'un objet ou d'un ensemble
  d'objets) : choix d'un contenant par son numéro ou son nom. Une fiche peut être rangée dans
  plusieurs contenants (un dossier réparti sur deux boîtes) ; un contenant peut en contenir un
  autre, jamais lui-même ni ce qu'il contient.
- **Contenu** (bouton « Voir » sur un contenant) : les fiches contenues, leur emplacement, et un
  bouton pour en sortir une.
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

Les écrans vérifient en plus que l'utilisateur peut lire, et pour ranger modifier, chaque fiche.
Les actions qui écrivent ne s'exécutent qu'en POST avec le jeton de la session.

## Limites connues

- Pas de liste de modèles de contenants : les dimensions sont saisies.
- Le calcul d'occupation des réserves (mètres linéaires, m³) n'est pas dans ce plugin.
- Un contenant sans emplacement ne change rien à l'emplacement de son contenu.
