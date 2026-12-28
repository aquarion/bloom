<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `reduce_motion` was a boolean defaulting to false, so false is
     * indistinguishable from "never chose" and becomes 'system' (follow the
     * OS). true becomes 'on'.
     */
    public function up(): void
    {
        $this->convert(['true' => 'on', 'false' => 'system']);
    }

    /**
     * Reverse the migrations.
     *
     * 'off' has no boolean equivalent and collapses to false.
     */
    public function down(): void
    {
        $this->convert(['on' => true, 'system' => false, 'off' => false]);
    }

    /**
     * @param  array<string, string|bool>  $map
     */
    private function convert(array $map): void
    {
        DB::table('users')->whereNotNull('feed_preferences')->orderBy('id')->chunkById(100, function ($users) use ($map) {
            foreach ($users as $user) {
                $prefs = json_decode($user->feed_preferences, true);

                if (! is_array($prefs) || ! array_key_exists('reduce_motion', $prefs)) {
                    continue;
                }

                $key = is_bool($prefs['reduce_motion']) ? ($prefs['reduce_motion'] ? 'true' : 'false') : $prefs['reduce_motion'];

                if (! array_key_exists($key, $map)) {
                    continue;
                }

                $prefs['reduce_motion'] = $map[$key];

                DB::table('users')->where('id', $user->id)->update(['feed_preferences' => json_encode($prefs)]);
            }
        });
    }
};
