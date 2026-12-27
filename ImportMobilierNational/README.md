# ImportMobilierNational

Recherche un objet dans la collection en ligne du **Mobilier national** (API publique de
`collection.mobilier-national.fr`), montre ce que l'import écrirait, puis crée une fiche objet ordinaire.

La fiche créée n'a aucun lien avec le Mobilier national : ni dépôt, ni propriétaire, ni relation. Le plugin se
suffit à lui-même ; il ne dépend d'aucun autre plugin.

## Fonctionnement

1. **Recherche** (menu Importer > Import Mobilier national) par numéro d'inventaire, auteur ou mots : liste des
   notices, avec l'indication de celles qui sont déjà dans la base.
2. **Aperçu** d'une notice : champs qui seront renseignés, informations non reprises avec la
   raison. Rien n'est écrit.
3. **Import** : création de la fiche et compte rendu.

Règles :

- Une notice dont le numéro est déjà porté par une fiche est refusée, avec le lien vers la fiche.
- Une notice qui décrit un ensemble (« GMT 14231 », sans numéro d'élément) est refusée quand des éléments de
  cet ensemble sont déjà dans la base ; pour un élément isolé, l'aperçu avertit seulement.
- Auteur : rattaché à l'entité existante quand une seule porte ce nom (sans tenir compte de la
  casse, des accents ni de l'ordre nom/prénom) ; créé quand aucune ne le porte ; laissé de côté,
  et signalé, quand plusieurs le portent ou quand il s'agit d'un collectif.
- Les images sont affichées dans la recherche et l'aperçu depuis le serveur du Mobilier national ; elles ne
  sont pas importées.
- Rien n'est écarté en silence : tout ce qui n'est pas repris figure au compte rendu.

## Configuration

`conf/ImportMobilierNational.conf` ; les réglages d'une instance vont dans `conf/local/ImportMobilierNational.conf`
(non versionné), clé par clé (`dimensions` en bloc).

| Clé | Effet | Valeur livrée |
|---|---|---|
| `enabled` | `1` active le plugin | `0` |
| `controle_action` | action de rôle exigée pour l'entrée du menu et les écrans | `can_batch_import_metadata` |
| `api_base`, `public_url` | adresse de l'API et de la page publique d'une notice | collection.mobilier-national.fr |
| `media_base` | adresse des images montrées dans la recherche et l'aperçu ; vide = aucune image | collection.mobilier-national.fr/media/xl/ |
| `user_agent` | nom envoyé au service | `CollectiveAccess (ImportMobilierNational)` |
| `results_per_page` | notices par page | `25` |
| `object_type`, `locale` | type et langue de la fiche créée | `acq_art`, `fr_FR` |
| `number_target` | où va le numéro d'inventaire du Mobilier national : `idno` ou le code d'un champ texte ; c'est là aussi que les doublons sont cherchés | `idno` |
| `title_element`, `denomination_element`, `description_element`, `date_element`, `materials_element`, `source_element` | code du champ qui reçoit l'information ; vide = non reprise, et dite dans le compte rendu | description → `description`, date → `dateMillesime`, les autres vides |
| `dimensions` | conteneur, champs de longueur (`height`, `width`, `depth`) et unité écrite (`cm` ou `m`) | conteneur `dimensions` |
| `author_relationship` | type de relation objet → entité ; vide = auteurs non repris | `creation_auteur` |
| `author_entity_type`, `author_create` | type des entités créées ; `0` = aucune création | `ind`, `1` |
| `author_name_order` | `standard` (prénom dans *forename*, nom dans *surname*) ou `reversed` (NOM dans *forename*, prénom dans *surname*) | `standard` |

Le nom de la fiche est le titre de la notice, à défaut sa dénomination, à défaut son numéro.

Selon le type du champ désigné : un champ texte ou date reçoit le texte ; un champ de type liste
reçoit l'entrée de sa liste dont le nom correspond ; un champ de thésaurus ou de service est
refusé. Un champ inconnu, ou que le type de fiche ne propose pas, est refusé aussi, avec la
raison dans le compte rendu.

### Réglages livrés : profil Musées de France

Dans ce profil, la dénomination, le domaine et les matériaux et techniques sont des champs de
thésaurus : ils ne sont pas repris et figurent au compte rendu, à saisir à la main.

### Installation d'origine (ministère de la Culture)

Réglages qui reproduisent les champs de l'installation d'origine. Ils n'ont pas été essayés : ce
profil n'est pas installé sur les instances de développement.

```
object_type = en_cours
number_target = numero_inventaire
title_element = titre
denomination_element = cat_typo
description_element = description_longue
date_element = date_creation
materials_element = materiaux_tech
dimensions = { container = dimensions, height = dimensions_height, width = dimensions_width, depth = dimensions_length, unit = cm }
author_relationship = auteur
author_name_order = reversed
```

Deux comportements de cette installation ne sont pas repris ici : le rattachement au Mobilier national comme
propriétaire, et le titre écrit en italique.

## Limites connues

- La correspondance avec un champ de type liste n'a pas été essayée sur le profil Musées de
  France, qui n'a aucune liste de dénominations applicable aux objets.
- L'entrée du menu suit le cache du menu (dix minutes par session).

## Compatibilité

Providence 2.0.12, PHP 8.4.
