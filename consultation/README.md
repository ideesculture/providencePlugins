# consultation

Registre de salle de lecture pour CollectiveAccess Providence : un lecteur demande des documents, un agent accorde ou refuse, communique le document puis le réintègre.

- **Lecteurs** : les comptes utilisateurs, les mêmes que pour le prêt natif de la bibliothèque.
- **Guichet séparé du prêt** : la consultation a sa propre table (`idc_consultations`) et ses propres écrans, dans Outils > Salle de lecture. Les écrans natifs Emprunt, Retour et Tableau de bord des prêts ne sont pas modifiés.
- **Statuts** : demandée, accordée ou refusée, sortie, rendue.
- **Alertes** : document non communicable ou de communicabilité à déterminer (lu sur la fiche), document déjà en salle de lecture, document déjà prêté. Les deux dernières empêchent la sortie.
- **Contenant à sortir** : lu par le plugin `contenants` quand il est activé (contenant du document et emplacement).
- **Exemplaire empruntable** : pendant qu'il est en salle de lecture, il reçoit une sortie dans le prêt natif, annotée « Consultation sur place » et due le jour même, pour que le guichet de prêt le voie indisponible. Un retour enregistré au guichet de prêt clôt la consultation.
- **Anonymisation** : passé `anonymise_after_days` jours, les consultations rendues ou refusées passent au compte anonyme et leurs notes sont vidées ; les dates et les documents restent.

## Installation

Copier ou lier le dossier dans `app/plugins/consultation`. La table est créée au premier affichage. Donner les droits aux rôles :

- `can_manage_consultations` : tenir le guichet ;
- `can_view_consultations` : consulter le guichet et le registre, sans agir.

Le plugin est livré éteint : écrire `enabled = 1` dans `conf/local/consultation.conf` pour l'allumer.

## Réglages

`conf/consultation.conf`, surchargé clé par clé par `conf/local/consultation.conf` : types de fiches consultables, élément et valeurs de communicabilité, miroir dans le prêt natif, délai d'anonymisation et compte anonyme, lignes par page du registre.
