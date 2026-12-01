# bookCovers

Affiche la couverture d'un livre dans l'inspecteur de l'éditeur de Providence,
à partir de l'ISBN de la notice.

Deux sources, interrogées dans cet ordre :

1. **OpenLibrary** — `https://covers.openlibrary.org/b/isbn/<isbn>-M.jpg`
2. **Google Books** — en recours, si OpenLibrary ne connaît pas l'ISBN.

## Origine

Extrait du greffon `exemplaires` du CIVA, où la fonction était mêlée à des
éléments propres à ce client : formulaire « Ajouter un exemplaire »,
`type_id` codé en dur, liens vers `museesDeFrance`. Rien de tout cela ici.

Deux défauts de la version d'origine sont corrigés :

- la partie Google Books **ne faisait rien** : la boucle qui affecte la
  vignette était commentée, seule la couverture OpenLibrary s'affichait ;
- OpenLibrary renvoie une **image de 1 pixel** quand l'ISBN lui est inconnu,
  ce qui laissait un artefact dans l'inspecteur. L'image n'est désormais
  affichée que si elle a une taille plausible.

## Installation

Déposer le dossier dans `app/plugins/`, puis vérifier la configuration dans
`conf/book_covers.conf`. Une configuration locale placée dans
`conf/local/book_covers.conf` prime sur celle livrée.

Le point à régler en premier est `isbn_element` : il désigne l'élément qui
porte l'ISBN, qui n'est pas le même d'une instance à l'autre.

## Vie privée

Les deux requêtes partent du **navigateur de l'utilisateur**, pas du serveur :
OpenLibrary et Google voient donc l'adresse IP de la personne qui consulte la
notice, et l'ISBN consulté. Mettre `use_google_books = 0` pour ne garder
qu'OpenLibrary.
