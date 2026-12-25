# dashboardColumns

Une **troisième colonne de widgets** (ou plus) sur le tableau de bord.

Le tableau de bord de CollectiveAccess sait enregistrer un nombre quelconque de colonnes, mais il n'en affiche et n'en réordonne que deux. Ce plugin enregistre l'ordre des widgets de toutes les colonnes après un glisser-déposer.

## Dépendance

Les colonnes sont dessinées par la vue du tableau de bord du thème `ideesculture` du fork idc (`themes/ideesculture/views/dashboard/dashboard_html.php`). Sans cette vue, le plugin n'a pas d'effet visible.

Plugin désactivé, la vue revient aux deux colonnes d'origine : les widgets rangés dans une colonne supplémentaire sont affichés à la suite de la deuxième.

## Affichage

- Écran large (1 600 px et plus) : les colonnes sont côte à côte.
- En dessous : deux colonnes, la troisième passe sous la plus courte des deux.
- Si la dernière colonne est vide, elle n'est affichée qu'en mode « Modifier le tableau de bord », pour y déposer un widget.

## Disposition par défaut

`dashboard_default_layout` (dans `app.conf`) accepte une clé par colonne : `1`, `2`, `3`…

## Configuration

`conf/dashboardColumns.conf`, surchargé clé par clé par `conf/local/dashboardColumns.conf` :

| Clé | Rôle |
|---|---|
| `enabled` | `1` pour activer (défaut `0`) |
| `columns` | nombre de colonnes, de 2 à 6 (défaut `3`) |
