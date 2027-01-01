# SimpleZ3950

<img src="../documentation/icons/simplez3950.png" alt="" height="120" align="right" />

Plugin Providence permettant la recherche et l'import de notices bibliographiques via le protocole **Z39.50** (catalogues publics : BnF, SUDOC, KBR, etc.). L'import s'appuie sur un **mapping MARC déclaré directement dans le fichier de configuration** — plus besoin de charger un mapping XLSX externe en base (un mode legacy reste disponible).

## Installation

Copier le dossier dans `app/plugins/` de Providence :

```bash
cp -r SimpleZ3950 /chemin/vers/providence/app/plugins/
```

### Dépendances système

L'extension PHP **yaz** doit être installée et activée. Sur Debian/Ubuntu :

```bash
sudo apt install php-yaz
sudo systemctl restart apache2     # ou php-fpm selon le setup
```

Quand la distribution ne fournit pas ce paquet (Debian 13 avec PHP 8.4, constat du 26/12/2026), l'extension se compile par PECL :

```bash
sudo apt install libyaz-dev php8.4-dev
sudo pecl install yaz
echo "extension=yaz.so" | sudo tee /etc/php/8.4/mods-available/yaz.ini
sudo phpenmod -v 8.4 yaz && sudo systemctl reload php8.4-fpm
```

Le plugin affiche un message d'erreur explicite si `yaz_connect()` n'est pas disponible.

## Configuration

Le fichier `conf/SimpleZ3950.conf` regroupe trois choses : flags globaux, mapping MARC → modèle CA, liste des serveurs.

### Configuration locale

`conf/local/SimpleZ3950.conf` (non versionné) est lu **par-dessus** le fichier livré : il ne tient que ce qui diffère.

| Clé du fichier local | Effet |
|---|---|
| clé simple (`default_type`, `access`…) | remplace celle du fichier livré |
| `servers`, `sru_servers` | fusion serveur par serveur, puis clé par clé : `servers = { bnf_titre = { preview = "…" } }` ne change que l'aperçu de ce serveur ; un serveur nouveau s'ajoute ; `enabled = 0` dans un serveur le masque |
| `mappings` | fusion format par format : un format écrit localement (`unimarc`, `marc21`, `unimarc_authority`, `marc21_authority`) remplace en entier celui du fichier livré |
| tout autre bloc ou liste | remplace celui du fichier livré |

Une installation qui avait recopié tout le fichier dans `conf/local` continue de fonctionner telle quelle.

### Flags globaux

| Clé               | Défaut | Effet                                                                 |
|-------------------|--------|-----------------------------------------------------------------------|
| `enabled`         | `1`    | Active le plugin                                                      |
| `import_disabled` | `0`    | Si `1`, neutralise l'action *Import* (recherche seule)                |
| `locale_id`       | (auto) | Locale d'import (à défaut : locale de catalogage par défaut)          |
| `default_type`    | `object` | Type `ca_objects` créé à l'import (peut être un `idno` de type)     |
| `default_entity_type` | `ind` | Type `ca_entities` créé pour une notice d'autorité dont la zone de point d'accès ne dit rien (voir `authority_types`) |
| `person_displayname` | (vide) | `surname_first` : une personne créée comme entité liée s'affiche « Nom, Prénom », et non « Prénom Nom ». À écrire dans une base qui suit cet usage |
| `scan_books_enabled` | `0` | `1` ajoute au menu *Importer* un lien vers l'application scan-books. Éteint par défaut : voir *Lien vers scan-books* |
| `scan_books_url` | (vide) | Adresse de l'application : chemin sur le même serveur (`/scan-books/`) ou adresse complète en `http` ou `https` |
| `scan_books_label` | `Scanner un livre (code-barres)` | Libellé de l'entrée de menu |
| `access`          | `auto` | Qui peut utiliser le plugin : voir *Permissions*                       |
| `batch_max_lines` | `50`   | Nombre de lignes traitées par un import par lot                        |
| `legacy_mapping`, `legacy_entity_mapping` | `z3950_import_marc`, `z3950_import_marc_entite` | Noms des correspondances en base de la voie historique |

### Mapping MARC → ca_objects / ca_entities

Le bloc `mappings` déclare la correspondance entre les champs MARC de la notice reçue et les attributs (ou entités liées) de votre modèle CA. Il est organisé par format de notice :

```
mappings = {
    unimarc = {
        "001"   = "ca_objects.idno",
        "200a"  = "ca_objects.preferred_labels",
        "200e"  = "ca_objects.preferred_labels:append",
        "210c"  = "ca_objects.editeur",
        "210d"  = "ca_objects.date",
        "330a"  = "ca_objects.description",
        "606a"  = "ca_objects.motscles",
        "700ab" = "ca_entities[ind]%relation:author",
        "710ab" = "ca_entities[org]%relation:author"
    },
    marc21 = {
        "245a" = "ca_objects.preferred_labels"
    }
}
```

#### Syntaxe source

| Forme    | Signification                                                           |
|----------|-------------------------------------------------------------------------|
| `001`    | Controlfield 001 (par convention l'identifiant de notice)              |
| `200a`   | Datafield 200, sous-champ `a`                                           |
| `200ae`  | Datafield 200, sous-champs `a` et `e` concaténés avec un espace         |
| `700ab`  | Datafield 700, sous-champs `a` et `b` concaténés (ex. surname + forename) |

Si plusieurs occurrences du même tag existent dans la notice (ex. plusieurs `700`), chacune est traitée comme une entrée distincte.

#### Syntaxe cible

| Forme                                  | Comportement                                                                |
|----------------------------------------|-----------------------------------------------------------------------------|
| `ca_objects.preferred_labels`          | Définit le label préféré (la 1ère valeur gagne)                             |
| `ca_objects.preferred_labels:append`   | Concatène à la valeur existante (séparateur : espace)                       |
| `ca_objects.idno`                      | Définit l'identifiant unique (overwrite l'idno auto-généré)                 |
| `ca_objects.<element_code>`            | Définit l'attribut. Plusieurs sources → cible : concat avec `; ` automatique |
| `ca_objects.<element_code>:append`     | Force la concat à un attribut existant (utile pour discriminer)             |
| `ca_entities[ind]%relation:<rel_code>` | Crée/réutilise une entité personne (type `ind`) liée par la relation        |
| `ca_entities[org]%relation:<rel_code>` | Crée/réutilise une entité collectivité (type `org`)                         |
| `ca_entities[org]%relation:<rel_code>%split` | Le sous-champ tient plusieurs noms (`Gallimard ; Seuil`) : une entité liée par nom, crochets retirés, `s.n.` ignoré |
| `ca_places[<type>]%relation:<rel_code>` | Crée/réutilise un lieu lié (avec `%split` : un lieu par nom)               |
| `ca_objects.<bloc>.<sous_champ>`       | Sous-élément d'un bloc (conteneur) ; `%<autre>:<valeur>` y pose une valeur fixe |
| `ca_objects.<element_code>:repeat`     | Champ répétable : chaque sous-champ lu devient une valeur à part (`"101abg"`) |
| `["cible 1", "cible 2"]`               | Une même source vers plusieurs cibles (`"010a" = ["ca_objects.isbn", "ca_objects.idno"]`) |

Une valeur vide ne crée rien : ni attribut, ni bloc, ni fiche liée (les valeurs fixes seules ne créent pas un bloc).

La clé `transforms` réécrit une valeur avant de la ranger, par expressions régulières, cible par cible :

```
transforms = {
    "ca_objects.isbn" = { "-" = "" },
    "ca_objects.date" = { "[[]" = "", "[]]" = "" }
}
```

Dans le fichier de configuration une barre oblique inverse ne se garde que doublée (`"\\d"`) ; `[0-9]` l'évite.
Les espaces en début et en fin de motif sont retirés à la lecture du fichier : `" .*$"` devient `".*$"` et vide la valeur. Écrire l'espace entre crochets : `"[ ].*$"`.
Les lieux créés vont sous la racine de la hiérarchie `place_hierarchy` (à défaut la première), avec le type de la règle ou `default_place_type`.

Pour les entités liées : si le sous-champ `$3` est présent dans le datafield (PPN d'autorité SUDOC typiquement), il est utilisé comme `idno` de l'entité (préfixé `ppn:`) et permet la dédup d'un import à l'autre. Sinon, une personne écrite « Nom, Prénom » dans la notice est cherchée par son nom et son prénom, quelle que soit la forme de son libellé affiché dans la base ; à défaut, et pour une collectivité, la dédup se fait sur le label préféré exact (`displayname`). Le type d'entité (`ind` / `org`) doit correspondre à un `idno` de la liste `entity_types` du profil. Le `rel_code` doit correspondre à un code de la liste `entity_object_relationship_types`.

#### Profil Musées de France

`conf/SimpleZ3950.museesDeFrance.conf` est une configuration complète pour ce profil : livre (`book`), zones UNIMARC 001 à 801 rangées dans les champs `bib_*` du profil (titre et mentions de responsabilité, édition, adresse, collation, collection, notes 3XX typées, classification, origine de la notice), personnes, collectivités et familles liées comme entités avec le type de relation tiré du code de fonction `$4` (`resp_auteur`, `resp_traducteur`…) et le rang de responsabilité (7x0, 7x1, 7x2) porté par la relation. La copier dans `conf/local/SimpleZ3950.conf`.

Une cible absente de la base, une valeur refusée (une date illisible, par exemple) ou un type de relation inconnu ne font pas échouer l'import : la fiche est créée et ce qui n'a pas été repris est listé au compte rendu.

### Notices d'autorité → fiches d'entités

Un serveur (Z39.50 ou SRU) déclaré avec `table = ca_entities` (ou `record_type = authority`) rend des notices d'autorité. L'écran de résultats le dit, et l'import crée alors des **entités**, pas des objets, par un jeu de correspondance distinct : `mappings.unimarc_authority` (ou `marc21_authority`), dont la cible principale est `ca_entities`.

```
mappings = {
    unimarc_authority = {
        "003"   = "ca_entities.idno",
        "200b"  = "ca_entities.preferred_labels.forename",
        "200a"  = "ca_entities.preferred_labels.surname",
        "200ba" = "ca_entities.preferred_labels.displayname",
        "210ab" = "ca_entities.preferred_labels.displayname",
        "103a"  = ["ca_entities.vitalDates.birth", "ca_entities.vitalDates.death"],
        "102a"  = "ca_entities.personNationality",
        "300a"  = "ca_entities.precision_entite"
    }
}
```

- Les trois parties du libellé (`forename`, `surname`, `displayname`) se donnent séparément ; sans `displayname`, il est composé du prénom et du nom.
- Le type de l'entité vient de la zone du point d'accès (UNIMARC : 200 personne `ind`, 210 collectivité `org`, 220 famille `fam` ; réglable par `authority_types`), à défaut `default_entity_type`.
- Une notice déjà importée (même `idno`) n'est pas importée une seconde fois.
- Les zones codées 1XX sont lues avec leurs espaces : la zone 103 `$a` (dates par position) se découpe par `transforms`, comme dans l'exemple du fichier livré.

Serveurs d'autorités livrés : « BnF (entités) » en Z39.50 (attribut 2016) et « BnF, notices d'autorité » en SRU. Sans correspondance `*_authority`, l'import des notices d'autorité prend la voie historique (ci-dessous) avec la correspondance en base `z3950_import_marc_entite`.

### Mapping legacy (caUtils)

Le choix se fait par genre et par format de notice. Si `mappings` ne tient pas de correspondance `unimarc`, le plugin retombe pour les notices bibliographiques UNIMARC sur l'ancien comportement : il appelle `caUtils import-data -m z3950_import_marc -f marc` et nécessite donc qu'un mapping XLSX nommé **`z3950_import_marc`** soit chargé en base au préalable. De même pour les notices d'autorité sans `unimarc_authority` : correspondance en base **`z3950_import_marc_entite`**. Si la correspondance attendue n'est pas en base, l'écran le dit au lieu de lancer la commande.

La voie historique ne vaut que pour l'UNIMARC : écrire `mappings.marc21` pour les catalogues SRU en MARC 21 laisse les notices UNIMARC à la correspondance chargée en base, et une notice MARC 21 sans `mappings.marc21` est refusée avec un message.

Le journal de l'import est écrit dans `app/log`. À y lire quand une notice n'arrive pas : une langue absente de la liste de la base (code `mul`, « multilingue », par exemple) fait abandonner toute la notice, sans message à l'écran. Ajouter la valeur à la liste, puis relancer l'import.

```bash
php support/bin/caUtils load-import-mappings -f votre_mapping.xlsx
```

Cette voie reste utile pour les déploiements pré-existants ou pour des modèles compliqués où un XLSX éprouvé existe déjà.

### Serveurs Z39.50

```
servers = {
    bnf = {
        label = "BnF",
        target = "ISBN",
        user = "Z3950",
        password = "Z3950_BNF",
        url = "z3950.bnf.fr:2211/TOUT-UTF8",
        attribute = "7",
        preview = "^200/f, <i>^200/a</i>, ^210/a, ^210/c, ^210/d"
    },
    ...
}
```

| Champ       | Effet                                                                 |
|-------------|-----------------------------------------------------------------------|
| `label`     | Nom affiché dans l'UI                                                 |
| `target`    | Libellé du champ recherché (ex. ISBN, mots du titre)                  |
| `user/pwd`  | Credentials Z39.50 (vides pour les serveurs publics anonymes)         |
| `url`       | URL Z39.50 au format `host:port/database`                             |
| `attribute` | Code attribut Z39.50 (4 = mots du titre, 7 = ISBN, etc.)              |
| `preview`   | Gabarit d'aperçu utilisant la syntaxe `^TAG/subfield` UNIMARC ; des parenthèses restées vides sont retirées (`(^010/a)`) |
| `table`     | `ca_entities` : le serveur rend des notices d'autorité                |
| `max_records` | Nombre de notices affichées (10 par défaut, 50 au plus)             |
| `enabled`   | `0` masque le serveur (utile dans `conf/local` pour retirer un serveur livré) |

Serveurs préconfigurés (publics) : BnF (ISBN, titre, entités), SUDOC, KBR et quatre catalogues européens.

KBR : au 31/12/2026, son serveur Z39.50 refuse tous les noms de base essayés, et la bibliothèque n'annonce pas de service SRU. Ses notices se trouvent dans UniCat, catalogue collectif belge, livré parmi les catalogues SRU.

## Utilisation

Une entrée **Z39.50** apparaît dans le menu **Import** du back-office. Recherche par ISBN ou mots du titre, prévisualisation des notices, import sélectif des notices cochées. Le résultat d'import liste pour chaque notice : la fiche `ca_objects` créée (avec lien direct vers son éditeur) et les entités liées créées ou réutilisées.

## Lien vers scan-books

scan-books est une application à part (lecture du code-barres d'un livre au téléphone, recherche dans les catalogues, import) : toutes les installations ne l'ont pas. Le plugin n'en montre donc rien par défaut. Là où elle est installée, deux lignes dans `conf/local/SimpleZ3950.conf` ajoutent une entrée au menu **Importer** :

```
scan_books_enabled = 1
scan_books_url = /scan-books/
```

L'entrée n'apparaît que si les deux réglages sont écrits et que l'adresse est un chemin du même serveur ou une adresse `http`/`https`. Elle suit les mêmes droits que le reste du plugin. Le menu de Providence étant gardé quelques minutes par session, elle se voit à la connexion suivante.

## Import par lot

Lien « Import par lot » sous le formulaire de recherche (`SimpleZ3950/SimpleZ3950/Lot`) : une recherche par ligne, un ISBN le plus souvent. Pour chaque ligne, la première notice trouvée sur le serveur choisi est importée par la même voie qu'une notice cochée ; les lignes sans réponse sont listées au compte rendu. Une notice déjà présente (même `idno`) n'est pas importée une seconde fois. `batch_max_lines` borne un lot (50 par défaut).

## Permissions

Action de rôle : `can_use_simple_z3950_plugin`. À accorder via *Manage → Access control → Roles* aux utilisateurs autorisés. Depuis décembre 2026 elle est vérifiée dans le menu et dans le contrôleur, selon la clé `access` :

| `access` | Qui utilise le plugin |
|---|---|
| `auto` (défaut) | Les rôles qui portent l'action. Tant qu'**aucun** rôle de la base ne la porte, tous les utilisateurs connectés : une instance qui n'a jamais donné ce droit garde la fonction après une mise à jour. |
| `right` | Seulement les rôles qui portent l'action |
| `everyone` | Tous les utilisateurs connectés |

Dès qu'un rôle reçoit l'action, les utilisateurs des autres rôles perdent la fonction : la donner d'un coup à tous les rôles concernés.

## Sécurité

L'action `Import` reçoit du formulaire le chemin des notices à importer. Jusqu'au 25/12/2026 ce chemin partait tel quel dans la commande `caUtils import-data` : un utilisateur connecté au back-office pouvait donc faire exécuter une commande au serveur. Depuis, le contrôleur n'accepte qu'un fichier `z3950_*.pan` placé directement dans `app/tmp` (ceux qu'écrit la recherche) et cite ses arguments pour le shell.

Une copie plus ancienne du greffon, ou modifiée sur place, se corrige sans la remplacer : les deux méthodes `_idcNoticeValide()` et `_idcArgShell()` du contrôleur, une ligne de validation après la lecture du paramètre `file_N`, et les arguments de la commande passés par `_idcArgShell()`. Les versions qui lisent aussi un paramètre `mapping` doivent le réduire à `[A-Za-z0-9_-]`.

## Hooks utilisés

`hookRenderMenuBar` — ajoute l'entrée "Z39.50" au menu **Import**.

## Recherche par SRU

Menu **Importer > SRU** : le plugin interroge par HTTP le service SRU (Search/Retrieve via URL) d'un
catalogue, affiche les dix premières notices, et envoie celles qui sont cochées au même import que la
recherche Z39.50. L'extension PHP Yaz n'est pas nécessaire pour cette voie.

- Les notices reviennent en MARC XML (MARCXML, MarcXchange…), quel que soit l'espace de noms ; le plugin les
  réécrit en MARC ISO 2709 dans `app/tmp`, avec leur format dans le nom du fichier (`z3950_sru-marc21-…`).
- L'import applique la correspondance du format : `mappings.unimarc` ou `mappings.marc21`. Pour le MARC 21,
  les codes de fonction et les rangs de responsabilité se lisent dans `function_relations_marc21` et
  `responsibility_ranks_marc21` (100 et 110 : principale ; 700 et 710 : secondaire).
- En MARC 21, le signe de ponctuation ISBD qui termine un sous-champ (« Titre / », « Paris : ») est retiré.

Catalogues déclarés (clé `sru_servers`), tous interrogés avec succès le 27/12/2026 :

| Catalogue | Pays | Format |
|---|---|---|
| BnF, catalogue général | France | UNIMARC |
| Sudoc | France | UNIMARC |
| UniCat, catalogue collectif | Belgique | MARC 21 |
| Deutsche Nationalbibliothek | Allemagne | MARC 21 |
| Biblioteca Nacional de España | Espagne | MARC 21 |
| swisscovery | Suisse | MARC 21 |
| Österreichische Nationalbibliothek | Autriche | MARC 21 |
| Libris, Kungliga biblioteket | Suède | MARC 21 |
| Melinda, Kansalliskirjasto | Finlande | MARC 21 |
| Nasjonalbiblioteket, réseau BIBSYS | Norvège | MARC 21 |

Pour chaque catalogue : `url`, `version`, `schema` (schéma de notice demandé), `format` (`unimarc` ou
`marc21`), `preview` (ligne affichée pour une notice) et `indexes`, la requête CQL de chaque index proposé
(`isbn`, `title`, `author`, `any`), où `{q}` tient la place des mots saisis, mis entre guillemets.

Un catalogue déclaré avec `table = ca_entities` rend des notices d'autorité (voir plus haut) ; l'index `name`
y interroge le point d'accès. `conf/local/SimpleZ3950.conf` n'a pas à recopier `sru_servers` : il s'y fusionne
catalogue par catalogue (voir *Configuration locale*).

## Remplacer une installation de première génération

Une copie ancienne du plugin (recherche Z39.50, import par `caUtils`, serveur « BnF (entités) ») se remplace
par celle-ci sans rien retirer :

- les deux correspondances chargées en base (`z3950_import_marc`, `z3950_import_marc_entite`) continuent de
  servir tant que `mappings` n'est pas écrit dans la configuration ;
- les serveurs propres à l'instance et ses aperçus se gardent dans `conf/local/SimpleZ3950.conf`, réduit à
  ce qui diffère du fichier livré ;
- si aucun rôle ne porte `can_use_simple_z3950_plugin`, tous les utilisateurs connectés gardent la fonction ;
- le correctif de sécurité du 25/12/2026 est en place (aucune valeur du formulaire dans une commande).
