# SimpleSudoc

<img src="../documentation/icons/abes.svg" alt="ABES" height="60" align="right" />

Plugin Providence d'import de notices depuis le **SUDOC** (catalogue de l'enseignement supérieur français, ABES). Récupère les notices UNIMARC via l'API SRU publique de l'ABES (par PPN, ISBN, ISSN ou recherche texte) et crée les `ca_objects` correspondants — livre ou revue selon la notice.

Conçu comme un complément à [SimpleGallica](../SimpleGallica/) : Gallica fournit les documents numérisés, le SUDOC fournit les notices catalographiques (notamment pour les **revues / périodiques** dont les fac-similés ne sont pas en ligne).

## Installation

Copier le dossier dans `app/plugins/` de Providence :

```bash
cp -r SimpleSudoc /chemin/vers/providence/app/plugins/
```

Aucune dépendance système (PHP standard + cURL).

## Utilisation

Une entrée **SUDOC** apparaît dans le menu **Import** du back-office. Deux modes :

La clé `menu = 0` masque cette entrée, là où le SUDOC est interrogé par l'import SRU de SimpleZ3950 (qui le compte parmi ses catalogues) ; l'écran reste accessible par son adresse.

- **Par identifiant** — coller un ou plusieurs PPN, ISBN ou ISSN (séparés par des virgules, espaces ou sauts de ligne). Le type est détecté automatiquement par format :
  - 8 caractères (ex. `0294-1767`) → **ISSN** → CQL `isn=...`
  - 10 ou 13 chiffres (ex. `978-2-13-051234-5`) → **ISBN** → CQL `isb=...`
  - 5-9 chiffres (ex. `008637253`) → **PPN** → CQL `ppn=...`
- **Recherche textuelle** — interroge les index `mti` (mots du titre) et `aut` (auteur) en disjonction.

Pour chaque notice retenue à l'import :
1. Création d'un `ca_objects` avec `idno = PPN`, label = titre UNIMARC 200$a (+ 200$e éventuel). Le type vient du niveau bibliographique de la notice (`type_mapping` : monographie → `book`, publication en série → `serial`), sinon de `default_type`.
2. Copie des champs de la notice vers les champs de la base désignés par `field_mapping`. Un champ sans cible n'est pas repris ; une cible absente de la base ou une valeur refusée (une date illisible, par exemple) est signalée au compte rendu sans empêcher la création de la fiche.

Les notices déjà présentes (PPN identique dans `ca_objects.idno`) sont signalées et désactivées dans la liste de résultats.

## Pourquoi UNIMARC plutôt que Dublin Core ?

L'API SRU SUDOC peut renvoyer plusieurs schémas : `dc`, `unimarc`, `pica`, `marc21`, etc. Le schéma `dc` ne contient **pas** le PPN dans `dc:identifier`, ce qui rend impossible l'identification fiable d'une notice (et donc la dédup). Le schéma `unimarc` fournit le PPN dans le `controlfield 001`. Le contrôleur fait donc tout son parsing en UNIMARC et projette les champs nécessaires sur une structure DC-like cohérente avec SimpleGallica.

## Configuration

Le plugin est **désactivé par défaut**. Pour l'activer et le régler, copier `conf/SimpleSudoc.conf` vers `conf/local/SimpleSudoc.conf` (non versionné) : ce fichier remplace alors celui du dépôt.

| Clé                | Défaut        | Effet                                                              |
|--------------------|---------------|--------------------------------------------------------------------|
| `enabled`          | `0`           | Active le plugin                                                   |
| `locale`           | `fr_FR`       | Langue des fiches créées, par code (`locale_id`, numérique, reste lu) |
| `max_results`      | `20`          | Nombre max de notices ramenées par la recherche SRU texte          |
| `default_type`     | `book`        | Code du type créé quand le niveau bibliographique n'est pas reconnu |
| `type_mapping`     | `m`, `s`      | Niveau bibliographique UNIMARC → code de type                      |
| `field_mapping`    | (voir conf)   | Champ de la notice → code du champ de la base                      |
| `rate_limit_delay` | `2`           | Secondes entre deux requêtes consécutives au SUDOC (min 1)         |
| `user_agent`       | (interne)     | UA envoyé à l'ABES                                                 |

## Champs de la notice

| Champ UNIMARC                       | Champ de la notice (`field_mapping`) | Cible livrée (profil Musées de France) |
|-------------------------------------|--------------------------------------|----------------------------------------|
| `controlfield 001`                  | PPN                                  | `ca_objects.idno` (toujours)           |
| `200$a` (+ `200$e` sous-titre)      | titre                                | libellé préféré (toujours)             |
| `010$a`                             | `isbn`                               | `isbn`                                 |
| `011$a`                             | `issn`                               | —                                      |
| `700/701/702/710/711/712 $a + $b`   | `creator`                            | —                                      |
| `210$a + $c` (ou `214`)             | `publisher`                          | `editeur_isbd`                         |
| `210$d` (ou `214$d`)                | `date`                               | `objectProductionDate`                 |
| `330$a` + `300$a`                   | `description`                        | `description`                          |
| `606/607/610/600/601/602 $a`        | `subject`                            | `tags`                                 |
| `035$a`                             | `source`                             | —                                      |
| `856$u` (sinon `https://www.sudoc.fr/<ppn>`) | `url`                       | —                                      |

Les auteurs ne sont pas repris par défaut : le profil Musées de France les porte par des relations vers les entités, que ce plugin ne crée pas.

Ancienne correspondance, codée en dur avant décembre 2026 (à reporter dans `conf/local/` des instances qui s'en servaient) : `creator = auteurs`, `date = date`, `description = description`, `publisher = editeurs`, `source = source`, `subject = motscles`, `url = url_entry`, avec `default_type = revue` et `locale_id = 7`.

## Permissions

Action de rôle : `can_use_simple_sudoc_plugin`. À accorder via *Manage → Access control → Roles*. Vérifiée dans le menu (l'entrée n'apparaît pas sans la permission) et dans le contrôleur (recherche et import refusés sans elle).

## Hooks utilisés

`hookRenderMenuBar` — ajoute l'entrée "SUDOC" au menu **Import**.

## Notes

- Le SUDOC est un réseau documentaire piloté par l'**ABES** (Agence bibliographique de l'enseignement supérieur). Le logo ABES utilisé dans cette documentation provient de la page officielle [Logo et ressources graphiques](https://abes.fr/l-abes/abes-pratique/logo-ressources-graphiques/).
- L'API SRU de l'ABES (`https://www.sudoc.abes.fr/cbs/sru`) est libre d'accès, sans authentification.
- Pour les utilisateurs venant d'une recherche dans Sudoc.fr, le **PPN** est l'URL canonique : `https://www.sudoc.fr/<ppn>`.
- Le SUDOC ne fournit pas d'images / fac-similés ; ce plugin crée donc une fiche biblio sans représentation. Pour récupérer un PDF d'archive scientifique lié, consulter HAL/theses.fr séparément.

## Licence

GNU GPL v3 — voir [../LICENSE](../LICENSE).
