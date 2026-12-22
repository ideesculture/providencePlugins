# BatchInterstitial

Modification en lot des **données portées par la relation** entre un objet et sa
localisation (`ca_objects_x_storage_locations`), à partir d'un lot d'objets.

CollectiveAccess appelle *interstitielles* les données qui ne vivent ni sur
l'objet ni sur la localisation, mais sur le lien entre les deux : statut de la
localisation, dépositaire, inspection. L'éditeur de lot standard ne les atteint
pas, puisqu'il ne travaille que sur les enregistrements. Ce plugin ajoute un
écran qui les prend en charge.

## Ce qu'il fait

Depuis un lot d'objets, l'écran liste les localisations rattachées et permet de
porter en une fois, sur toutes les relations retenues :

- le **statut de la localisation**,
- le **dépositaire**,
- l'**inspection**.

Chaque champ a son propre mode : remplacer la valeur, la laisser telle quelle,
ou l'effacer — réglé séparément, pour qu'une modification de statut n'écrase pas
un dépositaire renseigné.

## Pose

Déposer le répertoire dans `app/plugins/`, puis activer :

    # app/plugins/BatchInterstitial/conf/batchinterstitial.conf
    enabled = true

Pour surcharger la configuration sans toucher au plugin, créer
`conf/local/batchinterstitial.conf` : il est lu en priorité.

## Accès

Le contrôleur renvoie vers l'écran d'erreur `2320` quand l'utilisateur n'a pas
les droits requis. Vérifier les droits de lot avant de signaler un
dysfonctionnement.

## Compatibilité

Providence **2.0.12**, PHP 8.4. Étend `BaseApplicationPlugin`.
