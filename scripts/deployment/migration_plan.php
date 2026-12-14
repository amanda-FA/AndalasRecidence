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
        '2026_12_14_000001_remove_registration_room_allocation' => '6e66a5cf9b30b957e23b7e819cc6c5fe22a350f6ba2478dd3ae4fe0bcbeae859',
        '2026_12_14_000002_separate_housing_plans_and_handover' => '3a2403db8e30a94ce9ed7fb30099d5dc34dc70fbf7ca4415f3c836875c10c680',
        '2026_12_14_000003_add_housing_unit_snapshot' => '74a5dd62ddaafb4115db39b14c750be3799e9f05ba1a61ab1028742d091eb4f8',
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
