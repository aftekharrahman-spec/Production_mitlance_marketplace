<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->cascadeOnDelete();
            $table->unsignedTinyInteger('level')->default(1)->index(); // 1: category, 2: subcategory, 3: service type
            $table->string('name', 80);
            $table->string('slug', 100)->unique();
            $table->string('icon', 50)->nullable();
            $table->string('description', 255)->nullable();
            $table->boolean('service_type_required')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name', 60);
            $table->string('slug', 80)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('gig_metadata_attributes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('slug', 80);
            $table->string('selection_type', 10)->default('multi'); // single | multi
            $table->boolean('is_required')->default(false);
            $table->unsignedTinyInteger('min_selections')->default(0);
            $table->unsignedTinyInteger('max_selections')->default(5);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['category_id', 'slug']);
        });

        Schema::create('gig_metadata_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attribute_id')->constrained('gig_metadata_attributes')->cascadeOnDelete();
            $table->string('label', 60);
            $table->string('slug', 80);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['attribute_id', 'slug']);
        });

        Schema::create('category_package_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('key', 50);
            $table->string('label', 80);
            $table->string('value_type', 15)->default('boolean'); // boolean | integer
            $table->unsignedSmallInteger('max_value')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['category_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_package_features');
        Schema::dropIfExists('gig_metadata_options');
        Schema::dropIfExists('gig_metadata_attributes');
        Schema::dropIfExists('skills');
        Schema::dropIfExists('categories');
    }
};
