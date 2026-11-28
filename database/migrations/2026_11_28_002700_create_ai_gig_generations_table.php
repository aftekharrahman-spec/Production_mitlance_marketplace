<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_gig_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('parent_generation_id')->nullable()->constrained('ai_gig_generations')->nullOnDelete();
            $table->foreignId('source_gig_id')->nullable()->constrained('gigs')->nullOnDelete();
            $table->foreignId('converted_gig_id')->nullable()->constrained('gigs')->nullOnDelete();
            $table->unsignedSmallInteger('version_number')->default(1);
            $table->string('status', 24)->default('completed')->index();
            $table->string('mode', 24)->default('create')->index();
            $table->string('provider', 32)->default('openrouter');
            $table->string('model_used', 120)->default('builtin_studio');
            $table->string('image_model_used', 120)->nullable();
            $table->json('preferences')->nullable();
            $table->json('blueprint')->nullable();
            $table->string('cover_image_path', 255)->nullable();
            $table->string('cover_image_disk', 32)->default('public');
            $table->unsignedInteger('cover_image_width')->nullable();
            $table->unsignedInteger('cover_image_height')->nullable();
            $table->text('cover_prompt')->nullable();
            $table->decimal('score_total', 5, 2)->default(0.00)->index();
            $table->string('score_grade', 4)->default('C');
            $table->json('score_breakdown')->nullable();
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedInteger('estimated_cost_micros')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'status', 'score_total']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_gig_generations');
    }
};
