<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Passport 13 validates client secrets with Hash::check(), while clients created
     * on 6.0.x were stored as plain text. Hash them in place so those clients keep
     * working with the exact same secret they already have.
     */
    public function up(): void
    {
        if (!Schema::hasTable('oauth_clients')) {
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
    }
};
