<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 30)->nullable()->unique()->after('name');
            $table->string('avatar_path')->nullable()->after('password');
            $table->string('headline', 120)->nullable()->after('avatar_path');
            $table->char('country_code', 2)->nullable()->after('headline');
            $table->string('timezone', 64)->default('UTC')->after('country_code');
            $table->string('locale', 10)->default('en')->after('timezone');
            $table->string('currency', 3)->default('USD')->after('locale');
            $table->boolean('is_staff')->default(false)->index()->after('currency');
            $table->string('active_mode', 10)->default('buyer')->after('is_staff');
            $table->string('status', 20)->default('active')->index()->after('active_mode');
            $table->timestamp('last_seen_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropIndex(['is_staff']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'username', 'avatar_path', 'headline', 'country_code', 'timezone',
                'locale', 'currency', 'is_staff', 'active_mode', 'status', 'last_seen_at',
            ]);
        });
    }
};
