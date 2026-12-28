# TopEditorPreview

Un résumé de la fiche, affiché en haut de son éditeur, quel que soit l'écran ouvert : pour chaque table
nommée dans la configuration, une liste « libellé = gabarit d'affichage » est évaluée sur la fiche en cours.

![Exemple](doc/example.png)

## Installation

Copier le dossier dans `app/plugins/` de Providence. Le plugin est livré **désactivé** : l'activer dans
`conf/local/TopEditorPreview.conf` (non versionné), qui remplace `conf/TopEditorPreview.conf` clé par clé.

## Configuration

```
enabled = 1

ca_objects = {
	"Numéro d'inventaire" = "^ca_objects.idno",
	"Auteur(s)" = "<unit relativeTo='ca_entities' restrictToRelationshipTypes='auteur' delimiter=' ; '>^ca_entities.preferred_labels</unit>",
	"Datation" = "^ca_objects.objectProductionDate"
}
```

| Clé | Défaut | Effet |
|---|---|---|
| `enabled` | `0` | Active le plugin |
| `<table>` (`ca_objects`, `ca_entities`…) | | Lignes du résumé pour les fiches de cette table : libellé = gabarit d'affichage |
| `show_empty_values` | `1` | Une ligne sans valeur pour la fiche est affichée quand même (libellé seul) ; `0` la retire |
| `display_in_summary` | `0` | Affiche aussi le résumé sur l'écran Résumé de l'éditeur |
| `display_in_log` | `0` | Affiche aussi le résumé sur l'écran d'historique |

Une valeur est affichée comme du texte, sur une ligne ; trop longue, elle est coupée et se lit en entier au survol.
Une ligne laissée en blanc s'écrit `"&nbsp;" = ""`.

`conf/local/TopEditorPreview.conf` ne redit que ce qui change : une clé simple absente du fichier local garde
la valeur livrée ; le bloc d'une table écrit localement remplace celui du fichier livré en entier (l'ordre
des lignes est celui de l'affichage). Le plugin étant livré désactivé, le fichier local porte `enabled = 1`.

Le plugin ne déclare aucun droit : le résumé se montre à qui peut ouvrir la fiche.

## Fonctionnement

`hookAppendToEditorInspector` : le résumé est produit avec la colonne de gauche de l'éditeur, puis placé par
la page en tête du formulaire. Ce que d'autres plugins ajoutent à cette colonne est conservé.

Origine : dépôt `ideesculture/TopEditorPreview` (décembre 2024), repris ici en décembre 2026. À la reprise :
retrait de fonctions recopiées d'un autre plugin (menu, widgets, droits) qui n'avaient pas leur place ici,
réglage `display_in_log` rendu effectif, valeurs échappées, configuration locale lue clé par clé.
