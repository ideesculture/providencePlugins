# documentTemplates

Documents de régie (convention de prêt, liste d'œuvres, dossier de constats…) produits à partir de
modèles Word que le musée prépare lui-même.

- Le modèle est un fichier `.docx`. Il reste la source : les champs sont écrits dans le fichier, que
  le musée peut continuer à corriger dans Word.
- Le modèle se dépose depuis l'interface. Chaque dépôt conserve les versions précédentes, et l'on peut
  remettre en service une version antérieure.
- Un éditeur visuel affiche le fichier Word comme une page : on choisit un champ dans la liste de
  gauche, on place le curseur, on clique sur « Insérer ici » (ou « Remplacer la sélection »).
- Le document se produit depuis la colonne de gauche d'une fiche, en PDF ou en Word.
- L'aperçu sur une vraie fiche est le PDF lui-même, produit par la même chaîne que le document final.

Aucun type, liste ou champ n'est écrit dans le code : un modèle nomme son genre de fiche et ses types,
ses champs nomment les champs de l'installation.

## Installation

1. Activer le plugin : créer `conf/local/documentTemplates.conf` avec `enabled = 1` (seules les clés à
   changer y figurent ; les autres gardent la valeur de `conf/documentTemplates.conf`).
2. Vider le cache (`caUtils clear-caches`), puis donner les droits aux rôles :
   - `can_use_document_templates` : produire un document depuis une fiche ;
   - `can_edit_document_templates` : créer, modifier et supprimer les modèles.
3. Ouvrir « Modèles de documents » (menu Outils par défaut, clé `menu`) et cliquer sur « Installer » :
   les quatre tables `plugin_doctpl_*` sont créées, sans toucher au reste de la base.
4. Pour le PDF : LibreOffice sur le serveur (`soffice`, cherché dans les emplacements habituels, ou clé
   `soffice_path`). Sans lui, les documents ne sortent qu'en Word. Les polices des modèles doivent être
   installées sur le serveur, sinon LibreOffice les remplace.
5. Pour les modèles « en arrière-plan » : la file de tâches de CollectiveAccess doit tourner
   (`caUtils process-task-queue` par cron, toutes les quelques minutes).

## Écrire un modèle

Un champ s'écrit entre doubles accolades, dans le texte, un tableau, un en-tête ou un pied de page.

| Dans le Word | Résultat |
| --- | --- |
| `{{ca_loans.idno}}` | Un champ de la fiche : genre de fiche, point, code du champ |
| `{{ca_objects.dimensions.dimensions_height}}` | Un sous-champ d'un conteneur |
| `{{ca_entities.preferred_labels}}` | Un champ des fiches liées, séparées par des virgules |
| `{{^ca_loans.idno (^ca_loans.type_id)}}` | Un modèle d'affichage de CollectiveAccess, tel quel (`<unit>`, `<ifdef>`… acceptés) |
| `{{repeat ca_objects}} … {{/repeat}}` | Une partie répétée pour chaque fiche liée |
| `{{image medium width=4cm}}` | L'image principale de la fiche (version `medium`, `large`… ; `width=` ou `height=`) |
| `{{today}}`, `{{user}}` | Date du jour, personne qui produit le document |
| `{{base}}` | Nom du système, tel que l'application l'affiche |
| `{{image logo width=4cm}}` | Logo des rapports de l'application (`branding` > `report` de `app.conf`) |
| `{{position}}` | Rang dans une partie répétée |

### Parties répétées

- Les deux repères dans la **même ligne de tableau** : la ligne est répétée (liste d'œuvres).
- Les deux repères dans deux lignes du même tableau : les lignes de l'une à l'autre sont répétées.
- Sinon : les **paragraphes** entre les deux repères sont répétés (une fiche par objet). Un paragraphe
  qui ne contient que le repère disparaît du document.
- Options : `relation=prete,expose` (types de relation), `type=tableau` (types de fiche),
  `sort=ca_objects.idno`, `direction=desc`, `where=ce_contexte:decrochage` (valeur d'un champ).
  `children=1` reprend aussi les fiches rangées sous la fiche principale (les objets des salles d'une
  exposition) ; un champ de la table principale est alors lu sur la fiche dont dépend la ligne (la salle).
  Dans l'éditeur visuel, un clic sur le repère d'une partie répétée ouvre ces options à gauche.
- Dans une partie répétée, un champ qui commence par le genre de fiche lié est lu sur la fiche liée,
  un champ qui commence par la table de relation (`ca_loans_x_objects.rel_valeur_objet`) est lu sur la
  relation elle-même, tout autre champ sur la fiche principale.
- **Descendants** : sur une fiche qui a des fiches rangées sous elle, `{{repeat ca_objects descendants=1}}` (avec la
  table de la fiche principale) répète la partie pour toute sa descendance, dans l'ordre de l'arborescence : c'est
  la forme d'un instrument de recherche d'archives. `{{level}}` donne la profondeur de la ligne (1 = juste sous la
  fiche principale), `{{indent}}` un retrait qui grandit avec elle. `type=file,item` ne garde que certains niveaux,
  `depth=3` arrête la descente.
  `{{branch}}` écrit un angle (└) devant une fiche rangée sous une autre fiche de la liste, rien au premier niveau.
  `indent=0.7cm` décale chaque paragraphe de la partie de cette longueur par niveau (un vrai retrait de
  paragraphe, qui tient sur toutes les lignes) ; `compact=1` retire un paragraphe resté vide, pour qu'un
  champ absent ne laisse pas de ligne blanche. Une liste en paragraphes se convertit en PDF bien plus vite
  qu'un tableau : 13 secondes pour 29 000 fiches, là où un tableau de même taille n'aboutit pas.
  La clé `pdf_max_descendants` (0 par défaut : aucune limite) permet de ne proposer qu'en Word un tel modèle
  sur une fiche qui a plus de fiches sous elle que ce nombre. Elle sert là où le modèle liste la descendance
  dans un tableau : la conversion d'un très long tableau en PDF prend un temps qui croît bien plus vite que
  le tableau (14 secondes pour 3 000 lignes, plus de 20 minutes pour 29 000).
- Les parties répétées ne s'emboîtent pas. Pour les fiches liées à une fiche répétée (l'objet d'un
  constat), utiliser un modèle d'affichage : `{{<unit relativeTo="ca_objects">^ca_objects.idno</unit>}}`.

### Ce que Word fait aux champs

Word découpe un texte tapé en plusieurs morceaux dès qu'on le corrige ou qu'on change sa mise en forme,
et remplace les guillemets droits par des guillemets courbes. Le plugin recolle les champs découpés et
rétablit les guillemets : un modèle rouvert dans Word, modifié et redéposé garde ses champs. Un champ
prend la mise en forme de son premier caractère.

Un champ peut aussi être un contrôle de contenu de Word dont la propriété « Balise » vaut `ca:` suivi
du champ (`ca:ca_loans.idno`) ; un contrôle `ca:repeat ca_objects` répète ce qu'il entoure.

## L'écran d'un modèle

- **Réglages** : nom, genre de fiche, types concernés, formats autorisés (PDF seul pour un document
  destiné à la signature), production en arrière-plan.
- **Test du modèle** : tous les champs trouvés dans le fichier, avec ceux qui ne sont pas reconnus
  (champ ou genre de fiche inconnu, partie répétée mal fermée). Ils restent vides dans les documents.
- **Aperçu sur une vraie fiche** : par identifiant, ou parmi les dernières fiches.
- **Versions** : téléchargement de chaque version, remise en service d'une version antérieure.

## L'éditeur visuel

Il travaille sur une copie du fichier en service. Rien ne change pour les utilisateurs tant qu'on n'a
pas cliqué sur « Enregistrer comme nouvelle version ».

- Clic dans le document : le curseur. Sélection de quelques mots : le bouton devient « Remplacer la
  sélection ». Double-clic sur un champ de la liste : insertion directe.
- Clic sur un champ posé : « Retirer ce champ ».
- « Répéter pour chaque … cette ligne de tableau » transforme la ligne où se trouve le curseur ;
  « une nouvelle partie ici » ajoute une partie vide sous le paragraphe. Dans une partie répétée, la
  liste de gauche propose les champs des fiches liées et ceux de la relation.
- « Annuler la dernière modification » revient d'un pas à chaque clic, jusqu'à vingt pas.

- On peut aussi glisser un champ de la liste et le déposer dans la page.
- En-têtes et pieds de page : les champs s'y posent et s'y retirent comme ailleurs ; les parties
  répétées n'y ont pas cours.

Limites : l'éditeur écrit des champs, pas du texte ; une sélection reste dans un seul paragraphe ; un
champ posé comme contrôle de contenu de Word y apparaît avec son texte d'exemple, pas comme un champ.
Près de tabulations, de numéros de page ou de caractères spéciaux, l'éditeur peut refuser un
emplacement plutôt que d'écrire au mauvais endroit : la modification se fait alors dans Word.

## Confidentialité

Un document ne montre jamais ce que les écrans cachent à la personne qui le demande. Un champ reste
vide dans le document quand :

- le niveau d'accès de la personne à ce champ est « aucun accès » (réglage des rôles) ;
- ou tous les écrans de saisie qui portent ce champ lui sont fermés.

Une ligne en fin de document nomme les champs laissés vides. Les fiches liées d'un type auquel la
personne n'a pas accès sont absentes des parties répétées.

Les champs portés par une relation n'ont pas de réglage d'accès propre : la clé `field_access_follows`
en rattache un à un champ qui en a un (la valeur d'un objet dans un prêt suit la valeur de l'objet).
Un document produit en arrière-plan applique les droits de la personne qui l'a demandé.

Le test d'un modèle (écran du modèle) signale aussi les types de relation et de fiche inconnus d'une partie
répétée, et note sous chaque champ réservé les rôles pour lesquels il restera vide.

## Documents longs

Un modèle marqué « en arrière-plan » n'est pas produit pendant que l'utilisateur attend : la demande
est mise en file, la tâche périodique de CollectiveAccess produit le document, et il se télécharge
dans « Modèles de documents », sous « Mes documents », pendant `keep_results_hours` heures. C'est la
forme prévue pour les documents qui réunissent beaucoup de fiches, par exemple tous les constats d'une
exposition : un modèle d'exposition dont le corps est une partie répétée sur les constats.

## Fichiers

| Fichier | Rôle |
| --- | --- |
| `lib/DocxMerger.php` | Remplit un `.docx` ; ne connaît pas CollectiveAccess |
| `lib/DocumentTemplatesResolver.php` | Donne les valeurs depuis une fiche ; vérifie les champs d'un modèle |
| `lib/DocxEditor.php` | Écrit dans le `.docx` les modifications de l'éditeur visuel |
| `lib/DocumentTemplatesConverter.php` | Conversion en PDF par LibreOffice |
| `lib/DocumentTemplatesGenerator.php` | Production d'un document, file des documents en arrière-plan |
| `lib/DocumentTemplatesStore.php` | Tables du plugin : modèles, versions, brouillons, demandes |
| `lib/DocumentTemplatesFields.php` | Liste des champs proposés par l'éditeur |
| `assets/thirdparty/` | docx-preview (Apache 2.0) et JSZip (MIT), embarqués : rien n'est chargé depuis l'extérieur |
