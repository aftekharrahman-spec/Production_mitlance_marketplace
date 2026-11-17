<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('connects_balance')->default(60)->after('last_seen_at');
        });

        Schema::create('connects_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->integer('delta');
            $table->unsignedInteger('balance_after');
            $table->string('type', 30); // welcome_bonus | proposal_spend | job_closed_refund | bundle_purchase
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('description', 255);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('project_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('title', 150);
            $table->string('slug', 180)->unique();
            $table->text('description');
            $table->json('attachments')->nullable();
            $table->string('contract_type', 15); // fixed | hourly
            $table->unsignedInteger('budget_min_cents')->nullable();
            $table->unsignedInteger('budget_max_cents');
            $table->string('estimated_duration', 30);
            $table->string('experience_level', 20);
            $table->string('visibility', 20)->default('public');
            $table->unsignedSmallInteger('connects_cost')->default(4);
            $table->unsignedInteger('proposals_count')->default(0);
            $table->string('status', 25)->default('open')->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['buyer_id', 'status']);
            $table->index(['category_id', 'status']);
        });

        Schema::create('project_job_skill', function (Blueprint $table) {
            $table->foreignId('project_job_id')->constrained('project_jobs')->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained('skills')->cascadeOnDelete();
            $table->primary(['project_job_id', 'skill_id']);
        });

        Schema::create('project_job_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_job_id')->constrained('project_jobs')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->string('message', 500)->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['project_job_id', 'seller_id']);
        });

        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_job_id')->constrained('project_jobs')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->text('cover_letter');
            $table->unsignedInteger('bid_amount_cents');
            $table->unsignedSmallInteger('estimated_days')->nullable();
            $table->json('proposed_milestones')->nullable();
            $table->json('attachments')->nullable();
            $table->unsignedSmallInteger('connects_spent')->default(0);
            $table->string('status', 25)->default('submitted')->index();
            $table->string('buyer_note', 500)->nullable();
            $table->timestamp('shortlisted_at')->nullable();
            $table->timestamp('hired_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->unique(['project_job_id', 'seller_id']);
            $table->index(['seller_id', 'status']);
        });

        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('contract_number', 32)->unique();
            $table->foreignId('project_job_id')->nullable()->constrained('project_jobs')->nullOnDelete();
            $table->foreignId('proposal_id')->nullable()->constrained('proposals')->nullOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('contract_type', 15); // fixed | hourly
            $table->unsignedInteger('agreed_amount_cents');
            $table->unsignedSmallInteger('weekly_hour_limit')->nullable();
            $table->string('status', 25)->default('active')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['buyer_id', 'status']);
            $table->index(['seller_id', 'status']);
        });

        Schema::create('contract_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('contracts')->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('description', 500)->nullable();
            $table->unsignedInteger('amount_cents');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->date('due_date')->nullable();
            $table->string('status', 25)->default('draft')->index();
            $table->unsignedInteger('buyer_fee_cents')->default(0);
            $table->unsignedInteger('seller_commission_cents')->default(0);
            $table->unsignedInteger('seller_net_cents')->default(0);
            $table->unsignedInteger('total_cents')->default(0);
            $table->text('submission_note')->nullable();
            $table->json('submissions')->nullable();
            $table->string('revision_note', 500)->nullable();
            $table->timestamp('funded_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['contract_id', 'sort_order']);
        });

        Schema::create('contract_timesheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('contracts')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->date('week_start');
            $table->date('week_end');
            $table->json('entries');
            $table->unsignedInteger('total_minutes');
            $table->unsignedInteger('hourly_rate_cents');
            $table->unsignedInteger('subtotal_cents');
            $table->unsignedInteger('buyer_fee_cents')->default(0);
            $table->unsignedInteger('seller_commission_cents')->default(0);
            $table->unsignedInteger('seller_net_cents')->default(0);
            $table->unsignedInteger('total_cents')->default(0);
            $table->string('status', 25)->default('submitted')->index();
            $table->string('review_note', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['contract_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_timesheets');
        Schema::dropIfExists('contract_milestones');
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('proposals');
        Schema::dropIfExists('project_job_invitations');
        Schema::dropIfExists('project_job_skill');
        Schema::dropIfExists('project_jobs');
        Schema::dropIfExists('connects_transactions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('connects_balance');
        });
    }
};
