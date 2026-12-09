<?php
namespace Tests\NonFunctional\Support;
class Registry
{
    public static function cases(string $requirement, ?string $group = null): array
    {
        $all = json_decode(file_get_contents(__DIR__.'/../case-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        $result = [];
        foreach ($all as $case) if ($case['requirement'] === $requirement && ($group === null || $case['group'] === $group)) $result[$case['id']] = [$case];
        return $result;
    }
}
