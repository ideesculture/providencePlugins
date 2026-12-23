# profileSetup

Ajuste un profil commun à un établissement, depuis un écran réservé au premier administrateur
(« Outils › Réglage de l'établissement »).

- **Types de fiches retirés.** Décocher un type le retire des menus Nouveau et Chercher et des listes
  de types. Rien n'est supprimé : les fiches existantes restent, et le type se recoche. Le retrait
  utilise le réglage natif « activé » de la valeur de liste (`is_enabled`).
- **Mouvements par type.** La seconde colonne dit si les mouvements sont proposés sur les fiches d'un
  type : décochée, les panneaux de mouvements quittent les formulaires de ce type.

## Installation

`conf/local/profileSetup.conf` avec `enabled = 1`, puis `caUtils clear-caches`. Aucun droit à donner :
l'écran n'est ouvert qu'à l'utilisateur `setup_user_id` (1 par défaut).

Une fois l'établissement réglé, `setup_open = 0` ferme l'écran ; ses effets restent. Désactiver le
plugin (`enabled = 0`) laisse les types retirés hors des listes de types, mais leurs entrées de menu
et les panneaux de mouvements reviennent.

Clés : `tables` (tables dont les types se règlent), `menus` (menus nettoyés), `menu` (où ranger l'écran).
