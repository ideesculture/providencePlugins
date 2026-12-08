# SimplePubmed

<img src="../documentation/icons/simplepubmed.png" alt="" height="120" align="right" />

Plugin Providence d'import de notices bibliographiques depuis **PubMed**, par les E-utilities du NCBI. Une entrée « PubMed » est ajoutée au menu Import du back-office. On y recherche des articles par PMID ou par recherche textuelle, puis on importe les notices retenues comme `ca_objects`.

## Installation

Déposer le dossier dans `app/plugins/` de Providence, de préférence par lien symbolique depuis ce dépôt, puis vérifier `conf/SimplePubmed.conf`. Une configuration locale placée dans `conf/local/SimplePubmed.conf` prime sur celle livrée.

**Prérequis côté profil :** le plugin écrit dans des éléments de métadonnées `bibl_*` (voir plus bas), qui doivent exister sur `ca_objects` dans l'instance. Il ne les crée pas.

## Utilisation

1. Menu **Import → PubMed**.
2. Saisir un ou plusieurs PMID, ou une recherche textuelle. Une recherche textuelle passe par `esearch`, limitée à `max_results` résultats ; les notices sont ensuite récupérées par `efetch`.
3. Cocher les notices à importer. Celles dont le PMID existe déjà dans la base sont signalées et ne sont pas réimportées.

## Configuration (`conf/SimplePubmed.conf`)

| Clé | Rôle |
|---|---|
| `enabled` | `1` pour activer (défaut), `0` pour désactiver |
| `ncbi_api_key` | clé API NCBI facultative, qui relève le quota de requêtes ; s'obtient sur le compte NCBI |
| `max_results` | nombre maximal de résultats d'une recherche textuelle (défaut 20) |
| `locale_id` | locale des valeurs importées |
| `default_type` | type `ca_objects` de repli si le type de publication PubMed n'est pas dans le mapping (défaut `other_bibl`) |
| `type_mapping` | correspondance entre types de publication PubMed (`Journal Article`, `Review`, `Case Reports`…) et types `ca_objects` |

## Ce que crée l'import

Un `ca_objects` par article, avec le titre comme intitulé préféré, et les éléments suivants quand PubMed les fournit :

`bibl_pmid`, `bibl_doi`, `bibl_authors`, `bibl_abstract`, `bibl_journal`, `bibl_volume`, `bibl_issue`, `bibl_pages`, `bibl_issn`, `bibl_publisher`, `bibl_affiliation`, `bibl_nlmuid`, `bibl_country`, `bibl_mesh`, `bibl_mesh_major`, `bibl_mesh_substance`, `bibl_copy_uri` (lien vers la notice PubMed), `bibl_year` (plage de dates), `bibl_language` (élément de liste) et `bibl_indexed_by`, toujours renseigné à `PubMed/MEDLINE`.

Le dédoublonnage repose sur `bibl_pmid` : un article dont le PMID est déjà porté par un objet non supprimé n'est pas réimporté.

## Fonctionnement technique

- **Hook utilisé :** `hookRenderMenuBar` (entrée dans le menu Import).
- **Contrôleur :** `SimplePubmedController` — actions `Index`, `Search`, `Import`.
- **Points d'accès NCBI :** `esearch.fcgi` et `efetch.fcgi` sur `eutils.ncbi.nlm.nih.gov`.

## Permissions

Le plugin déclare l'action de rôle `can_use_simple_pubmed_plugin`, mais **ne la contrôle pas** à ce jour : l'entrée « PubMed » est visible de tout utilisateur connecté, quel que soit son rôle.

## Licence

GNU GPL v3 — voir [../LICENSE](../LICENSE).
