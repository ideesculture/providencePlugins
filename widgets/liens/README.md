# liens et presentsSurSite — une facette de parcours sur le tableau de bord

Deux widgets jumeaux, écrits en 2023 pour une même instance. Chacun affiche sur le tableau de bord de Providence
les valeurs d'**une facette du parcours des objets** ; cliquer sur une valeur ouvre le parcours filtré.

| Widget | Titre affiché | Facette appelée |
|---|---|---|
| `liens` | Objets et archives | `objets_archives_facet` |
| `presentsSurSite` | Présents sur site | `est_present_sur_site_facet` |

Ils ne diffèrent que par le titre, le fichier de configuration et le code de la facette.

## Installation

```bash
cp -r widgets/liens widgets/presentsSurSite /chemin/vers/providence/app/widgets/
```

Puis « Ajouter un widget » sur le tableau de bord. Chaque widget porte la clé `enabled` dans son fichier `conf/`.

## À savoir avant de les poser ailleurs

- **La facette doit exister** dans le `browse.conf` de l'instance, sous le même code. Ces deux codes sont ceux de
  l'instance d'origine : ailleurs, on copie le widget et on change le code dans `views/main_html.php`.
- **Le widget vide le parcours en cours.** À chaque affichage du tableau de bord, il appelle
  `find/BrowseObjects/clearCriteria` avant de demander la facette : un utilisateur qui avait un parcours d'objets
  ouvert le retrouve remis à zéro.
- Seule retouche par rapport aux fichiers d'origine : l'adresse de l'instance, écrite en toutes lettres dans les
  deux vues, est remplacée par `__CA_URL_ROOT__`. Le reste est repris tel quel, y compris la clé de réglages
  restée au nom de `linksWidget`.
