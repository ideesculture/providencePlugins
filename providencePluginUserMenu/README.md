# providencePluginUserMenu

<img src="../documentation/icons/usermenu.png" alt="" height="120" align="right" />

Plugin Providence qui remplace la barre noire du bas de page (liens *Préférences* et *Déconnexion*) par un **menu utilisateur en haut à droite**, signalé par l'icône 👤.

Le pied de page d'origine reste affiché en permanence et mange de la hauteur d'écran. En le masquant, le plugin rend cette place au formulaire, ce qui se remarque surtout sur tablette et petit écran.

## Installation

Déposer le dossier dans `app/plugins/` de Providence, de préférence par lien symbolique depuis ce dépôt.

## Configuration (`conf/providencePluginUserMenu.conf`)

| Clé | Rôle |
|---|---|
| `enabled` | `1` pour activer (défaut), `0` pour désactiver |
| `footer` | `1` pour afficher une ligne de pied de page minimaliste à la place de la barre d'origine |

## Fonctionnement technique

- **Hook utilisé :** `hookRenderMenuBar`.
- Ajoute à la barre de menus une entrée `👤` qui porte deux liens : *My preferences* (`system/Preferences/EditUIPrefs`) et *Déconnexion* (`system/auth/logout`).
- Charge `css/providencePluginUserMenu.css`, qui masque le pied de page d'origine, et, si `footer = 1`, `css/providencePluginUserMenuFooter.css`.

## Permissions

Le plugin déclare l'action `can_use_providencePluginUserMenu_plugin`, sans la contrôler : le menu s'affiche pour tout utilisateur connecté.

## Capture

![Le menu utilisateur en haut à droite de Providence](documentation/providencePluginUserMenu1.gif)

## Licence

GNU GPL v3 — voir [../LICENSE](../LICENSE).
