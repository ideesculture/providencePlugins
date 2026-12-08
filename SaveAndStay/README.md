# SaveAndStay

<img src="../documentation/icons/saveandstay.png" alt="" height="120" align="right" />

Plugin Providence qui rend la barre d'outils de l'éditeur (Enregistrer, Annuler, Supprimer) **fixe en haut de l'écran** : elle reste visible quand on fait défiler une fiche longue. Il **restaure aussi la position de défilement** après l'enregistrement, pour ne pas perdre sa place dans le formulaire.

## Installation

Déposer le dossier dans `app/plugins/` de Providence, de préférence par lien symbolique depuis ce dépôt. Aucune configuration : le plugin est actif dès qu'il est présent. C'est le seul plugin du dépôt sans clé `enabled` ; pour le désactiver, retirer le dossier ou le lien.

## Fonctionnement

- **Hook utilisé :** `hookAppendToEditorInspector`.
- Le plugin injecte une feuille de style qui passe la `.control-box` de l'éditeur en `position: sticky` (décalage de 59 px sous la barre de menus, ombre portée pour la détacher du formulaire).
- Au clic sur Enregistrer, la position de défilement est notée dans un cookie éphémère (120 secondes), propre au type d'éditeur et à l'identifiant de la fiche.
- Au rechargement de la page, la position est restaurée puis le cookie supprimé.

## Permissions

Aucune action de rôle : le comportement s'applique à tous les utilisateurs de l'éditeur.

## Licence

GNU GPL v3 — voir [../LICENSE](../LICENSE).
