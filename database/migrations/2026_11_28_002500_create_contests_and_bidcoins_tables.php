<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'bidcoin_balance')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedInteger('bidcoin_balance')->default(0)->index()->after('connects_balance');
            });
        }

        if (! Schema::hasTable('bidcoin_transactions')) {
            Schema::create('bidcoin_transactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->integer('delta');
                $table->unsignedInteger('balance_after');
                $table->string('type', 40)->index();
                $table->string('reference_type', 120)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->unsignedInteger('amount_cents')->nullable();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('description', 255);
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'created_at'], 'bidcoin_tx_user_created_idx');
                $table->index(['type', 'created_at'], 'bidcoin_tx_type_created_idx');
                $table->index(['reference_type', 'reference_id'], 'bidcoin_tx_ref_idx');
            });
        }

        if (! Schema::hasTable('contests')) {
            Schema::create('contests', function (Blueprint $table) {
                $table->id();
                $table->string('contest_number', 32)->unique();
                $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
                $table->foreignId('subcategory_id')->nullable()->constrained('categories')->nullOnDelete();
                $table->string('title', 160);
                $table->string('slug', 190)->unique();
                $table->text('description');
                $table->text('deliverables_summary')->nullable();
                $table->unsignedInteger('prize_cents');
                $table->string('currency', 3)->default('USD');
                $table->unsignedSmallInteger('min_bidcoins')->default(5);
                $table->boolean('is_guaranteed')->default(false);
                $table->boolean('is_featured')->default(false)->index();
                $table->string('status', 25)->default('open')->index();
                $table->unsignedInteger('bids_count')->default(0);
                $table->unsignedInteger('total_bidcoins_staked')->default(0);
                $table->unsignedInteger('highest_bidcoins')->default(0);
                $table->unsignedBigInteger('winner_bid_id')->nullable();
                $table->foreignId('winner_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('awarded_contract_id')->nullable()->constrained('contracts')->nullOnDelete();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->index();
                $table->timestamp('awarded_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->string('moderation_note', 500)->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['status', 'is_featured', 'ends_at'], 'contests_status_feat_ends_idx');
                $table->index(['buyer_id', 'status'], 'contests_buyer_status_idx');
                $table->index(['category_id', 'status'], 'contests_cat_status_idx');
                $table->index(['status', 'highest_bidcoins'], 'contests_status_top_bid_idx');
            });
        }

        if (! Schema::hasTable('contest_skill')) {
            Schema::create('contest_skill', function (Blueprint $table) {
                $table->foreignId('contest_id')->constrained('contests')->cascadeOnDelete();
                $table->foreignId('skill_id')->constrained('skills')->cascadeOnDelete();
                $table->primary(['contest_id', 'skill_id']);
            });
        }

        if (! Schema::hasTable('contest_bids')) {
            Schema::create('contest_bids', function (Blueprint $table) {
                $table->id();
                $table->foreignId('contest_id')->constrained('contests')->cascadeOnDelete();
                $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
                $table->unsignedInteger('bidcoins_spent');
                $table->unsignedSmallInteger('boost_count')->default(0);
                $table->unsignedInteger('proposed_price_cents')->nullable();
                $table->unsignedSmallInteger('delivery_days')->default(7);
                $table->text('pitch');
                $table->text('deliverable_highlights')->nullable();
                $table->string('portfolio_url', 255)->nullable();
                $table->decimal('application_score', 6, 2)->default(0.00);
                $table->unsignedTinyInteger('buyer_rating')->nullable();
                $table->text('buyer_note')->nullable();
                $table->string('status', 25)->default('submitted')->index();
                $table->timestamp('awarded_at')->nullable();
                $table->timestamp('withdrawn_at')->nullable();
                $table->timestamps();

                $table->unique(['contest_id', 'seller_id'], 'contest_bids_contest_seller_unique');
                $table->index(['contest_id', 'status', 'bidcoins_spent'], 'contest_bids_top_bid_idx');
                $table->index(['contest_id', 'status', 'application_score'], 'contest_bids_top_app_idx');
                $table->index(['seller_id', 'status'], 'contest_bids_seller_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contest_bids');
        Schema::dropIfExists('contest_skill');
        Schema::dropIfExists('contests');
        Schema::dropIfExists('bidcoin_transactions');

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'bidcoin_balance')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('bidcoin_balance');
            });
        }
    }
};
