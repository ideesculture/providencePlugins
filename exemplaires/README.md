# exemplaires

<img src="../documentation/icons/exemplaires.png" alt="" height="120" align="right" />

Plugin Providence **bibliothèque et périodiques** : depuis la notice d'un ouvrage ou d'un périodique, il crée en un clic la fiche enfant de l'exemplaire physique ou de l'état des collections.

> ⚠️ **Plugin spécifique à un client.** Les `type_id` des fiches créées (`750` pour l'exemplaire, `34764` pour l'état des collections) sont **en dur dans le code** et correspondent au modèle de l'instance qui a vu naître le plugin. Les ajuster avant tout déploiement ailleurs. La couverture de livre qu'il affichait a été extraite sous forme générique : [bookCovers](../bookCovers/).

## Fonctionnalités

Dans l'inspecteur de l'éditeur d'objet, selon le type de la fiche :

- types listés dans `TypesNoticesAvecExemplaires` (par exemple `book`, `bibliotheques`) : un bouton **« Ajouter un exemplaire »** qui crée un objet enfant de type `750`. Si la notice n'a pas encore de représentation, le plugin affiche la couverture **OpenLibrary** correspondant à l'ISBN (`idno`). Il interroge aussi Google Books, mais sans rien en afficher : l'affectation de la vignette est commentée dans le code. [bookCovers](../bookCovers/) corrige ce défaut ;
- types listés dans `TypesNoticesAvecEtatDesCollections` (par exemple `serial`) : un bouton **« Ajouter un état des collections »** qui crée un objet enfant de type `34764` ;
- sur une fiche *État des collections* : un bouton qui ouvre un panneau CKEditor 4 pour en éditer le contenu (route `/exemplaires/EtatDesCollections/Index/id/<id>`).

## Installation

Déposer le dossier dans `app/plugins/` de Providence, de préférence par lien symbolique depuis ce dépôt, puis adapter la configuration et les `type_id` du code au modèle de l'instance.

## Configuration (`conf/exemplaires.conf`, ou `conf/local/exemplaires.conf` qui prime)

| Clé | Rôle |
|---|---|
| `enabled` | `1` pour activer (défaut) |
| `TypesNoticesAvecExemplaires` | type codes `ca_objects` qui reçoivent le bouton « Ajouter un exemplaire » |
| `TypesNoticesAvecEtatDesCollections` | type codes qui reçoivent le bouton « Ajouter un état des collections » |

## Fonctionnement technique

- **Hook utilisé :** `hookAppendToEditorInspector`.
- **Contrôleurs :** `EtatDesCollectionsController` (édition de l'état des collections) et `ExternalController`, qui redirige vers des adresses externes lues dans les clés `ExternalURLInventaire` et `ExternalURLDepot`. Ces clés ne figurent pas dans la configuration livrée et ce contrôleur exige l'action `can_use_recolementsmf_plugin`, déclarée par un autre plugin : c'est un reliquat de l'instance d'origine.
- Les requêtes de couverture partent du **navigateur de l'utilisateur** : OpenLibrary et Google voient son adresse IP et l'ISBN consulté.

## Permissions

Aucune action de rôle propre.

## Licence

GNU GPL v3 — voir [../LICENSE](../LICENSE).
