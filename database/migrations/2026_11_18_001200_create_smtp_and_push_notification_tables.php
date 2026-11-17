<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('endpoint');
            $table->string('endpoint_hash', 64)->unique();
            $table->text('public_key');
            $table->text('auth_token_encrypted');
            $table->string('content_encoding', 20)->default('aes128gcm');
            $table->string('device_label', 120)->nullable();
            $table->string('browser_name', 40)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('failure_count')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('last_pushed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_active']);
        });

        Schema::create('push_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->text('body');
            $table->string('action_url', 255)->default('/dashboard');
            $table->string('icon_url', 255)->nullable();
            $table->string('audience_type', 32)->default('all_subscribed');
            $table->json('audience_filter')->nullable();
            $table->json('channels');
            $table->string('urgency', 16)->default('normal');
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('target_count')->default(0);
            $table->unsignedInteger('delivered_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedInteger('in_app_count')->default(0);
            $table->unsignedInteger('email_count')->default(0);
            $table->timestamps();
        });

        Schema::create('mail_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->string('mailer', 32);
            $table->string('recipient_email', 160)->index();
            $table->string('subject', 200);
            $table->string('category', 50)->default('system')->index();
            $table->string('status', 16)->default('sent')->index();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->text('error_message')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_delivery_logs');
        Schema::dropIfExists('push_campaigns');
        Schema::dropIfExists('push_subscriptions');
    }
};
