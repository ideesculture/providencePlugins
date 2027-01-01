# deleteGuard

Records that must not be deleted while something depends on them.

CollectiveAccess asks plugins nothing before a deletion (its `DeleteItem` hook is called once the record is gone). This plugin stands in front of the "Delete" action of the record editors: a guarded record sends the user back to it with the reason, and nothing is deleted.

## Rules

The rules are read from `conf/deleteGuard.conf` (key `rules`), each for one table. As delivered:

| Rule | A record is kept when |
|---|---|
| `loan_gone` | the loan has left and is not back |
| `object_on_loan` | the object is on such a loan |
| `copy_out` | the record, or one of its copies, is out on a native library loan |
| `in_reading_room` | the record, or one filed under it, is in the reading room (`consultation` plugin) |
| `in_register` | the object is entered in the inventory register (`museesDeFrance` plugin) |

A rule naming an element, a table or a type the installation does not have is skipped: the plugin can be enabled on any profile.

Before the confirmation of any deletion, the number of records filed under the record, which go with it, is announced (`announce_children`).

## Rights

`can_delete_guarded_records` lets a role delete a guarded record all the same. Administrators hold every right.

## Settings

Copy the keys to change into `conf/local/deleteGuard.conf` (not versioned). The plugin is delivered disabled: `enabled = 1` turns it on.

## Limits

Only the editors are guarded. A deletion made by a script or by the batch editor is not; such code may ask `deleteGuardPlugin::reason($t_record)`.
