<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 32)->unique();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('gig_id')->constrained('gigs')->restrictOnDelete();

            // Immutable price & scope snapshot taken at checkout
            $table->string('package_tier', 15);
            $table->string('gig_title', 100);
            $table->string('package_name', 60);
            $table->string('package_description', 255);
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('extras_cents')->default(0);
            $table->unsignedInteger('subtotal_cents');
            $table->unsignedInteger('buyer_fee_cents');
            $table->unsignedInteger('seller_commission_cents');
            $table->unsignedInteger('seller_net_cents');
            $table->unsignedInteger('total_cents');
            $table->string('currency', 3)->default('USD');
            $table->unsignedSmallInteger('delivery_days');
            $table->unsignedSmallInteger('extra_days')->default(0);
            $table->unsignedSmallInteger('revisions_allowed')->nullable();
            $table->unsignedSmallInteger('revisions_used')->default(0);
            $table->json('extras_snapshot')->nullable();
            $table->json('requirements_snapshot')->nullable();

            // Order State Machine
            $table->string('status', 30)->index();
            $table->boolean('is_late')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('requirements_submitted_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('auto_complete_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['buyer_id', 'status']);
            $table->index(['seller_id', 'status']);
            $table->index(['status', 'auto_complete_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->string('gateway', 25);
            $table->string('provider_payment_id', 120)->nullable()->unique();
            $table->string('provider_session_id', 120)->nullable()->unique();
            $table->string('idempotency_key', 80)->unique();
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('refunded_cents')->default(0);
            $table->string('currency', 3)->default('USD');
            $table->string('status', 25)->index();
            $table->json('payload')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_requirement_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('gig_requirement_id')->nullable()->constrained('gig_requirements')->nullOnDelete();
            $table->string('question', 400);
            $table->string('type', 25);
            $table->text('answer_text')->nullable();
            $table->json('answer_json')->nullable();
            $table->string('file_disk', 20)->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_original_name', 150)->nullable();
            $table->string('file_mime', 80)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->nullable();
            $table->timestamps();
        });

        Schema::create('order_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->text('message');
            $table->json('files')->nullable();
            $table->boolean('is_final')->default(true);
            $table->timestamps();

            $table->index(['order_id', 'version']);
        });

        Schema::create('order_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('delivery_id')->nullable()->constrained('order_deliveries')->nullOnDelete();
            $table->text('reason');
            $table->timestamps();
        });

        Schema::create('order_extension_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('extra_days');
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_cancellation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending');
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 40);
            $table->string('summary', 255);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('order_cancellation_requests');
        Schema::dropIfExists('order_extension_requests');
        Schema::dropIfExists('order_revisions');
        Schema::dropIfExists('order_deliveries');
        Schema::dropIfExists('order_requirement_answers');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('orders');
    }
};
