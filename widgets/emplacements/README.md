# emplacements — widget de tableau de bord

Affiche, sur le tableau de bord de Providence, le navigateur hiérarchique des **emplacements de stockage**
(`ca_storage_locations`) : on descend dans l'arborescence des lieux de conservation sans quitter l'accueil, et la
flèche d'un emplacement ouvre sa fiche. Un lien « Agrandir » déploie le navigateur sur toute la largeur de la page.

C'est un **widget**, pas un plugin : il s'installe dans `app/widgets/`, pas dans `app/plugins/`.

## Installation

```bash
cp -r widgets/emplacements /chemin/vers/providence/app/widgets/
```

Puis, sur le tableau de bord, « Modifier le tableau de bord » → « Ajouter un widget » → **Emplacements**.
`conf/emplacements.conf` porte la clé `enabled` (1 par défaut).

## Origine et état

Fichiers datés de mars 2023. D'après ses en-têtes et les bibliothèques qu'il charge, il a été écrit pour
CollectiveAccess 1.7 à partir du widget `links` du cœur et de la page de parcours des emplacements. Il est versionné
ici **tel qu'il est installé en production**, sans retouche : les trois fichiers sont identiques à l'octet près.
Ce qu'il faut savoir avant de le poser ailleurs :

- **Racine de la gestion en dur.** Toutes les adresses commencent par `/gestion/` (`/gestion/index.php/lookup/StorageLocation/…`,
  `/gestion/assets/…`). Sur une instance dont la gestion est servie ailleurs, le navigateur reste vide.
- **Rechargement des bibliothèques du cœur.** La vue recharge 42 scripts et feuilles de style de la page de parcours
  de la 1.7. Sur une instance en CollectiveAccess 2.0, 17 d'entre eux n'existent plus (jQuery UI 1.9.2, CKEditor 4,
  video.js, DocumentViewer…) : mesuré en décembre 2026, chaque appel y est une requête perdue.
- **Libellés en dur**, en français, hors du mécanisme de traduction.
- Restes du widget d'origine : les en-têtes parlent de `linksWidget`, la clé de réglages finale aussi ; le bloc
  `<style>` de la vue n'est pas refermé.

Aucun réglage, aucune action de rôle : tout utilisateur qui accède au tableau de bord peut l'ajouter. Les
emplacements affichés sont ceux que les requêtes `lookup/StorageLocation` du cœur rendent à cet utilisateur.
