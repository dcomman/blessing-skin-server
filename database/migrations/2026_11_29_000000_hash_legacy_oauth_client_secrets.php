<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Passport 13 validates client secrets with Hash::check(), while clients created
 * on 6.0.x were stored in plain text (Passport 11 compared them directly). Without
 * this migration those clients can no longer exchange an authorization code for a
 * token — the hash check simply never matches.
 *
 * Existing secrets are hashed in place; users keep using the exact same value.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('oauth_clients')) {
            return;
        }

        DB::table('oauth_clients')
            ->whereNotNull('secret')
            ->chunkById(200, static function ($clients): void {
                foreach ($clients as $client) {
                    if (Hash::isHashed($client->secret)) {
                        continue;
                    }

                    DB::table('oauth_clients')
                        ->where('id', $client->id)
                        ->update(['secret' => Hash::make($client->secret)]);
                }
            });
    }

    /**
     * Irreversible: the plain-text secrets cannot be recovered from the hashes.
     */
    public function down(): void
    {
        //
    }
};
