# Widgets

Widgets de tableau de bord livrés avec les plugins de ce dépôt. CollectiveAccess les cherche dans
`app/widgets/`, pas dans `app/plugins/` : chaque dossier s'installe par un lien symbolique.

```bash
ln -s <chemin>/providencePlugins/Widgets/trackingViews <providence>/app/widgets/trackingViews
```

| Widget | Plugin requis | Ce qu'il montre |
| --- | --- | --- |
| `trackingViews` (« Suivi de régie ») | `trackingViews`, activé ; droit `can_use_tracking_views` | Le compteur de chaque vue de suivi, les lignes en retard, un lien vers chaque liste |
| `exploration` (« Exploration visuelle ») | `exploration`, activé ; droit `can_use_exploration` | Le plan des salles coloré selon leur occupation ; un clic montre les objets d'une salle et ceux à surveiller |
| `occupation` (« Réserves saturées ») | `occupation`, activé ; droit `can_view_occupation` | Les emplacements les plus remplis, avec leur taux d'occupation |
| `randomMediaObject` (« Un objet au hasard ») | aucun | Un objet ayant un média, tiré à parts égales parmi ceux que l'utilisateur peut lire. Remplace le widget natif `randomObject`, dont le tirage tombe presque toujours dans le vide quand les objets avec média ont de petits identifiants. Pour retirer le widget natif sans toucher au cœur : un fichier `app/conf/local/randomObjectWidget.conf` contenant `enabled = 0` |

L'utilisateur l'ajoute à son tableau de bord par « Modifier le tableau de bord ».
