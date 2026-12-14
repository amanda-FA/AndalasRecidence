<?php

// Exact reviewed migration inventory; never accepts arbitrary paths or SQL.
function delivery_schema_plan(array $metadata, ?int $now = null): array
{
    $plan = $metadata['database_plan'] ?? null;
    if ($plan === null) return [];
    if (!is_array($plan) || ($plan['id'] ?? '') !== 'housing-20261214') {
        throw new RuntimeException('Unknown database release plan.');
    }
    $expected = [
        '2026_12_13_000002_remove_period_category_json' => '5eba0665eb47825a5967833066e18789998514eeac519c4b69523eca40a131c5',
        '2026_12_14_000001_remove_registration_room_allocation' => 'c66cdca69445943a1543d40a32732a18e34c26596591c427af34f9ea92a2191d',
        '2026_12_14_000002_separate_housing_plans_and_handover' => '3a2403db8e30a94ce9ed7fb30099d5dc34dc70fbf7ca4415f3c836875c10c680',
        '2026_12_14_000003_add_housing_unit_snapshot' => '5a4347171a3e321ed4801a2f14b343f12cefdd94d11556bd32a9e8aae6a9f822',
        '2026_12_14_000004_separate_facility_types_and_inventory' => '5796a8cb9fd7450ad0df302767d648bfca5766b37a6ed4db5656d6be2ff3736e',
        '2026_12_14_000005_remove_room_type_price' => '3f560adcc5b5faeccf2ef74f8a2a437f5bf3bdd1dd6ad9afdbebd199325c7d9c',
    ];
    if (($plan['migration_hashes'] ?? null) !== $expected
        || ($plan['writers_confirmed'] ?? false) !== true
        || ($plan['web_max_execution_time'] ?? null) !== 300
        || ($plan['web_max_input_time'] ?? null) !== 240
        || !is_int($plan['writers_checked_at'] ?? null)) {
        throw new RuntimeException('Database plan or writer evidence is invalid.');
    }
    $age = ($now ?? time()) - $plan['writers_checked_at'];
    if ($age < 0 || $age > 900) throw new RuntimeException('Writer evidence is stale.');
    foreach ($expected as $name => $hash) {
        if (($metadata['migration_hashes'][$name] ?? null) !== $hash) {
            throw new RuntimeException('Approved migration hash differs.');
        }
    }
    return $expected;
}
