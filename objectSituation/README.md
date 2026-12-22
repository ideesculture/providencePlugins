# objectSituation

Chaque objet porte sa **situation courante** (en réserve, exposé, en prêt, en restauration, en transit),
calculée à partir de l'historique de l'objet de CollectiveAccess. La valeur est stockée sur l'objet : la
recherche, les facettes, les ensembles et les affichages l'utilisent sans développement.

## Ce que fait le plugin

- Il lit l'historique de l'objet selon une règle d'historique (`history_tracking_policies` de `app.conf`).
- Il parcourt cet historique du plus récent au plus ancien, sans les entrées à venir, et retient la
  première entrée qui correspond à une règle de sa configuration et qui n'est pas terminée.
- Il tient compte des dates portées par la relation entre l'objet et la fiche : un objet revenu d'un prêt
  avant les autres (`relation_end`) n'est plus « en prêt », et son retour prévu propre (`relation_return`)
  prime sur la date de fin du prêt.
- Il écrit sur l'objet la situation, le dossier dont elle vient et, s'il existe, le retour prévu.
- Il ne modifie l'objet que si une de ces trois valeurs a changé.

La situation est recalculée :

- à l'enregistrement d'un objet ;
- à l'enregistrement d'une fiche dont dépend l'historique (exposition, intervention, transport, prêt,
  mouvement, emplacement), pour les objets qui y sont liés, jusqu'à `max_objects_on_save` objets ;
- par la tâche périodique, par tranches de `objects_per_periodic_run` objets : c'est elle qui rattrape
  les situations qui changent avec le temps seul, comme une exposition qui se termine ;
- à la demande, par l'action `objectSituation/Situation/Recompute` (POST, droit
  `can_recompute_object_situations`), qui traite une tranche et renvoie où reprendre.

## Ce qu'il ne fait pas

- Il ne crée ni les éléments de métadonnées ni la liste des situations : ils font partie du profil.
- Une relation ajoutée sans enregistrer la fiche (par une API ou par le tableau de relations) n'est
  prise en compte qu'au prochain enregistrement ou au passage de la tâche périodique.
- Les champs sont modifiables à la main dans l'éditeur ; le recalcul suivant écrase la saisie.

## Installation

1. Créer sur `ca_objects` les éléments nommés dans la configuration : une liste pour la situation
   (codes des valeurs repris dans les règles), un texte pour le dossier, une date pour le retour.
2. Définir la règle d'historique dans `app.conf` (voir l'exemple ci-dessous).
3. Copier `conf/objectSituation.conf` vers `conf/local/objectSituation.conf`, mettre `enabled = 1`
   et adapter les règles aux types de l'installation.
4. Vider les caches, puis lancer un premier calcul par l'action `Recompute`.

Aucun identifiant de type, de liste ou d'élément n'est écrit dans le code : tout passe par les codes
de la configuration.

## Exemple de règle d'historique

```
history_tracking_policies = {
	defaults = { ca_objects = parcours },
	policies = {
		parcours = {
			name = _(Parcours de l'objet),
			table = ca_objects,
			mode = workflow,
			elements = {
				ca_storage_locations = {
					__default__ = {
						date = ca_objects_x_storage_locations.effective_date,
						restrictToRelationshipTypes = [related],
						template = "<l>^ca_storage_locations.hierarchy.preferred_labels.name%delimiter=_➜_</l>",
						color = 607D8B
					}
				},
				ca_occurrences = {
					exposition = {
						date = ca_occurrences.expo_dates_ouverture,
						template = "Exposition <l>^ca_occurrences.preferred_labels.name</l>",
						color = 2E7D32
					}
				}
			}
		}
	}
}
```

Sans `restrictToRelationshipTypes`, les emplacements n'apparaissent pas dans l'historique.

## Piège connu

`checkStatus()` est appelé pendant le chargement des plugins : il ne doit pas toucher aux modèles
(`ca_objects`, `ca_metadata_elements`…), sous peine de boucle sans fin au démarrage de l'application.
