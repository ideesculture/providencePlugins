# providencePlugins

Plugins open source pour [CollectiveAccess](https://collectiveaccess.org/), développés et maintenus par [idéesculture](https://www.ideesculture.com). La plupart visent **Providence**, le back-office ; `ArkResolver` vise **Pawtucket**, le site public.

Chaque plugin vit dans son propre répertoire, avec sa documentation complète dans son `README.md`. Les plugins sont développés d'abord en français et s'internationalisent progressivement : contributions et traductions sont les bienvenues.

## Import de notices

| | Plugin | Présentation |
|:---:|---|---|
| <img src="documentation/icons/simplez3950.png" alt="" width="64" /> | **[SimpleZ3950](SimpleZ3950/README.md)** | Recherche et import de notices bibliographiques par Z39.50 (BnF, SUDOC, KBR…), avec un mapping MARC déclaré directement dans la configuration. |
| <img src="documentation/icons/abes.svg" alt="" width="64" /> | **[SimpleSudoc](SimpleSudoc/README.md)** | Import de notices du SUDOC par PPN, ISBN, ISSN ou recherche titre et auteur, avec lecture des notices UNIMARC. |
| <img src="documentation/icons/gallica.svg" alt="" width="64" /> | **[SimpleGallica](SimpleGallica/README.md)** | Import de notices Gallica par ARK ou recherche plein texte, avec rattachement automatique de l'image haute définition comme représentation. |
| <img src="documentation/icons/simplepubmed.png" alt="" width="64" /> | **[SimplePubmed](SimplePubmed/README.md)** | Import d'articles PubMed par PMID ou recherche textuelle, avec dédoublonnage sur le PMID et correspondance des types de publication. |

## Import de données métier

| | Plugin | Présentation |
|:---:|---|---|
| <img src="entrees/assets/img/icon.png" alt="" width="64" /> | **[entrees](entrees/README.md)** | Entrées annoncées et reçues (dons, dépôts, versements) sur les lots et sur un bloc répétable d'une collection : écart entre annoncé et reçu, liste, et source de la prévision d'occupation. |
| | **[ImportCnap](ImportCnap/README.md)** | Import de notices d'objets depuis un tableur, avec une table de correspondance déclarée en configuration : changer de jeu de colonnes ne demande pas de toucher au code. |
| | **[ImportMobilierNational](ImportMobilierNational/README.md)** | Recherche dans la collection en ligne du Mobilier national, aperçu de ce qui serait écrit, puis création d'une fiche objet ordinaire dans les champs désignés en configuration. |

## Travail en lot

| | Plugin | Présentation |
|:---:|---|---|
| | **[BatchInterstitial](BatchInterstitial/README.md)** | Modification en lot des données portées par la relation entre un objet et sa localisation — statut, dépositaire, inspection — que l'éditeur de lot standard n'atteint pas. |

## Catalogage et confort de saisie

| | Plugin | Présentation |
|:---:|---|---|
| <img src="documentation/icons/saveandstay.png" alt="" width="64" /> | **[SaveAndStay](SaveAndStay/README.md)** | Barre Enregistrer / Annuler fixée en haut de l'éditeur, et retour à la même position dans la fiche après l'enregistrement. |
| <img src="documentation/icons/usermenu.png" alt="" width="64" /> | **[providencePluginUserMenu](providencePluginUserMenu/README.md)** | Menu utilisateur en haut à droite (préférences, déconnexion) à la place de la barre noire du bas, qui rend de la place à l'écran. |
| <img src="documentation/icons/frenchrevolutionary.png" alt="" width="64" /> | **[frenchRevolutionaryCalendar](frenchRevolutionaryCalendar/README.md)** | Saisie des dates dans le calendrier républicain (`15 vendemiaire an V`, mois sans accent), converties automatiquement en dates grégoriennes. |
| <img src="documentation/icons/simplelist.svg" alt="" width="64" /> | **[simpleList](simpleList/README.md)** | Éditeur léger de listes et vocabulaires : plusieurs listes en arbre sur une même page, et ajout de valeurs en masse. |
| <img src="documentation/icons/bookcovers.svg" alt="" width="64" /> | **[bookCovers](bookCovers/README.md)** | Couverture du livre affichée dans l'inspecteur de la notice, retrouvée par son ISBN sur OpenLibrary puis Google Books. |
| | **[relationTable](relationTable/README.md)** | Relations d'une fiche présentées en tableau : fiche liée, type et champs de la relation sur une même ligne, enregistrés aussitôt. S'utilise avec le thème `ideesculture` de notre version de Providence, sans lequel il n'a pas d'effet visible. |
| | **[tourMap](tourMap/README.md)** | Sur la fiche d'un parcours de visite, une carte de ses points d'intérêt, numérotés dans l'ordre du parcours et reliés entre eux. |

## Recherche

| | Plugin | Présentation |
|:---:|---|---|
| <img src="documentation/icons/searchidno.png" alt="" width="64" /> | **[searchIdno](searchIdno/README.md)** | Recherche rapide par identifiant, cote ou numéro d'inventaire, avec joker `*` ; un résultat unique ouvre directement la fiche. |
| | **[PropagateACL](PropagateACL/README.md)** | Propagation d'une exception d'accès (utilisateur ou groupe) d'un objet à toute sa descendance, ou retrait, depuis l'écran Contrôle d'accès. |
| <img src="documentation/icons/searchparent.png" alt="" width="64" /> | **[searchParent](searchParent/README.md)** | Depuis un lot, retrouve en une seule recherche toutes les fiches parentes des objets qu'il contient. |

## Publication et statistiques

| | Plugin | Présentation |
|:---:|---|---|
| <img src="documentation/icons/bookcreator.svg" alt="" width="64" /> | **[bookCreator](bookCreator/README.md)** | Fabrication de livres imprimés (catalogues raisonnés, livrets d'exposition) : textes en Markdown, œuvres tirées des ensembles, PDF prêt pour l'imprimeur. |
| <img src="documentTemplates/assets/img/icon.png" alt="" width="64" /> | **[documentTemplates](documentTemplates/README.md)** | Documents Word et PDF (convention de prêt, liste d'œuvres, dossier de constats…) produits depuis une fiche, à partir de modèles Word que le musée prépare lui-même. Le PDF demande LibreOffice sur le serveur. |
| <img src="documentation/icons/statisticsviewer.svg" alt="" width="64" /> | **[statisticsViewer](statisticsViewer/README.md)** | États statistiques tirés de requêtes SQL préenregistrées en XML : tableaux, graphiques et export CSV, sans écrire de SQL. |
| <img src="trackingViews/assets/img/icon.png" alt="" width="64" /> | **[trackingViews](trackingViews/README.md)** | Vues de suivi de la régie : œuvres non revenues, retours en retard, constats à faire… avec compteur, calendrier des échéances et export CSV. Les vues sont déclarées en configuration. |

## Réserves, salle de lecture et régie

| | Plugin | Présentation |
|:---:|---|---|
| <img src="contenants/assets/img/icon.png" alt="" width="64" /> | **[contenants](contenants/README.md)** | Caisses archéologiques et boîtes d'archives décrites comme des fiches objet : le contenant porte l'emplacement, et ce qu'il contient le suit. |
| <img src="occupation/assets/img/icon.png" alt="" width="64" /> | **[occupation](occupation/README.md)** | Taux d'occupation des réserves, en mètres linéaires pour les archives et en mètres cubes pour l'archéologie, à partir des mesures des contenants rangés dans chaque emplacement. |
| | **[exploration](exploration/README.md)** | Les emplacements dessinés sur les plans de l'établissement : chaque salle colorée selon son occupation, ses objets et ceux à surveiller en un clic. |
| <img src="consultation/assets/img/icon.png" alt="" width="64" /> | **[consultation](consultation/README.md)** | Registre de salle de lecture : un lecteur demande des documents, un agent accorde ou refuse, communique le document puis le réintègre. |
| <img src="stateMachine/assets/img/icon.png" alt="" width="64" /> | **[stateMachine](stateMachine/README.md)** | Le statut des fiches avance et recule selon des règles déclarées, montrées à l'utilisateur par une frise en haut des écrans de saisie et par le schéma du processus. |
| | **[recordChain](recordChain/README.md)** | Depuis une fiche, un bouton crée les fiches suivantes du processus, déjà liées et préremplies : les constats d'état de départ d'un prêt ou d'une exposition, par exemple. |
| | **[returnCheck](returnCheck/README.md)** | Pointage des objets revenus d'un prêt sortant ou d'une restauration : date, emplacement de rangement et état rapide, en une seule validation. |
| | **[setDispatch](setDispatch/README.md)** | Verse les fiches d'un ensemble dans une fiche et ses parties : les objets d'une sélection dans une exposition, chacun dans la salle choisie pour lui. |
| | **[periodConflicts](periodConflicts/README.md)** | Avertit quand un même objet est retenu deux fois sur la même période : réservation, prêt sortant, exposition, restauration. |

## Garde-fous et mise en place

| | Plugin | Présentation |
|:---:|---|---|
| | **[deleteGuard](deleteGuard/README.md)** | Empêche de supprimer une fiche tant que d'autres en dépendent : l'utilisateur est renvoyé à la fiche, avec la raison. |
| | **[batchGuard](batchGuard/README.md)** | Un droit distinct pour le changement de type en masse, séparé du droit de changer le type d'une seule fiche. |
| <img src="profileSetup/assets/img/icon.png" alt="" width="64" /> | **[profileSetup](profileSetup/README.md)** | Ajuste un profil commun à un établissement, depuis un écran réservé au premier administrateur : types de fiches utilisés, mouvements, champs des relations. |
| <img src="migrationCheck/assets/img/icon.png" alt="" width="64" /> | **[migrationCheck](migrationCheck/README.md)** | Rapprochement d'une migration : la liste des identifiants de l'ancien système, en CSV, comparée aux fiches de la base. |

## Sécurité

| | Plugin | Présentation |
|:---:|---|---|
| <img src="documentation/icons/doublefacteur.svg" alt="" width="64" /> | **[doubleFacteur](doubleFacteur/README.md)** | Double authentification par code à usage unique (TOTP), compatible avec les applications usuelles, facultative ou obligatoire selon la configuration. |

## Widgets du tableau de bord

Un widget s'installe dans `app/widgets/` de Providence, pas dans `app/plugins/`, puis s'ajoute depuis le tableau de bord. Le plugin **[dashboardColumns](dashboardColumns/README.md)** donne au tableau de bord une troisième colonne de widgets (ou plus), avec le thème `ideesculture` de notre version de Providence.

| | Widget | Présentation |
|:---:|---|---|
| | **[trackingViews](Widgets/trackingViews)** | Compteurs des vues de suivi, lignes en retard et lien vers chaque liste. Demande le plugin `trackingViews`. Il se trouve dans le dossier `Widgets/`, avec une majuscule. |
| | **[exploration](Widgets/exploration)** | Le plan des salles coloré selon leur occupation ; un clic montre les objets d'une salle et ceux à surveiller. Demande le plugin `exploration`. |
| | **[occupation](Widgets/occupation)** | Les réserves les plus remplies, avec leur taux d'occupation. Demande le plugin `occupation`. |
| | **[randomMediaObject](Widgets/randomMediaObject)** | Un objet au hasard parmi ceux qui ont un média et que l'utilisateur peut lire. Remplace le widget natif, dont le tirage tombe souvent dans le vide. |
| | **[emplacements](widgets/emplacements/README.md)** | Navigateur hiérarchique des emplacements de stockage directement sur le tableau de bord, avec accès à la fiche de chaque emplacement. Suit l'adresse de l'instance, quelle que soit la racine de la gestion. |
| | **[liens](widgets/liens/README.md)** et **presentsSurSite** | Les valeurs d'une facette du parcours des objets sur le tableau de bord, pour ouvrir le parcours filtré d'un clic. Écrits pour une instance précise : le code de la facette est à adapter. |
| | **[archives](https://github.com/ideesculture/archivesWidget)** | Arborescence des fonds d'archives sur le tableau de bord. Ce widget a son propre dépôt, à jour pour CollectiveAccess 2.0 ; il n'est pas recopié ici. |

## Plugins développés pour un client

Ces plugins répondent au modèle de données d'une instance précise. Ils servent d'exemples ou de base de départ, mais ne se déploient pas ailleurs sans adaptation.

| | Plugin | Présentation |
|:---:|---|---|
| <img src="documentation/icons/etatsmte.png" alt="" width="64" /> | **[etatsMTE](etatsMTE/README.md)** | Mobiliers classés du ministère de la Transition écologique : constats d'état DOCX, catalogues PDF, champs calculés et déposants attribués automatiquement. |
| <img src="documentation/icons/exemplaires.png" alt="" width="64" /> | **[exemplaires](exemplaires/README.md)** | Bibliothèque et centre de documentation : exemplaires, états des collections, numéros et articles créés depuis la notice, liste des notices sans exemplaire, anonymisation des prêts rendus. Types réglés par code dans la configuration. |

## Pawtucket

| | Plugin | Présentation |
|:---:|---|---|
| <img src="documentation/icons/arkresolver.svg" alt="" width="64" /> | **[ArkResolver](ArkResolver/README.md)** | Résolveur d'identifiants ARK : redirige `ark:/NAAN/nom` vers la page publique de la fiche qui le porte. S'installe dans Pawtucket. |

## Installation

Un plugin s'installe dans `app/plugins/` de Providence (ou de Pawtucket pour `ArkResolver`), où le `ApplicationPluginManager` le détecte automatiquement. Le plus sûr est de cloner ce dépôt à côté de l'instance et d'y relier le plugin par un **lien symbolique**, plutôt que d'en copier le dossier : une copie diverge en silence et se perd à la migration suivante.

```bash
cd /chemin/vers/collectiveaccess
git clone https://github.com/ideesculture/providencePlugins.git
ln -s ../../../providencePlugins/SaveAndStay providence/app/plugins/SaveAndStay
```

Chaque README de plugin précise ses prérequis : extension PHP, binaires externes, éléments de métadonnées attendus.

## Activation et configuration locale

La plupart des plugins lisent un fichier `conf/<plugin>.conf` qui contient une clé `enabled`. Pour changer l'état d'un plugin sur une instance sans modifier le défaut versionné :

1. créer le fichier `conf/local/<plugin>.conf` (le dossier `conf/local/` est ignoré par git) ;
2. y placer les clés à surcharger, notamment `enabled = 1`.

Si `conf/local/<plugin>.conf` existe, il est utilisé à la place de `conf/<plugin>.conf`. On peut ainsi versionner une configuration par défaut inactive et activer les plugins voulus instance par instance. Le mécanisme vaut pour tous les plugins qui déclarent une clé `enabled`, c'est-à-dire tous sauf `SaveAndStay`.

Livrés **désactivés** (`enabled = 0`), à activer explicitement : `searchIdno`, `searchParent`, `frenchRevolutionaryCalendar`, `ArkResolver`, `SimpleSudoc`, `SimpleGallica`, `documentTemplates`, `relationTable`, `dashboardColumns`, `trackingViews`, et tous les plugins des sections « Réserves, salle de lecture et régie » et « Garde-fous et mise en place », ainsi que `entrees` et `tourMap`. Tous les autres sont livrés actifs.

## Licence

GNU General Public License v3.0 — voir [LICENSE](LICENSE). Les logos Gallica et ABES appartiennent à leurs institutions ; leurs conditions d'usage sont rappelées dans les README de [SimpleGallica](SimpleGallica/README.md) et [SimpleSudoc](SimpleSudoc/README.md).
