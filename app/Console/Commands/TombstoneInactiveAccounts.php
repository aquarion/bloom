<?php

namespace App\Console\Commands;

use App\Mail\AccountTombstoned;
use App\Models\Tombstone;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class TombstoneInactiveAccounts extends Command
{
    protected $signature = 'accounts:tombstone-inactive';

    protected $description = 'Archive and delete accounts that have been inactive past the tombstone threshold.';

    public function handle(): int
    {
        $cutoff = now()->subDays(config('inactivity.tombstone_after_days'));
        $failures = 0;
        $tombstoned = 0;
        $skipped = 0;

        User::query()
            ->whereNotNull('last_active_at')
            ->where('last_active_at', '<=', $cutoff)
            ->with(['passkeys', 'socialAccounts'])
            ->eachById(function (User $user) use ($cutoff, &$failures, &$tombstoned, &$skipped) {
                try {
                    if ($this->tombstone($user, $cutoff)) {
                        $tombstoned++;
                    } else {
                        $skipped++;
                    }
                } catch (Throwable $e) {
                    $failures++;
                    Log::error('Failed to tombstone inactive account', [
                        'user_id' => $user->id,
                        'exception' => $e->getMessage(),
                    ]);
                }
            });

        $this->info("Tombstoned {$tombstoned} account(s), {$failures} failure(s).");

        if ($skipped > 0) {
            $this->info("Skipped {$skipped} account(s) that were used or deleted during the run.");
        }

        if ($failures > 0) {
            $this->error("{$failures} account(s) failed to tombstone. Check logs for details.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Returns false, leaving the account alone, if the user came back or deleted
     * their account after being selected for archiving.
     */
    private function tombstone(User $user, CarbonInterface $cutoff): bool
    {
        $name = $user->name;
        $email = $user->email;
        $userId = $user->id;

        $archived = DB::transaction(function () use ($user, $cutoff): bool {
            $isStillInactive = User::query()
                ->whereKey($user->id)
                ->where('last_active_at', '<=', $cutoff)
                ->lockForUpdate()
                ->first() !== null;

            if (! $isStillInactive) {
                return false;
            }

            $archivedPasskeys = $user->passkeys->map(fn ($passkey) => [
                'credential_id' => $passkey->credential_id,
                'public_key' => $passkey->public_key,
                'sign_count' => $passkey->sign_count,
                'transports' => $passkey->transports,
                'name' => $passkey->name,
            ])->all();

            $archivedSocialAccounts = $user->socialAccounts
                ->map(fn ($account) => $account->toArchive())
                ->all();

            $user->cancelSubscription();

            Tombstone::updateOrCreate(['email_hash' => Tombstone::hashEmail($user->email)], [
                'name' => $user->name,
                'schema_version' => Tombstone::CURRENT_SCHEMA_VERSION,
                'archived_passkeys' => $archivedPasskeys,
                'archived_social_accounts' => $archivedSocialAccounts,
                'original_user_id' => $user->id,
                'tombstoned_at' => now(),
            ]);

            $user->delete();

            return true;
        });

        if (! $archived) {
            return false;
        }

        try {
            Mail::to($email)->send(new AccountTombstoned($name));
        } catch (Throwable $e) {
            // Log but do not re-throw — the archive already committed, so this must not
            // be attributed as a tombstoning failure. Only the notification failed to send.
            Log::error('Account tombstoned but notification email failed to send', [
                'user_id' => $userId,
                'exception' => $e->getMessage(),
            ]);
        }

        return true;
    }
}
