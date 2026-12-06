<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAuditLogsTable extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('actor_id')->nullable();
                $table->string('actor_name', 255)->nullable();
                $table->string('action', 64);
                $table->string('target_type', 64)->nullable();
                $table->string('target_id', 64)->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->text('detail')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['action', 'created_at']);
                $table->index(['actor_id', 'created_at']);
                $table->index('created_at');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('audit_logs');
    }
}
