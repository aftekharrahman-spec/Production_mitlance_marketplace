<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('contracts')->nullOnDelete();
            $table->foreignId('gig_id')->nullable()->constrained('gigs')->nullOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reviewee_id')->constrained('users')->cascadeOnDelete();
            $table->string('reviewer_role', 10); // buyer | seller
            $table->unsignedTinyInteger('rating_communication');
            $table->unsignedTinyInteger('rating_quality');
            $table->unsignedTinyInteger('rating_value');
            $table->decimal('overall_rating', 3, 2);
            $table->text('comment');
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->boolean('is_public')->default(true)->index();
            $table->timestamps();

            $table->unique(['order_id', 'reviewer_id']);
            $table->unique(['contract_id', 'reviewer_id']);
            $table->index(['reviewee_id', 'is_public']);
            $table->index(['gig_id', 'is_public']);
        });

        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->string('dispute_number', 32)->unique();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('contracts')->nullOnDelete();
            $table->foreignId('contract_milestone_id')->nullable()->constrained('contract_milestones')->nullOnDelete();
            $table->foreignId('opened_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason_category', 40);
            $table->string('summary', 140);
            $table->text('description');
            $table->string('previous_target_status', 30);
            $table->unsignedBigInteger('escrow_amount_cents');
            $table->unsignedBigInteger('buyer_refund_cents')->default(0);
            $table->unsignedBigInteger('seller_payout_cents')->default(0);
            $table->unsignedBigInteger('platform_fee_cents')->default(0);
            $table->string('status', 25)->default('open')->index();
            $table->string('resolution_type', 30)->nullable();
            $table->text('resolution_note')->nullable();
            $table->foreignId('escalated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('escalated_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['buyer_id', 'status']);
            $table->index(['seller_id', 'status']);
            $table->index(['order_id', 'status']);
            $table->index(['contract_id', 'status']);
        });

        Schema::create('dispute_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained('disputes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('author_role', 20); // buyer | seller | support | admin
            $table->boolean('is_internal_note')->default(false);
            $table->text('body');
            $table->json('attachments')->nullable();
            $table->timestamps();

            $table->index(['dispute_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispute_evidence');
        Schema::dropIfExists('disputes');
        Schema::dropIfExists('reviews');
    }
};
