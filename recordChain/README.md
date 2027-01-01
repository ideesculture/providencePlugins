# recordChain

Depuis une fiche, un bouton crée les fiches suivantes du processus, déjà liées et préremplies.
Cas de référence : depuis un prêt ou une exposition, créer les constats d'état de départ de toutes
les œuvres, **un constat par objet**.

## Ce que fait le plugin

- Il ajoute, dans l'inspecteur d'une fiche, un bouton par enchaînement déclaré pour son type, avec le
  nombre de fiches qu'un clic créerait.
- Un clic crée les fiches manquantes : une par objet lié à la fiche d'origine (ou une seule pour tous
  les objets), chacune reliée à son objet et à la fiche d'origine, avec un titre, un numéro attribué
  par la numérotation du type, et des valeurs de départ.
- **Le bouton se rejoue sans doublon.** Si des objets sont ajoutés ensuite, un nouveau clic ne crée
  que les fiches qui manquent. Une fiche déjà créée pour le même objet, la même origine et les mêmes
  valeurs distinctives (`unique_on`) n'est jamais recréée.
- **Des champs sont recopiés** à la création, depuis la fiche d'origine (`copy_from_origin`) et depuis
  l'objet (`copy_from_object`) : le lieu de l'exposition dans le constat, par exemple. Les valeurs vides
  sont ignorées ; les conteneurs ne sont pas recopiés.
- Le droit `can_use_record_chains` est nécessaire, ainsi que le droit de modifier la fiche d'origine.

Tout est déclaré dans la configuration : depuis quel type, vers quel type, par quelles relations,
avec quelles valeurs. Aucun type, relation ou liste n'est écrit dans le code.

## Ce qu'il ne fait pas (encore)

- Pas d'écran de saisie adapté à la tablette, ni de saisie en lot : les fiches créées se complètent
  dans l'éditeur habituel.
- La création en série passe par les modèles, pas par l'éditeur : seuls les crochets appelés par les
  modèles se déclenchent (création, mise à jour, ajout de lien). C'est par eux que le plugin
  `stateMachine` inscrit les fiches créées dans sa file de recalcul.

## Installation

1. Copier `conf/recordChain.conf` vers `conf/local/recordChain.conf`, mettre `enabled = 1` et adapter
   les enchaînements aux types et aux relations de l'installation.
2. Vider les caches.

## Pièges connus

- `checkStatus()` ne doit appeler aucun modèle : il est exécuté pendant le chargement des plugins.
- Créer plusieurs fiches à la suite demande une instance neuve du modèle pour chacune
  (`Datamodel::getInstance($table, false)`) : l'instance partagée garde l'état de la fiche précédente,
  et une fiche sur deux perd alors ses valeurs.
