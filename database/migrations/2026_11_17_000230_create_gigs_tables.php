<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gigs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('service_type_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('title', 80);
            $table->string('slug', 120);
            $table->longText('description_html')->nullable();
            $table->text('description_text')->nullable();
            $table->boolean('has_three_packages')->default(true);
            $table->string('status', 30)->default('draft')->index();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('originality_declared_at')->nullable();
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->json('completed_steps')->nullable();
            $table->unsignedInteger('min_price_cents')->nullable()->index();
            $table->unsignedBigInteger('impressions_count')->default(0);
            $table->unsignedBigInteger('clicks_count')->default(0);
            $table->unsignedInteger('orders_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['user_id', 'slug']);
            $table->index(['status', 'category_id']);
            $table->index(['status', 'subcategory_id']);
        });

        Schema::create('gig_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gig_id')->constrained('gigs')->cascadeOnDelete();
            $table->string('tier', 15); // basic | standard | premium
            $table->string('name', 35);
            $table->string('description', 100);
            $table->unsignedSmallInteger('delivery_days');
            $table->unsignedTinyInteger('revisions')->nullable(); // null = Unlimited
            $table->unsignedInteger('price_cents');
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['gig_id', 'tier']);
        });

        Schema::create('gig_metadata_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gig_id')->constrained('gigs')->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained('gig_metadata_attributes')->cascadeOnDelete();
            $table->foreignId('option_id')->constrained('gig_metadata_options')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['gig_id', 'attribute_id', 'option_id']);
        });

        Schema::create('gig_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gig_id')->constrained('gigs')->cascadeOnDelete();
            $table->string('tag', 20);
            $table->string('slug', 25)->index();
            $table->timestamps();

            $table->unique(['gig_id', 'slug']);
        });

        Schema::create('gig_extras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gig_id')->constrained('gigs')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('package_tier', 15)->nullable();
            $table->string('title', 40);
            $table->string('description', 120)->nullable();
            $table->unsignedInteger('price_cents');
            $table->smallInteger('extra_days')->default(0);
            $table->boolean('is_enabled')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['gig_id', 'sort_order']);
        });

        Schema::create('gig_faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gig_id')->constrained('gigs')->cascadeOnDelete();
            $table->string('question', 100);
            $table->string('answer', 300);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['gig_id', 'sort_order']);
        });

        Schema::create('gig_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gig_id')->constrained('gigs')->cascadeOnDelete();
            $table->string('question', 400);
            $table->string('type', 25); // free_text | multiple_choice | file | url
            $table->json('options')->nullable();
            $table->boolean('allow_multiple')->default(false);
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['gig_id', 'sort_order']);
        });

        Schema::create('gig_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gig_id')->constrained('gigs')->cascadeOnDelete();
            $table->string('type', 10); // image | video | pdf
            $table->string('disk', 20)->default('public');
            $table->string('path');
            $table->string('thumbnail_path')->nullable();
            $table->string('original_name', 150);
            $table->string('mime_type', 80);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['gig_id', 'type', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gig_media');
        Schema::dropIfExists('gig_requirements');
        Schema::dropIfExists('gig_faqs');
        Schema::dropIfExists('gig_extras');
        Schema::dropIfExists('gig_tags');
        Schema::dropIfExists('gig_metadata_values');
        Schema::dropIfExists('gig_packages');
        Schema::dropIfExists('gigs');
    }
};
