moodle-mod_eurooffice
====================

Changes
-------

### v1.1.4

* Fix: Shared static curl instance leaks HEAD options into the document download
* Fix: Privacy provider: wrong table in delete_data_for_users and incomplete export
* Fix: Privacy provider: does not export version files
* Fix: Version-history download tokens have no expiry
* Fix: get_version_file() declares stored_file but can return null
* Fix: Version numbers allocated with MAX()+1 race under concurrent saves
* Fix: Missing string identifiers
* Fix: Version restore mutates data through a read-type fragment and reuses addinstance
* Fix: Settings form copies the live document into an unused draft area
* Fix: Backups without user data still contain the shared document


### v1.1.3

* Fix: Local JWT signing secret sent to every viewer's browser in editor config.
* Fix: Document-server callback body is not authenticated.
* Fix: Editor-config fragment lacks view capability check and module binding.
* Fix: Outbound curl to document server keeps TLS peer verification off.
* Fix: State-changing GET in view.php without sesskey.
* Fix: Callback and avatar tokens never expire.
* Fix: get_instanceid() caches the first instance id for every context.
* Fix: Privacy provider declares user data but never exports or deletes it.
* Fix: moodle_exception thrown with non-existent string identifiers.
* Fix: Hardcoded English UI strings and undefined template variable.
* Fix: View and index events defined but never triggered.
* Fix: Admin settings: shared secret shown in clear, URL not validated.
* Fix: Read-only users cannot load documents.

### v1.1.1

* Fix: In lib.php add_instance() used $data while not defined.

### v1.1.0

* Feature: Document version history. Every save stores a new version in Moodle. The version history side panel in the editor lists all versions and any version can be restored.
* Feature: New setting "Maximum number of versions" to limit the kept versions per activity (the initial version is always kept).
* Fix: Version rotation now only deletes the oldest versions instead of all versions. Versions are bound to the activity instance id and are deleted together with the activity.
* Fix: Version restore now invalidates the access tokens of other open editors (resetcount is part of the token and incremented on restore), so concurrent editors can no longer overwrite the restored version and have to reload the document.
* Feature: Backup/restore now includes the version history (eurooffice_version records, version files and the current document file) and the resetcount field.

### v1.0.2

* Fix: Keep user profile data out of readable image tokens (#8)
* Fix: Use a profile visibility API available on supported Moodle versions (#9)

### v1.0.1

* Fix: Missing plugin license file (#1)
* Fix: Unauthenticated document callback trusts an unsigned user id and an unsigned request body (#2)
* Fix: Callback downloads a client-supplied URL on the server (#3)
* Fix: A failed download replaces the stored document with an empty file (#4)
* Fix: Editor configuration fragment does not check the view capability or bind the module to the context (#5)
* Fix: PARAM_RAW Security Risk (#7)

### v1.0.0

* First release
