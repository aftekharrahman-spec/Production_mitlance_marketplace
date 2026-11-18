<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deployment_logs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger_source', 32)->default('cli')->index();
            $table->string('environment', 32)->default('production');
            $table->string('branch', 64)->default('main');
            $table->string('commit_sha', 64)->nullable();
            $table->string('commit_message', 255)->nullable();
            $table->string('actor', 120)->nullable();
            $table->string('status', 24)->default('running')->index();
            $table->json('migrations_ran')->nullable();
            $table->unsignedInteger('migrations_count')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->longText('output_log')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deployment_logs');
    }
};
