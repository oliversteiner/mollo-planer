<?php

namespace App\Core\Identity;

use Illuminate\Support\Facades\DB;

/** The logins of applications of one person (the OAuth server): ending all of them at once. */
final class OAuthTokens
{
    /**
     * Revokes the access tokens, the refresh tokens that belong to them and the codes that wait for their exchange.
     *
     * @return int how many access tokens were still valid
     */
    public static function revokeAll(int|string $userId): int
    {
        return DB::transaction(function () use ($userId): int {
            $tokens = DB::table('oauth_access_tokens')->where('user_id', $userId);

            DB::table('oauth_auth_codes')->where('user_id', $userId)->update(['revoked' => true]);
            DB::table('oauth_refresh_tokens')->whereIn('access_token_id', (clone $tokens)->select('id'))->update(['revoked' => true]);

            return $tokens->where('revoked', false)->update(['revoked' => true]);
        });
    }
}
