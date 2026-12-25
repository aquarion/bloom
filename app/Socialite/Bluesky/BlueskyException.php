<?php

namespace App\Socialite\Bluesky;

use RuntimeException;

/**
 * Something about the account, its servers or their answers means sign-in can't go ahead.
 */
class BlueskyException extends RuntimeException {}
