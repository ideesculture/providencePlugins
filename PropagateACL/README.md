# PropagateACL

Plugin Providence (CollectiveAccess 2.0) qui ajoute, sur l'écran **Contrôle d'accès** d'un objet, deux boutons sous chaque exception d'accès utilisateur ou groupe :

- **Propager les droits** : applique la même exception (même niveau d'accès) à tous les descendants hiérarchiques de l'objet, récursivement. Une exception existante du même utilisateur ou groupe sur un descendant est remplacée.
- **Supprimer cette exception** : retire l'exception de l'objet et de tous ses descendants.

Les entrées créées dans `ca_acl` portent `notes = 'propagated'` et `inherited_from_row_id` = l'objet d'origine.

La copie de l'ACL du parent à la création d'un enfant n'est plus faite par le plugin : CollectiveAccess 2.0 l'assure nativement (`ca_objects_acl_inherit_from_parent_default` dans `app.conf`).

## Installation

```bash
cp -r PropagateACL /chemin/vers/providence/app/plugins/
```

## Configuration

Le plugin est **désactivé par défaut**. Pour l'activer, copier `conf/propagateACL.conf` vers `conf/local/propagateACL.conf` (non versionné) et mettre `enabled = 1`.

## Sécurité

- Les deux actions ne s'exécutent qu'en **POST** (`POST_ONLY_ACTIONS`) avec le jeton CSRF de la session.
- L'utilisateur doit avoir le droit `can_change_acl_ca_objects` et pouvoir enregistrer l'objet (`isSaveable`).
- Requêtes SQL paramétrées.
