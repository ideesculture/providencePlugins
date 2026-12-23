# Widgets

Widgets de tableau de bord livrés avec les plugins de ce dépôt. CollectiveAccess les cherche dans
`app/widgets/`, pas dans `app/plugins/` : chaque dossier s'installe par un lien symbolique.

```bash
ln -s <chemin>/providencePlugins/Widgets/trackingViews <providence>/app/widgets/trackingViews
```

| Widget | Plugin requis | Ce qu'il montre |
| --- | --- | --- |
| `trackingViews` (« Suivi de régie ») | `trackingViews`, activé ; droit `can_use_tracking_views` | Le compteur de chaque vue de suivi, les lignes en retard, un lien vers chaque liste |

L'utilisateur l'ajoute à son tableau de bord par « Modifier le tableau de bord ».
