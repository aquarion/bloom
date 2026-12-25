<?php

namespace App\Socialite\Bluesky;

use Laravel\Socialite\Two\User;

class BlueskyUser extends User
{
    /** For the app to keep, in its SessionStore. */
    public BlueskySession $session;
}
