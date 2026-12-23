# periodConflicts

Avertit quand un même objet est retenu deux fois sur la même période : réservation, prêt sortant, exposition, restauration.

- **Où** : dans la colonne de gauche de la fiche (bloc « Conflits de période », avec un lien vers chaque fiche en conflit), et dans un message à l'enregistrement.
- **Jamais bloquant** : deux réservations peuvent être compatibles (une option et une réservation ferme), c'est l'utilisateur qui tranche.
- **Ce qui compte comme une réservation** est déclaré dans `conf/periodConflicts.conf`, clé `sources` : table, types, champ(s) de période, types de relation vers les objets, statuts pour lesquels la fiche ne retient rien (refusé, annulé, terminé). Aucun type ni champ n'est écrit dans le code.
- Les fiches d'une même hiérarchie (une exposition et ses salles) ne sont jamais en conflit entre elles.

## Installation

1. Lier le dossier dans `app/plugins/`.
2. Copier dans `conf/local/periodConflicts.conf` les clés à changer, au minimum `enabled = 1`.
3. Donner le droit `can_see_period_conflicts` aux rôles concernés.

## Limites

- Les périodes sont comparées au jour près.
- Au-delà de `max_records` fiches à comparer (300 par défaut), le bloc le signale et s'arrête.
- Le contrôle se fait depuis la fiche de réservation, de prêt, d'exposition ou d'intervention ; rien n'avertit depuis la fiche de l'objet.
