<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('display_name', 80);
            $table->string('tagline', 80)->nullable();
            $table->text('bio')->nullable();
            $table->string('level', 20)->default('new')->index();
            $table->json('languages')->nullable();
            $table->json('education')->nullable();
            $table->json('certifications')->nullable();
            $table->json('portfolio_urls')->nullable();
            $table->string('availability_status', 20)->default('available');
            $table->unsignedSmallInteger('response_time_minutes')->nullable();
            $table->decimal('completion_rate', 5, 2)->default(100.00);
            $table->decimal('on_time_rate', 5, 2)->default(100.00);
            $table->decimal('rating_avg', 3, 2)->nullable();
            $table->unsignedInteger('reviews_count')->default(0);
            $table->unsignedInteger('completed_orders_count')->default(0);
            $table->unsignedTinyInteger('onboarding_step')->default(1);
            $table->timestamp('onboarding_completed_at')->nullable();
            $table->boolean('is_pro_verified')->default(false);
            $table->timestamps();
        });

        Schema::create('seller_skill', function (Blueprint $table) {
            $table->foreignId('seller_profile_id')->constrained('seller_profiles')->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained('skills')->cascadeOnDelete();
            $table->string('experience_level', 20)->default('intermediate');
            $table->timestamps();

            $table->primary(['seller_profile_id', 'skill_id']);
        });

        Schema::create('phone_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('country_dial_code', 8);
            $table->string('phone_number', 24);
            $table->string('code_hash');
            $table->timestamp('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('verified_at')->nullable()->index();
            $table->timestamps();

            $table->index(['user_id', 'verified_at']);
        });

        Schema::create('kyc_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('document_type', 30);
            $table->string('document_number_last4', 4);
            $table->text('document_number_encrypted');
            $table->char('country_code', 2);
            $table->string('front_path');
            $table->string('back_path')->nullable();
            $table->string('selfie_path');
            $table->string('status', 20)->default('pending')->index();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('tax_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('tax_classification', 20)->default('individual');
            $table->string('legal_name', 120);
            $table->char('country_code', 2);
            $table->string('tax_id_last4', 4);
            $table->text('tax_id_encrypted');
            $table->string('address_line1', 180);
            $table->string('city', 80);
            $table->string('postal_code', 24);
            $table->boolean('is_us_person')->default(false);
            $table->timestamp('w8_certified_at');
            $table->timestamps();
        });

        Schema::create('payout_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('label', 80);
            $table->string('currency', 3)->default('USD');
            $table->string('masked_account', 60);
            $table->text('details_encrypted');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_verified')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_methods');
        Schema::dropIfExists('tax_profiles');
        Schema::dropIfExists('kyc_verifications');
        Schema::dropIfExists('phone_verifications');
        Schema::dropIfExists('seller_skill');
        Schema::dropIfExists('seller_profiles');
    }
};
