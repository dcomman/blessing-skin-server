<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTextureRatingsTable extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('texture_ratings')) {
            Schema::create('texture_ratings', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('tid');
                $table->unsignedInteger('uid');
                $table->unsignedTinyInteger('rating');
                $table->timestamps();

                $table->unique(['tid', 'uid']);
                $table->index('tid');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('texture_ratings');
    }
}
