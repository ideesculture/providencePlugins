# emplacements — widget de tableau de bord

Affiche, sur le tableau de bord de Providence, le navigateur hiérarchique des **emplacements de stockage**
(`ca_storage_locations`) : on descend dans l'arborescence des lieux de conservation sans quitter l'accueil, et le
nom d'un emplacement ouvre sa fiche. Un lien « Agrandir » déploie le navigateur sur toute la largeur de la page.

C'est un **widget**, pas un plugin : il s'installe dans `app/widgets/`, pas dans `app/plugins/`.

## Installation

```bash
cp -r widgets/emplacements /chemin/vers/providence/app/widgets/
```

Puis, sur le tableau de bord, « Modifier le tableau de bord » → « Ajouter un widget » → **Emplacements**.
`conf/emplacements.conf` porte la clé `enabled` (1 par défaut).

## Origine et état

Écrit pour CollectiveAccess 1.7 (fichiers datés de mars 2023) à partir du widget `links` du cœur et de la page de
parcours des emplacements, puis **réécrit en décembre 2026 pour ne plus dépendre de l'instance** :

- les adresses sont calculées par `caNavUrl()` et `getAssetsUrlPath()` : le widget fonctionne que la gestion soit
  servie sous `/gestion`, à la racine ou sous un autre chemin ;
- il ne recharge plus les 42 scripts et feuilles de style de la 1.7 (17 n'existent plus en 2.0). Le navigateur
  hiérarchique du cœur est déclaré par `AssetLoadManager::register('hierBrowser')` ; la vue ne va le chercher
  elle-même que si le widget vient d'être ajouté sans rechargement de la page ;
- « Agrandir » déplace le navigateur en tête de page au lieu d'en poser une copie, qui perdait ses gestionnaires de
  clic ; on revient au tableau de bord en rechargeant la page ;
- plusieurs exemplaires du widget peuvent cohabiter (identifiant propre à chacun) ; les restes du widget d'origine
  (`linksWidget`, recherche et bascule d'une page qui n'existe pas ici, bloc `<style>` non refermé) sont retirés.

Éprouvé le 24/12/2026 dans un navigateur, sur une installation neuve de CollectiveAccess 2.0.12 (PHP 8.4) servie
sous `/intranet/ca` et non sous `/gestion` : le widget s'ajoute au tableau de bord, charge l'arborescence, descend d'un
niveau au clic sur la flèche, ouvre la fiche au clic sur le nom, et reste actif une fois agrandi — sans erreur
JavaScript ni requête en échec, et sans recharger une seule bibliothèque. Non essayé sous CollectiveAccess 1.7.

Usage : la **flèche** d'un emplacement déploie le niveau suivant ; son **nom** ouvre sa fiche.

Aucun réglage, aucune action de rôle : tout utilisateur qui accède au tableau de bord peut l'ajouter. Les
emplacements affichés sont ceux que les requêtes `lookup/StorageLocation` du cœur rendent à cet utilisateur.
