# batchGuard

Un droit distinct pour le changement de type **en masse**.

CollectiveAccess n'a qu'un droit, `can_change_type_<table>`, pour changer le type d'une fiche et pour
changer le type de toutes les fiches d'un ensemble (modification par lot). Ce plugin ajoute le droit
`can_batch_change_type` : sans lui, la demande de changement de type d'une sélection est refusée ; le
changement de type d'une fiche à la fois reste régi par le droit d'origine.

## Installation

1. Lier le dossier dans `app/plugins/` et créer `conf/local/batchGuard.conf` avec `enabled = 1`.
2. Donner le droit « Peut changer le type d'une sélection de fiches » aux rôles qui gardent le
   changement en masse (l'administrateur l'a d'office).

Le cœur de Providence n'est pas modifié : le plugin intervient avant l'exécution de la requête
`batch/Editor/ChangeType`.
