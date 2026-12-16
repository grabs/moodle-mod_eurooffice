moodle-mod_eurooffice
====================

Changes
-------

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
