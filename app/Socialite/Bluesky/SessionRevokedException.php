<?php

namespace App\Socialite\Bluesky;

/**
 * The server has ended the session, so the person has to sign in again.
 */
class SessionRevokedException extends BlueskyException {}
