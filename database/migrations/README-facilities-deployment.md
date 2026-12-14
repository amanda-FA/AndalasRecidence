# Facility migration: mandatory final deployment requirements

Applies to `2026_12_14_000004_separate_facility_types_and_inventory.php`.

Final deployment must not proceed until all requirements below have been verified:

1. Test the cumulative migrations and affected application flows on an isolated copy of the actual production database. Preserve inventory IDs/counts, labels, conditions, active flags, locations, and all report, repair-history, and inspection references. Resolve every preflight conflict using verified data; never invent mappings or locations.
2. Check the exact production database vendor and version. Verify enforcement of the scope/location CHECK constraints and the location foreign keys with ON UPDATE RESTRICT and ON DELETE RESTRICT on the matching database version. A version guard alone does not replace this compatibility test.
3. Create and verify a complete database backup immediately before the final migration. Verify that its contents are readable and complete, and rehearse restoration into a separate database.
4. Verify a documented recovery procedure for partial MySQL DDL failure, including matching application/database versions, responsible operator, commands, and restoration validation. Stop application writes during migration or recovery so restored data cannot silently discard newer business transactions.

MySQL DDL can commit implicitly. This migration intentionally refuses automatic down/rollback because the legacy schema cannot safely reconstruct all type/inventory mappings and labelled units. Recovery requires the verified backup and rehearsed restoration procedure; do not assume a normal migration rollback is sufficient.

These are release prerequisites only. No production access, backup, migration, recovery, or deployment has been performed as part of this local revision checkpoint.
