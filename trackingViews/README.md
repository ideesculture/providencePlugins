# trackingViews

Vues de suivi de la régie : œuvres parties et non revenues, retours en retard, constats à faire, prêts
et interventions en cours, charge par restaurateur. Chaque vue est une question posée tous les jours,
avec son compteur sur l'écran d'accueil (« Outils › Suivi de régie »), sa liste et son export CSV.

Les vues sont déclarées dans `conf/trackingViews.conf` : aucun type, liste ou champ n'est écrit dans le
code. Pour adapter une installation, créer `conf/local/trackingViews.conf` avec les clés à changer ; la
clé `views` y est remplacée en bloc.

## Installation

1. `conf/local/trackingViews.conf` avec `enabled = 1`, puis `caUtils clear-caches`.
2. Donner le droit `can_use_tracking_views` aux rôles concernés.

Aucune table n'est créée.

## Déclarer une vue

| Clé | Rôle |
| --- | --- |
| `label`, `comment` | Ce que lit l'utilisateur |
| `kind` | `records` : des fiches ; `relations` : des liens entre fiches (une œuvre dans un prêt) ; `group` : des fiches comptées par fiche liée (interventions par restaurateur) |
| `table`, `types` | Les fiches concernées |
| `related`, `through` | L'autre côté du lien, et les types de relation retenus |
| `where` | Conditions sur la fiche : `{ c1 = { element, test, values } }` |
| `relation_where` | Conditions sur le lien lui-même |
| `due`, `late_only` | Date qui trie les lignes ; une date passée marque la ligne en retard ; `late_only = 1` ne garde que celles-là |
| `columns` | `{ c1 = { label, on = record / related / relation, template } }`, avec des modèles d'affichage de CollectiveAccess |

Tests : `filled`, `empty`, `in` et `not_in` (codes de valeurs de liste), `before_today`, `from_today`.

Le format de configuration de CollectiveAccess n'accepte pas les listes de blocs : conditions et
colonnes sont des blocs nommés (`c1`, `c2`…), lus dans l'ordre.

## Calendrier

« Calendrier des échéances » montre, mois par mois, les lignes de chaque vue à la date de leur échéance
(clé `due`). Une vue `late_only`, qui ne fait que répéter les retards d'une autre, n'y figure pas ;
`calendar = 0` sur une vue l'en retire.

Dans la vue annuelle, un cadre fin entoure chaque semaine (du lundi au dimanche) et les jours de
fermeture sont plus foncés. `calendar_closed_days` les désigne par leur numéro ISO (1 = lundi … 7 = dimanche) :
`[6, 7]` par défaut, `[2]` pour une fermeture le mardi, `[5, 6]` pour un week-end vendredi-samedi, `[0]`
pour aucun jour foncé.

## Droits d'accès

Les fiches d'un type auquel l'utilisateur n'a pas accès sont écartées, des deux côtés d'un lien. Les
contrôles d'accès fiche par fiche ne sont pas appliqués.

## Alertes

Les lignes en retard de certaines vues peuvent être portées, une seule fois chacune, dans la boîte de
réception des notifications (widget « Boîte de réception des notifications » du tableau de bord) des
membres de groupes d'utilisateurs :

    alert_views = [retours_en_retard, interventions_en_cours, depots_a_renouveler, fins_de_police]
    alert_user_groups = [idc_regie]
    alert_every_hours = 6

Listes vides : aucune alerte. Le contrôle est fait par la tâche périodique de CollectiveAccess
(`caUtils process-task-queue`). Chaque destinataire ne reçoit que les lignes des types de fiche qu'il
peut lire. Ces alertes remplacent les règles d'alerte natives sur les dates, qui partent aussi pour une
date vide et ne savent pas si le dossier est soldé.

