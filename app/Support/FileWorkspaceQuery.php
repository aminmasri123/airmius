<?php

namespace App\Support;

use Illuminate\Support\Str;

final class FileWorkspaceQuery
{
    /** A team or event URL may also carry a parent selected by the user. */
    public static function checkParents(array $data, array $scope): array
    {
        if (in_array($data['scope'] ?? null, ['team', 'event'], true)) {
            foreach (['club_id', 'team_id'] as $key) {
                if (isset($data[$key]) && $data[$key] !== '') {
                    abort_unless(is_numeric($data[$key]) && (int) $data[$key] === (int) $scope[$key], 404);
                }
            }
        }

        return $scope;
    }

    public static function normalize(string $search): string
    {
        $trimmed = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $search));

        return trim(Str::limit($trimmed, 200, ''));
    }

    public static function literalPattern(string $value): string
    {
        return '%'.Str::lower(str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value)).'%';
    }
}
