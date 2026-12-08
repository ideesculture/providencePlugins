# simpleList

<img src="../documentation/icons/simplelist.svg" alt="" height="120" align="right" />

Éditeur **léger de listes et de vocabulaires** (`ca_lists`) pour Providence. Il affiche sur une même page plusieurs listes sous forme d'arbre hiérarchique, charge les valeurs à la demande et permet l'**ajout en masse** de nouvelles valeurs depuis une zone de texte, une valeur par ligne.

Pensé comme une alternative plus rapide à l'éditeur de listes natif, quand il faut parcourir ou enrichir plusieurs vocabulaires contrôlés côte à côte.

## Installation

Déposer le dossier dans `app/plugins/` de Providence, de préférence par lien symbolique depuis ce dépôt, puis adapter `conf/simpleList.conf` : les listes de l'exemple livré sont celles de l'instance d'origine.

## Configuration (`conf/simpleList.conf`)

| Clé | Rôle |
|---|---|
| `enabled` | `1` pour activer (défaut) |
| `pages` | liste des *pages* exposées ; chaque page regroupe plusieurs listes sous une seule entrée de menu |
| `item_type_id` | type des valeurs de liste créées par l'ajout en masse |
| `locale_id` | locale des libellés créés par l'ajout en masse |

Chaque page est un bloc qui porte son nom :

```
pages = ["references"]
references = {
    label = "Tables de référence",
    menu = "find",
    lists = [thesaurus, color_list, forme]
}
```

- `label` — intitulé de l'entrée de menu et titre de la page ;
- `menu` — menu de premier niveau qui reçoit l'entrée : `find`, `edit`, `manage`, `import`… ;
- `lists` — codes `ca_lists.list_code` affichés sur la page.

Les clés `default_page` et `additionals` présentes dans l'exemple livré ne sont lues nulle part dans le code.

## Ajout en masse

Une valeur par ligne, qui sert à la fois d'`idno`, de valeur et de libellé. L'**indentation par tabulations** donne la hiérarchie : une ligne précédée d'une tabulation de plus que la précédente devient son enfant. Une valeur dont l'`idno` existe déjà dans la liste n'est pas recréée : elle est réactivée et, le cas échéant, rattachée au parent indiqué.

## Fonctionnement technique

- **Hook utilisé :** `hookRenderMenuBar` (une entrée par page déclarée).
- **Contrôleur :** `EditorController` — actions `Thesaurus` (affichage d'une page), `Fetch` (chargement progressif des valeurs), `AddItems` (ajout en masse).
- L'arbre affiche les libellés de la locale d'identifiant `2`, fixée dans la requête du contrôleur.
- Le contrôleur contient aussi des actions `Export` et `Pdf` héritées d'une version antérieure (gabarit `printTemplate`, rendu par `phantomjs`). Elles ne sont plus maintenues.

## Permissions

Le plugin déclare l'action de rôle `can_use_simplelist_plugin`, mais **ne la contrôle pas** à ce jour : les entrées de menu sont visibles de tout utilisateur connecté.

## Licence

GNU GPL v3 — voir [LICENSE](LICENSE).
