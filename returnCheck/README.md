# returnCheck

Un écran pour pointer les objets revenus d'un dossier (prêt sortant, restauration en atelier extérieur).

Sur la fiche du dossier, le bouton « Pointer les retours » ouvre la liste de ses objets. Pour chacun : une case « revenu », la date, l'emplacement de rangement et un état rapide (rien à signaler, à examiner). **Une seule validation** :

- écrit la date de retour sur la relation entre le dossier et chaque objet ;
- range l'objet dans l'emplacement choisi, à la date du retour ;
- crée le mouvement, relié aux objets, aux emplacements et au dossier ;
- prépare les constats de retour des objets pointés, si le plugin `recordChain` est actif ;
- note « à examiner » sur la relation quand l'état rapide le dit ;
- sur demande, fait de l'emplacement de rangement l'emplacement habituel de l'objet.

## Douchette

Le champ en haut de l'écran reçoit un numéro d'objet suivi d'Entrée, ce que fait un lecteur de codes-barres : la ligne est cochée. Un numéro d'emplacement lu juste après renseigne l'emplacement de cette ligne.

## Mouvements suivis ou non

Le réglage « mouvements par type » du plugin `profileSetup` est respecté (clé `movements_off_var`). Quand les mouvements ne sont pas suivis pour le type du dossier, l'écran ne demande pas d'emplacement, ne crée pas de mouvement et n'écrit que les dates. Quand ils le sont, l'emplacement est obligatoire.

## Configuration

`conf/returnCheck.conf`, surchargé clé par clé par `conf/local/returnCheck.conf` : les dossiers concernés (`files`), les champs de la relation, l'enchaînement de constats à lancer, le type et le numéro du mouvement. Aucun type ni champ n'est écrit dans le code.

## Installation

1. Lier le dossier dans `app/plugins/`.
2. `conf/local/returnCheck.conf` avec au minimum `enabled = 1`.
3. Donner le droit `can_check_returns` aux rôles concernés. La case « emplacement habituel » demande en plus `can_set_home_location_ca_objects`, les constats `can_use_record_chains`.

## Limites

- Un retour pointé ne s'annule pas depuis cet écran : on efface la date sur la relation, dans la fiche du dossier.
- Un seul mouvement est créé par validation, daté du dernier retour pointé.
- La liste des emplacements est une liste déroulante (3 000 au plus) ; pas de saisie hors ligne.
