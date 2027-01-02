# profileSetup

Ajuste un profil commun à un établissement, depuis un écran réservé au premier administrateur
(« Outils › Réglages de l'établissement »).

- **Types de fiches retirés.** Décocher un type le retire des menus Nouveau et Chercher et des listes
  de types. Rien n'est supprimé : les fiches existantes restent, et le type se recoche. Le retrait
  utilise le réglage natif « activé » de la valeur de liste (`is_enabled`).
- **Mouvements par type.** La seconde colonne dit si les mouvements sont proposés sur les fiches d'un
  type : décochée, les panneaux de mouvements quittent les formulaires de ce type.

- **Champs des relations.** Pour chaque relation qui porte des champs (œuvres d'un prêt, personnes d'un
  prêt…), l'écran liste ces champs : une case « Affiché », l'ordre par glisser-déposer et, pour un champ
  de texte, une case « Sur toute la largeur ». Masquer un champ retire son placement de l'interface de
  saisie de la relation ; les valeurs saisies restent en base, et le placement est gardé de côté avec ses
  réglages pour être remis tel quel. « Sur toute la largeur » est lu par le plugin `relationTable`
  (variable d'application `relationTable_wide_columns`), livré avec notre version de Providence
  (`app/plugins/relationTable`). Un lien « Réglage fin » ouvre l'écran natif.

- **Modules optionnels.** Un module est un groupe de champs, de listes, de types de fiche, de types de
  relation, d'éditeurs et d'écrans que le profil commun apporte et dont un établissement peut ne pas
  vouloir (communicabilité des archives, durées de conservation et éliminations…). L'écran dit pour chacun
  s'il est en place et s'il est utilisé. « Retirer le module » supprime ses éléments du modèle de données :
  les blocs quittent tous les éditeurs, puis les champs, types et listes sont supprimés. Le retrait est
  **refusé tant qu'une valeur, une fiche ou une relation du module existe**, et il ne s'annule pas depuis
  l'écran : un module retiré ne revient qu'en rechargeant sa partie du profil. Les modules se déclarent
  dans la clé `modules` de la configuration.

## Installation

`conf/local/profileSetup.conf` avec `enabled = 1`, puis `caUtils clear-caches`. Aucun droit à donner :
l'écran n'est ouvert qu'à l'utilisateur `setup_user_id` (1 par défaut), et à ceux de `setup_user_ids`.

Une fois l'établissement réglé, `setup_open = 0` ferme l'écran ; ses effets restent. Désactiver le
plugin (`enabled = 0`) laisse les types retirés hors des listes de types, mais leurs entrées de menu
et les panneaux de mouvements reviennent.

Clés : `tables` (tables dont les types se règlent), `menus` (menus nettoyés), `menu` (où ranger l'écran).

## Retrait d'un type : suppression logique

Un type retiré depuis l'écran est **supprimé logiquement** (`deleted = 1` sur la valeur de liste), et non simplement désactivé : c'est le seul filtre que toute l'application applique, aujourd'hui comme demain, dans le cœur comme dans les plugins. Conséquences :

- le retrait est **refusé tant qu'il existe des fiches** du type (leur nombre est affiché), ou des types rangés dessous ;
- les types listés dans `locked_types` (ceux dont dépendent d'autres outils du socle) ne se retirent pas ;
- une confirmation liste les types qui vont disparaître ;
- chaque retrait et chaque rétablissement est consigné (qui, quand) et affiché en bas de l'écran ;
- un type retiré se rétablit depuis la liste « Types retirés », avec tous ses réglages, tant que la corbeille n'a pas été purgée ;
- les menus d'une session déjà ouverte ne changent qu'à la reconnexion.

Les regroupements (types non saisissables, `is_enabled = 0`) ne se retirent pas : ils disparaissent des menus quand ils ne contiennent plus rien.
