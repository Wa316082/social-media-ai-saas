<?php

namespace App\Domain\Social\Providers;

/**
 * Instagram connects through the SAME Facebook app and the same Page
 * picker as Facebook — there is no standalone Instagram OAuth login in
 * this module. The only difference is the scope set (instagram_basic +
 * instagram_content_publish) and that the picked Page MUST have a linked
 * Instagram business account; the connected account id is that IG
 * business account id, and the stored token is the Page token.
 *
 * Everything else (long-lived exchange, /me/accounts, revocation) is the
 * Facebook flow, inherited unchanged.
 */
class InstagramProvider extends FacebookProvider
{
    //
}
