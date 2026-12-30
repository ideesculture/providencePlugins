# visiteGuidee

Visite guidée de CollectiveAccess : des leçons jouées dans la vraie application.

Une page « lecteur » occupe toute la fenêtre. Elle affiche Providence dans un cadre et pilote ce qui s'y passe : un faux pointeur ouvre les menus, saisit, choisit dans les listes, enregistre ; un bandeau explique chaque geste. Le bandeau et le pointeur vivent hors du cadre : ils ne clignotent pas quand l'application recharge sa page.

## Mise en service

Le plugin est livré désactivé. `enabled = 1` dans `conf/local/visiteGuidee.conf` l'active.

**Les leçons créent et modifient des fiches** avec les droits de la personne connectée. Le plugin ne s'active que sur une instance de démonstration ou de formation, jamais sur une base en production.

Droit : `can_use_visite_guidee`. Entrée de menu : Outils > Visite guidée.

## Adresses

| Adresse | Rôle |
|---|---|
| `visiteGuidee/Visite/Index` | la liste des leçons, par groupe |
| `visiteGuidee/Visite/Jouer/lecon/<code>` | le lecteur d'une leçon |
| `…/Jouer/lecon/<code>?auto=1` | lecture automatique, avec un temps de lecture par étape |
| `…?auto=1&fast=1` | lecture sans pause, pour contrôler qu'une leçon passe |
| `…?debug=1` | journal des étapes à l'écran |
| `…?shoot=1` | boutons masqués, pour un tournage |

Au clavier : flèche droite, Page suivante ou Espace jouent l'étape suivante.

## Écrire une leçon

Une leçon est un fichier `lecons/<code>.json`. Le moteur connaît des gestes ; la leçon dit lesquels. Ajouter une leçon ne demande pas de toucher au code.

```json
{
	"titre": "Inscrire un objet à l'inventaire",
	"resume": "Une phrase pour la liste des leçons.",
	"metier": "Chargé d'inventaire",
	"groupe": "metiers",
	"rang": 10,
	"depart": "Dashboard/Index",
	"etapes": [
		{ "texte": "Le **titre** désigne le bien en quelques mots.",
		  "geste": { "action": "saisir", "cible": "champ:Titre", "valeur": "Pichet (essai)" } },
		{ "texte": "On **enregistre**.", "engageante": true, "geste": { "action": "enregistrer" } }
	]
}
```

- `texte` : 150 caractères au plus, une idée par étape, `**gras**` possible. Le vocabulaire est celui du métier concerné.
- `groupe` : un code de la clé `groups` de la configuration, qui fixe l'ordre et les titres de la liste.
- `{{n}}` dans une valeur ou une cible est remplacé par l'heure de la lecture (hhmmss) : une leçon rejouée ne bute pas sur un numéro déjà pris.
- Une étape sans geste est une explication.

### Gestes

| Action | Paramètres | Effet |
|---|---|---|
| `menu` | `chemin` (liste), `attend` | ouvre le menu du haut, entrée après entrée, et clique la dernière |
| `montrer` | `cible`, `garder` | amène la cible à l'écran et l'entoure |
| `cliquer` | `cible`, `navigue`, `attend` | clique ; `navigue` attend la page suivante |
| `saisir` | `cible`, `valeur`, `loupe` | frappe lettre par lettre ; `loupe` agrandit le champ le temps de la saisie |
| `valider` | `cible`, `attend` | touche Entrée dans un champ : son formulaire est envoyé |
| `choisir` | `cible`, `valeur` | liste déroulante : une fausse liste est dessinée, puis la valeur est posée |
| `lier` | `bloc`, `lettres`, `choix`, `type` | relation d'une fiche : frappe, attente des propositions, choix, type de relation |
| `proposer` | `cible`, `lettres`, `choix` | champ à propositions hors d'une fiche (lecteur à la banque de prêt) |
| `cocher` | `cible` | coche une case |
| `media` | `bloc`, `fichier`, `vignette` | glisse une image du plugin (`assets/img/`) sur la zone des médias |
| `enregistrer` | | clique « Enregistrer », attend la page et le message |
| `attendre` | `cible` ou `ms` | attend qu'une cible soit là |
| `loupe` | `cible`, `facteur` | agrandit une zone ; sans cible, revient à la vue normale |
| `aller` | `page` | ouvre une adresse de l'application dans le cadre |

Le moteur attend que la cible soit prête avant d'agir : pas de délai fixe.

### Cibles

Une cible se nomme, elle ne se désigne jamais par sa position.

| Cible | Élément |
|---|---|
| `champ:Libellé` | premier champ de la rubrique de ce libellé ; `champ:Libellé#2` le second ; `champ:Libellé\|select` sa liste |
| `bloc:Libellé` | la rubrique entière |
| `bouton:Texte` | bouton de l'application |
| `lien:Texte` | lien de ce texte exact ; `lien~Texte` lien qui le contient |
| `onglet:Texte` | écran du formulaire, dans la colonne de gauche |
| `ligne:Texte` | ligne de tableau dont l'en-tête dit ce texte ; `ligne:Texte\|select` sa liste |
| `texte~Texte` | l'élément qui affiche ce texte, et le moins d'autre chose |
| `nom:name` | champ par son attribut `name` |
| `css:sélecteur` | en dernier recours |

La comparaison ignore la casse, les accents et les espaces.

## Ce que cette version ne fait pas

Par rapport au cahier des charges de la visite guidée, restent à faire :

- le mode exercice (consigne, résultat attendu, « Montrez-moi ») : seule la démonstration existe ;
- le retour en arrière : « Précédent » est inactif ;
- la remise à zéro de l'instance et le verrou « une personne à la fois » : les fiches créées par une leçon restent dans la base ;
- le repérage des champs par leur code CollectiveAccess : les rubriques sont repérées par leur libellé ;
- les fichiers de tournage (texte, sous-titres, repères) et l'automate de contrôle nocturne.

Les leçons sont écrites en JSON, et non en YAML comme l'esquissait le cahier des charges : PHP le lit sans dépendance.

L'image `assets/img/pichet.jpg` est une réduction d'une photographie placée sous licence CC0 sur Wikimedia Commons (« Pichet au décor de rinceaux et d'inscription », musée du Louvre, arts de l'Islam, OA 6170, photographie de Shonagon).
