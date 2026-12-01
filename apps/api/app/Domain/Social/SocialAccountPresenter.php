<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;

/**
 * The ONLY public shape of a social account. Tokens are never serialised
 * anywhere — not here, not in logs, not in Filament. Keep this list in
 * sync with the §1 contract: id, provider, provider_account_id, name,
 * username, avatar_url, status, scopes, expires_at, is_test,
 * connected_at (created_at), last_error.
 */
final class SocialAccountPresenter
{
    public static function toArray(SocialAccount $account): array
    {
        return [
            'id' => $account->getKey(),
            'provider' => $account->provider,
            'provider_account_id' => $account->provider_account_id,
            'name' => $account->name,
            'username' => $account->username,
            'avatar_url' => $account->avatar_url,
            'status' => $account->status,
            'scopes' => $account->scopes ?? [],
            'expires_at' => $account->expires_at?->toIso8601String(),
            'is_test' => (bool) $account->is_test,
            'connected_at' => $account->created_at?->toIso8601String(),
            'last_error' => $account->last_error,
        ];
    }

    /** @param iterable<SocialAccount> $accounts */
    public static function collection(iterable $accounts): array
    {
        $out = [];
        foreach ($accounts as $account) {
            $out[] = self::toArray($account);
        }

        return $out;
    }
}
