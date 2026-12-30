# exemplaires

<img src="../documentation/icons/exemplaires.png" alt="" height="120" align="right" />

Plugin Providence **bibliothèque et centre de documentation** : exemplaires des notices, états des collections, numéros et articles des revues, liste de contrôle et passage d'un ensemble de notices à l'ensemble de leurs exemplaires.

Aucun identifiant de type n'est écrit dans le code : tout se règle par des codes, dans la configuration.

## Fonctionnalités

Dans la colonne de gauche d'une fiche d'objet, selon son type :

| Type de la fiche (réglage) | Ce qui s'affiche |
|---|---|
| `types_with_copies` (livre, audio, vidéo, numéro) | le résumé des exemplaires (nombre, disponibles, lien vers chacun) et le bouton **Ajouter un exemplaire** |
| `types_with_holdings` (revue) | **Ajouter un état des collections** |
| `types_with_issues` (revue) | **Ajouter un numéro** |
| `types_with_articles` (numéro) | **Ajouter un article** |

- Un exemplaire créé sans désignation reprend le titre de sa notice ; il est « disponible » par défaut.
- Un exemplaire sorti par le prêt natif est affiché « En prêt jusqu'au… » et n'est pas compté comme disponible. Une disponibilité vide n'est pas affichée.
- Sur un ensemble d'objets : **Créer l'ensemble des exemplaires de ces notices** et **Créer l'ensemble des notices de ces exemplaires**. L'ensemble de départ n'est pas modifié.
- Sur un ensemble d'exemplaires : **Modifier en lot les exemplaires de cet ensemble** ouvre un formulaire (cote, disponibilité, état matériel, emplacement). Un champ laissé vide n'est pas modifié ; seuls les exemplaires que l'utilisateur a le droit de modifier le sont. La modification en lot native de Providence ouvre toujours l'éditeur générique et ne montre donc pas ces champs.
- Menu **Outils > Notices sans exemplaire** : les notices des types qui reçoivent des exemplaires et qui n'en ont aucun.
- **Anonymisation des prêts** : passé un délai réglable, un prêt rendu est rattaché à un compte « lecteur anonyme » et ses notes sont vidées. Les dates et les décomptes restent. Un prêt en cours n'est jamais anonymisé.

En mode `unique` (fonds précieux, une seule fiche par ouvrage), le bouton d'exemplaire, le résumé et la liste de contrôle disparaissent.

## Installation

1. Lier le dossier dans `app/plugins/` de Providence.
2. Créer dans le modèle de données les types d'objet et les champs attendus (voir « Modèle attendu »).
3. Adapter au besoin `conf/local/exemplaires.conf`.
4. Donner l'action `can_use_exemplaires_tools` aux rôles concernés.

## Configuration (`conf/exemplaires.conf`, surchargée clé par clé par `conf/local/exemplaires.conf`)

| Clé | Rôle | Défaut |
|---|---|---|
| `enabled` | `1` pour activer | `1` |
| `mode` | `exemplaire` (notice et exemplaires) ou `unique` (une seule fiche) | `exemplaire` |
| `copy_type`, `holdings_type`, `issue_type`, `article_type` | codes des types créés par les boutons | `exemplaire`, `etat_collections`, `issue`, `article` |
| `types_with_copies`, `types_with_holdings`, `types_with_issues`, `types_with_articles` | codes des types qui reçoivent chaque bouton | voir le fichier |
| `availability_element`, `availability_available` | champ de disponibilité de l'exemplaire, et valeur qui signifie « disponible » | `bib_disponibilite`, `disponible` |
| `call_number_element`, `condition_element` | champs de cote et d'état matériel proposés par la modification en lot | `bib_cote`, `bib_etat_materiel` |
| `location_relationship_type` | type de relation objet-emplacement posé par la modification en lot | `related` |
| `rich_text_elements` | type = champ de texte mis en forme édité dans une fenêtre (voir plus bas) | `etat_collections = bib_etat_collection` |
| `control_limit` | nombre de lignes de la liste de contrôle | `500` |
| `anonymise_loans_after_days` | délai d'anonymisation des prêts rendus, en jours ; `0` = jamais | `0` |
| `anonymous_user_name` | identifiant du compte anonyme, créé inactif au premier besoin | `lecteur_anonyme` |

Les deux clés de la première version (`TypesNoticesAvecExemplaires`, `TypesNoticesAvecEtatDesCollections`) sont encore lues dans un fichier local.

## Modèle attendu

- Types d'objet : exemplaire, état des collections ; revue, numéro et article pour les périodiques.
- Champ de disponibilité : une liste dont une valeur signifie « disponible ».
- Identifiant d'exemplaire généré : c'est la numérotation native de Providence. Exemple pour `app/conf/local/multipart_id_numbering.conf` :

```
ca_objects = {
	exemplaire = {
		separator = .,
		elements = {
			prefix = { type = CONSTANT, value = EX, width = 3, editable = 0, description = _(Prefix) },
			number = { type = SERIAL, width = 8, zeropad_to_length = 6, editable = 1, description = _(Number) }
		}
	}
}
```

## Prêt aux lecteurs

Le plugin ne refait pas le prêt : il s'appuie sur le module natif (`enable_library_services` et `enable_object_checkout` à `1`). Pour ne prêter que les exemplaires, `app/conf/local/library_services.conf` ne doit déclarer que leur type, sans entrée `__default__` :

```
checkout_types = {
	exemplaire = { default_checkout_period = +21 days, allow_override_of_due_dates = 1 }
}
```

Actions de rôle natives : `can_do_library_checkout`, `can_do_library_checkin`, et `can_do_library_checkinout_for_anyone` pour prêter à un lecteur autre que soi.

## Fenêtre de texte mis en forme

Sur les instances qui ont encore CKEditor 4 (`assets/ck`, Providence jusqu'à 2.0.9), un bouton ouvre une fenêtre qui édite le champ donné par `rich_text_elements` pour le type de la fiche, avec un nettoyage des tableaux collés depuis un tableur. Le champ écrit vient de la configuration, jamais de la requête, et l'enregistrement exige le droit de modifier la fiche. Sur les versions suivantes, le champ s'édite directement dans l'éditeur et le bouton n'apparaît pas.

## Fonctionnement technique

- **Hooks :** `hookAppendToEditorInspector`, `hookSaveItem`, `hookRenderMenuBar`, `hookPeriodicTask`.
- **Contrôleurs :** `Controle` (liste de contrôle), `Listes` (ensembles, modification en lot), `EtatDesCollections` (fenêtre de texte mis en forme).
- Aucun appel à un service extérieur.

## Permissions

| Action | Rôle |
|---|---|
| `can_use_exemplaires_tools` | liste de contrôle, conversion d'ensembles et modification en lot des exemplaires |

## Licence

GNU GPL v3 — voir [../LICENSE](../LICENSE).

## Livres anciens ou précieux, manuscrits

`parametrage/livres_precieux.json` décrit ce qui est posé sur le profil Musées de France v4 pour les fonds précieux :

- deux types de fiches, « Livre ancien ou précieux » (`livre_ancien`) et « Manuscrit » (`manuscrit`). Ils ne figurent pas dans `types_with_copies` : pas de bouton d'exemplaire, la fiche porte elle-même cote, emplacement et état. Ils ne sont pas déclarés empruntables ; ils se communiquent par le plugin `consultation` ;
- trois blocs répétables : Reliure (relieur, date, matériau, décor, note), Provenance (ancien possesseur, dates, type de marque, note) et Répertoires (répertoire, numéro, lien). Le possesseur, le relieur et l'auteur d'une pièce sont choisis parmi les fiches de personnes et d'organismes, dans la ligne même ;
- les champs du manuscrit : date, lieu de copie, support, écriture, et le bloc Contenu (feuillets, auteur, titre) ;
- le type de relation `ancien_proprietaire` entre une fiche et une personne, pour les cas où il faut retrouver les livres depuis la fiche du possesseur ;
- les écrans : un écran court « Exemplaire précieux » dans l'éditeur simple des livres, un écran « Exemplaire, reliure, provenance » dans l'éditeur avancé, et deux éditeurs pour le manuscrit.

Le livre ancien reçoit aussi tous les champs bibliographiques du livre. Les écrans de l'éditeur simple limités aux livres doivent être ouverts au type `livre_ancien`. C'est une spécification pour l'outil de paramétrage d'idéesculture ; le profil d'installation en porte le résultat.


## Lecteurs

Outils > Bibliothèque > Lecteurs (droit `can_manage_readers`).

Un lecteur est un compte public de CollectiveAccess, actif, sans accès à l'application de gestion : la banque de prêt native et la salle de lecture le trouvent tels quels, et le compte pourra servir sur le site public. Son numéro de carte est l'identifiant du compte, ce qui permet de le retrouver à la banque de prêt par sa carte comme par son nom. Sa catégorie, sa date d'inscription, la fin de son abonnement, son blocage et une note sont tenus dans la table `idc_lecteurs` du plugin, créée à la première ouverture de l'écran.

Les catégories et le nombre de prêts simultanés de chacune se règlent par la clé `reader_categories`. Quand la banque de prêt ouvre les prêts d'un lecteur bloqué, dont l'abonnement est échu ou qui a atteint le quota de sa catégorie, un avertissement s'affiche ; le prêt n'est jamais refusé (`reader_warn_at_checkout`). La salle de lecture n'applique pas ces contrôles.

Un lecteur qui n'a plus rien en cours peut être désinscrit : ses prêts passés sont remis au lecteur anonyme, sa fiche est supprimée et son compte fermé.

Limite : un lecteur sans courriel reçoit une adresse technique en `@lecteur.invalid`, que la banque de prêt native affiche à côté de son nom.

## Documents sonores et vidéo

Les types `audio` et `video` ont leur propre formulaire simplifié, « Audio et vidéo – simplifié » (`parametrage/audiovisuel.json`) : titre, responsabilités, année, support et durée, langue, EAN, collection, note. Le formulaire avancé de la bibliothèque leur reste ouvert pour le détail UNIMARC.

Pour qu'il soit le formulaire proposé d'office, l'instance porte dans `app/conf/local/app.conf` :

```
ca_objects_audio_default_editor = audiovisuel_editor
ca_objects_video_default_editor = audiovisuel_editor
```

Sans ces deux clés, CollectiveAccess propose le premier formulaire que la base lui rend, qui peut être l'avancé.
