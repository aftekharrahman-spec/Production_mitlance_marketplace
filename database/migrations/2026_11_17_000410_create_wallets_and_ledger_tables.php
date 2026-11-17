<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('account_code', 40)->nullable()->unique();
            $table->string('owner_type', 15); // system | user
            $table->string('currency', 3)->default('USD');
            $table->timestamps();

            $table->unique(['user_id', 'currency']);
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('transaction_group')->index();
            $table->foreignId('wallet_id')->constrained('wallets')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('direction', 10); // debit | credit
            $table->string('bucket', 25); // clearing | escrow | pending_clearance | available | revenue
            $table->string('entry_type', 30);
            $table->unsignedBigInteger('amount_cents');
            $table->string('currency', 3)->default('USD');
            $table->timestamp('available_at')->nullable()->index();
            $table->string('description', 255);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['wallet_id', 'bucket', 'direction']);
            $table->index(['order_id', 'bucket']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('wallets');
    }
};
