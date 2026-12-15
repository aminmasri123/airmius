<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class PrivacyRecordOwner
{
    /** A verified email can match a guest record, never another account's record. */
    public static function matches(User $user, string $emailColumn, string $userColumn = 'user_id'): Closure
    {
        return static function (Builder|QueryBuilder $query) use ($user, $emailColumn, $userColumn): void {
            $query->where($userColumn, $user->getKey());
            if ($email = self::verifiedEmail($user)) {
                $query->orWhere(fn ($guest) => $guest->whereNull($userColumn)->where($emailColumn, $email));
            }
        };
    }

    public static function verifiedEmail(User $user): ?string
    {
        return $user->hasVerifiedEmail() && filled($user->email) ? mb_strtolower(trim($user->email)) : null;
    }
}
