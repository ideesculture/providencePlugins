# stateMachine

Le statut des fiches **avance et recule tout seul**, selon des règles déclarées, et ces règles sont
montrées à l'utilisateur : une frise en haut des écrans de saisie, et le schéma complet du processus.
Une machine par type d'enregistrement, un fichier de configuration par machine, lu à la fois par le
moteur et par l'affichage : le schéma ne peut pas diverger de ce que fait le moteur.

## Ce que fait le plugin

- **Rien n'est calculé à l'enregistrement.** Une fiche enregistrée, créée, supprimée ou reliée est
  seulement inscrite dans une file d'attente. La file est traitée juste après l'envoi de la page
  de l'enregistrement (réglage `queue_after_save`, 60 fiches au plus), puis par la tâche périodique de
  CollectiveAccess, qui fait aussi avancer les statuts liés à une date. Tant qu'une fiche attend, sa frise
  affiche « Recalcul en cours » et se redessine seule.
- **Le déclencheur est souvent une autre fiche.** Chaque machine déclare (`watch`) les fiches dont
  l'enregistrement doit la faire réévaluer : un constat enregistré réévalue le prêt auquel il est lié.
- **Le recalcul va dans les deux sens.** Le statut est redéduit à chaque passage depuis le dernier geste
  d'une personne (décision par bouton, statut posé à la main, entrée dans le processus), en rejouant les
  transitions automatiques dont les conditions sont réunies. Un constat supprimé ou une date corrigée
  ramène donc la fiche en arrière, sans règle à écrire.
- **Une décision humaine passe par un bouton** de la frise (accorder ou refuser un prêt, accepter ou
  refuser un devis). Elle s'applique tout de suite ; ce qui en découle attend la tâche périodique.
- **Un statut posé à la main est conservé** : la machine le trace et ne repart de lui que si une
  transition le permet. Un statut étranger au processus rend la machine silencieuse sur la fiche.
- **Chaque changement laisse une trace** dans un conteneur de métadonnées : statut d'avant, statut
  d'après, raison, date, origine (la fiche qui a déclenché le changement, la personne, ou le passage
  périodique).
- **Les cascades sont bornées** (`max_cascade_depth`) : un changement de statut inscrit dans la file
  les fiches qui en dépendent, jusqu'à cette profondeur.
- **Un filet de sécurité** repasse en revue, à chaque passage, une tranche des fiches de chaque machine
  (`sweep_per_run`). C'est lui qui fait bouger les statuts qui ne dépendent que du temps (une exposition
  qui ouvre) et qui rattrape ce qu'aucun crochet ne signale, comme la suppression d'un lien.
- **Un type retiré** rend sa machine silencieuse, sans erreur.

- **États déduits et pastilles cliquables.** Une machine `kind = derived` (situation de l'objet) lit son
  état dans l'historique de la fiche. Une règle peut dépendre d'une valeur du dossier (`value_of`,
  `value_in`, `value_not_in`, `value_inherited` : type de salle d'un emplacement ou de son parent, nature
  d'une exposition, motif d'un prêt) et du type de relation (`through`). Chaque état peut dire comment on
  y arrive (`how`) et proposer le geste (`action` : ouvrir l'écran d'un bloc, ou chercher un dossier et
  le lier) : un clic sur la pastille ouvre ce panneau.

## Forme d'une machine

Un fichier `conf/machines/stateMachine_<code>.conf` par machine. Les clés sont documentées en tête de
`stateMachine_pret_sortant.conf`. Une machine sait déclarer :

| Élément | Comment |
| --- | --- |
| Le tronc | Les états qui ne sont pas des sorties, dans l'ordre du fichier |
| Les sorties | `exit = 1` sur l'état (refusé, annulé) |
| Les boucles | `loop = 1` sur une transition qui ramène en arrière ; `mention` donne le texte du compteur |
| L'avancement partiel | Une condition `objects = all` : elle s'affiche en compteur (3 / 5) |
| Les conditions en parallèle | Plusieurs conditions sous `when`, sans ordre entre elles : une coche chacune |
| Les objets hors compte | `object_filter = { status_element = ..., ignored_statuses = [...] }` au niveau de la machine : les liens dont le statut est dans la liste (objet retiré d'un prêt) ne sont comptés par aucune condition |
| Une condition qui informe | `advisory = 1` : la condition est comptée et affichée (« ! »), elle ne retient pas la fiche |
| Une condition selon le cas | `only_if = { element = ..., value_in = [...], not = 1 }` : la condition ne vaut que pour les fiches qui répondent au test |
| Une personne exigée | `related = { table = ca_entities, types = [rôle], relation_filled = champ de la relation }` : ignorée si le rôle n'existe pas sur l'installation ; `relation_filled` ignoré tant que le champ n'existe pas |
| Un report | `report = { to = ca_objects, only_newer = date, values = { champ cible = champ source ou ^gabarit } }` sur une transition : les valeurs sont copiées sur les fiches liées ; un champ cible absent est laissé de côté |
| Un état fermé | `locked = 1` sur un état : le formulaire est fermé à l'écran tant que la fiche y reste |

Une machine `kind = derived` n'a pas de transitions : son état est lu dans l'historique de l'objet
(règle d'historique de `app.conf`). C'est le cas de la situation de l'objet, qui remplace l'ancien plugin
`objectSituation`.

Une machine `kind = manual` n'a ni règle ni frise : le statut est saisi à la main, et la machine écrit une
ligne d'historique à chaque changement. Ses états sont les valeurs de la liste du champ de statut.

Quand un compteur d'objets n'est pas complet, le lien « lesquels ? » de la frise nomme les objets attendus.

Machines livrées, à titre d'exemple : prêt sortant, exposition, restauration, constat d'état, situation
de l'objet, et deux machines « manuelles » pour les types dont le statut reste saisi.

## Affichage

- **La frise** : le plugin ne dépose qu'un script dans l'inspecteur. Le script réserve la hauteur de la
  frise au-dessus du formulaire, puis va chercher la position de la fiche (`Machine/Position`) et dessine
  les chevrons, les coches des conditions de l'étape suivante, les compteurs et les boutons de décision.
  Sur une sortie, la frise se fige en gris avec une étiquette rouge.
- **Le schéma complet**, derrière le point d'interrogation : le processus entier à la verticale, avec ses
  sorties et ses boucles. Sur une fiche, les étapes parcourues sont en couleur et l'étape en cours est
  entourée. Le dessin (SVG, sans bibliothèque ni ressource extérieure) est calculé une fois et mis en
  cache ; il est refait quand le fichier de la machine change, ou par le bouton « Régénérer les schémas ».
- **L'écran « Processus et statuts »** (menu Outils) : un onglet par machine, son schéma, le nombre de fiches
  à chaque étape, la longueur de la file et le dernier passage.

## Installation

1. Lier ou copier le dossier dans `app/plugins/stateMachine`.
2. Créer `conf/local/stateMachine.conf` avec `enabled = 1` et les seules clés à changer (une clé absente
   du fichier local garde la valeur livrée).
3. Vérifier que le profil porte les éléments nommés par la configuration : l'élément de statut de chaque
   machine, et le conteneur d'historique (`history_element`, `history_fields`) rattaché aux types
   concernés. Le plugin ne crée aucun élément.
4. Placer le conteneur d'historique sur les écrans avec le réglage « Lecture seule ? » de son placement :
   il s'affiche, n'est pas modifiable, et l'enregistrement de l'écran l'ignore.
5. Créer les tables du plugin : bouton « Créer les tables » de l'écran « Processus et statuts ». La tâche
   périodique les crée aussi à son premier passage.
6. Faire lancer la file de tâches par cron, toutes les quelques minutes :
   `caUtils process-task-queue --quiet`. Sans cela rien n'est recalculé.
7. Donner les droits : `can_view_state_machines` (écran des processus), `can_decide_state_machines`
   (boutons de décision), `can_run_state_machines` (recalcul immédiat, schémas, tables).

## Tables

- `plugin_statemachine_queue` : les fiches à recalculer. Une table plutôt qu'un élément de métadonnées,
  pour que marquer une fiche, y compris une autre que celle qu'on enregistre, n'enregistre rien et ne
  déclenche aucun crochet.
- `plugin_statemachine_log` : le journal du moteur, en codes. Il double le conteneur d'historique, qui
  reste ce que l'utilisateur voit et cherche : le moteur y lit comment une fiche est arrivée à son statut
  (automatique, décision, saisie) et combien de fois elle a bouclé.

## Limites connues

- Un plugin ne peut pas empêcher un enregistrement : la machine constate. Le verrou d'un état `locked`
  ferme le formulaire dans le navigateur ; il ne protège ni d'un import ni de la modification par lot.
- La suppression d'un lien n'est signalée par aucun crochet : la fiche dont on retire le lien est bien
  réévaluée (c'est elle qu'on enregistre), l'autre attend le filet de sécurité.
- Les heures écrites dans l'historique sont celles du fuseau déclaré dans `setup.php`.
