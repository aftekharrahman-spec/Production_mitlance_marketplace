<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id', 64)->nullable()->unique()->after('email_verified_at');
            $table->string('auth_provider', 24)->default('email')->index()->after('google_id');
            $table->string('referral_code', 24)->nullable()->unique()->after('auth_provider');
            $table->foreignId('referred_by_user_id')->nullable()->after('referral_code')->constrained('users')->nullOnDelete();
            $table->timestamp('terms_accepted_at')->nullable()->after('referred_by_user_id');
            $table->string('signup_ip', 45)->nullable()->after('terms_accepted_at');
            $table->string('registration_source', 32)->default('web')->after('signup_ip');
        });

        Schema::create('registration_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email', 255)->index();
            $table->string('username', 40)->nullable();
            $table->string('intent', 16)->default('buyer');
            $table->string('provider', 24)->default('email');
            $table->char('country_code', 2)->nullable();
            $table->unsignedBigInteger('referred_by_user_id')->nullable()->index();
            $table->string('status', 24)->default('completed')->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_events');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by_user_id');
            $table->dropUnique(['google_id']);
            $table->dropIndex(['auth_provider']);
            $table->dropUnique(['referral_code']);
            $table->dropColumn([
                'google_id',
                'auth_provider',
                'referral_code',
                'terms_accepted_at',
                'signup_ip',
                'registration_source',
            ]);
        });
    }
};
