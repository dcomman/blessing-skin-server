<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddOAuthProviderField extends Migration
{
    public function up()
    {
        // Laravel 11+ no longer auto-loads Passport's own migrations. On a
        // fresh install they run first (earlier timestamp), but a legacy
        // DB upgrading to 7.0.0 may already have oauth_clients without them.
        // Guard on table existence so migrate() never dies on a missing table.
        if (Schema::hasTable('oauth_clients') && !Schema::hasColumn('oauth_clients', 'provider')) {
            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->string('provider')->after('secret')->nullable();
            });
        }
    }
}
