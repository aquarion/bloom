<?php

namespace App\Console\Commands;

use App\Socialite\Bluesky\SigningKey;
use Illuminate\Console\Command;

class GenerateBlueskyOAuthKey extends Command
{
    protected $signature = 'bluesky:oauth-key';

    protected $description = 'Create a private key for Bluesky OAuth, to put in the environment';

    public function handle(): int
    {
        $this->line('BLUESKY_OAUTH_PRIVATE_KEY='.base64_encode(SigningKey::generate()->toPem()));

        return self::SUCCESS;
    }
}
