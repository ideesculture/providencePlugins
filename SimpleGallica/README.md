# SimpleGallica

<img src="../documentation/icons/gallica.svg" alt="" width="220" align="right" />

Plugin Providence d'import de notices depuis **Gallica** (BnF). Récupère les métadonnées Dublin Core via l'API Gallica (SRU pour la recherche, OAIRecord pour un ARK direct), crée le `ca_objects` correspondant et y attache l'image haute résolution comme représentation primaire.

Les fiches créées prennent l'**ARK comme `idno`** (ex. `ark:/12148/bpt6kxxxxxx`).

## Installation

Copier le dossier dans `app/plugins/` de Providence :

```bash
cp -r SimpleGallica /chemin/vers/providence/app/plugins/
```

Aucune dépendance système particulière (PHP standard + cURL).

## Utilisation

Une entrée **Gallica** apparaît dans le menu **Import** du back-office. Deux modes :

- **Par ARK** — coller un ou plusieurs ARK (`ark:/12148/...`) ou URL `gallica.bnf.fr/...`. Pour chaque ARK, le plugin appelle l'API `OAIRecord` et présente la notice DC à valider.
- **Recherche textuelle (SRU)** — recherche plein-texte via l'API SRU de Gallica (`gallica all "..."`). Présente jusqu'à `max_results` notices.

L'utilisateur coche les notices à importer, puis valide. Pour chaque notice retenue :
1. Création d'un `ca_objects` avec `idno = ARK`, type déduit de `dc:type` (voir `type_mapping`), label = `dc:title`.
2. Copie des autres champs DC vers les champs de la base désignés par `field_mapping`. Un champ sans cible n'est pas repris ; une cible absente de la base ou une valeur refusée est signalée au compte rendu sans empêcher la création de la fiche.
3. Si `download_image = 1`, téléchargement de `https://gallica.bnf.fr/{ark}/f1.highres` et attachement comme représentation primaire (avec dédup MD5).

Les notices déjà présentes (ARK identique dans `ca_objects.idno`) sont signalées et désactivées dans la liste de résultats.

## Configuration

Le plugin est **désactivé par défaut**. Pour l'activer et le régler, copier `conf/SimpleGallica.conf` vers `conf/local/SimpleGallica.conf` (non versionné) : ce fichier remplace alors celui du dépôt.

| Clé                | Défaut         | Effet                                                                  |
|--------------------|----------------|------------------------------------------------------------------------|
| `enabled`          | `0`            | Active le plugin                                                       |
| `locale`           | `fr_FR`        | Langue des fiches créées, par code (`locale_id`, numérique, reste lu)  |
| `max_results`      | `20`           | Nombre max de notices ramenées par la recherche SRU                    |
| `default_type`     | `acq_other`    | Code du type créé si `dc:type` n'est pas reconnu                       |
| `type_mapping`     | (voir conf)    | Mots-clés `dc:type` → code de type (test par sous-chaîne)              |
| `field_mapping`    | (voir conf)    | Champ Dublin Core → code du champ de la base                           |
| `download_image`   | `1`            | Télécharger automatiquement `/f1.highres` à l'import                   |
| `rate_limit_delay` | `5`            | Secondes entre deux requêtes Gallica (min 3)                           |
| `user_agent`       | UA navigateur  | UA envoyé à Gallica                                                    |

## Champs de la notice

| Champ DC          | Champ de la notice (`field_mapping`) | Cible livrée (profil Musées de France) |
|-------------------|--------------------------------------|----------------------------------------|
| `dc:title`        | titre                                | libellé préféré (toujours)             |
| `dc:identifier`   | ARK                                  | `ca_objects.idno` (toujours)           |
| `dc:creator`      | `creator`                            | —                                      |
| `dc:date`         | `date`                               | `objectProductionDate`                 |
| `dc:description`  | `description`                        | `description`                          |
| `dc:publisher`    | `publisher`                          | `editeur_isbd`                         |
| `dc:source`       | `source`                             | —                                      |
| `dc:rights`       | `rights`                             | `copyright_notice`                     |
| `dc:subject`      | `subject`                            | `tags`                                 |
| URL Gallica       | `url`                                | —                                      |
| `dc:relation`     | `relation`                           | —                                      |

Ancienne correspondance, codée en dur avant décembre 2026 (à reporter dans `conf/local/` des instances qui s'en servaient) : `creator = auteurs`, `date = date`, `description = description`, `publisher = editeurs`, `source = source`, `rights = droits`, `subject = motscles`, `url = url_entry`, `relation = objets_lies`, avec `default_type = iconographie`, les types `ouvrage`, `revue` et `iconographie`, et `locale_id = 7`.

## Permissions

Action de rôle : `can_use_simple_gallica_plugin`. À accorder via *Manage → Access control → Roles* aux utilisateurs autorisés. Vérifiée dans le menu (l'entrée n'apparaît pas sans la permission) et dans le contrôleur (recherche et import refusés sans elle).

## Hooks utilisés

`hookRenderMenuBar` — ajoute l'entrée "Gallica" au menu **Import**.

## Notes

- Gallica rate-limite agressivement les requêtes anonymes (TLS reset). Le plugin temporise `rate_limit_delay` secondes entre chaque image téléchargée. Si vous importez en lot et obtenez des erreurs `operation failed`, augmentez ce délai.
- Le User-Agent doit ressembler à un navigateur sinon `/f1.highres` renvoie 403.
- `dc:language` n'est pas importé.
- Constat du 26/12/2026 : depuis un serveur, Gallica peut répondre par une page de vérification anti-robot (HTTP 403) au lieu des notices. Le plugin affiche alors « Erreur lors de la communication avec Gallica » ; il n'y a pas de réglage du plugin pour passer outre.
- En complément du plugin, le script CLI `import_gallica_image.php` (à la racine de `providence/`) permet de rattraper les images en lot pour des fiches déjà saisies à la main.

## Logo

Logo Gallica utilisé avec la permission de la BnF — voir les [conditions d'utilisation de la marque Gallica](https://www.bnf.fr/fr/conditions-dutilisation-de-la-marque-gallica). Source : [Fichier:Gallica_logo.svg](https://fr.wikipedia.org/wiki/Fichier:Gallica_logo.svg), auteurs Mgioux et Sette-quattro.

## Licence

GNU GPL v3 — voir [../LICENSE](../LICENSE).
