<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->char('code', 3)->primary();
            $table->string('name', 60);
            $table->string('symbol', 8);
            $table->decimal('rate_from_usd', 14, 6)->default(1.000000);
            $table->unsignedTinyInteger('decimal_places')->default(2);
            $table->boolean('is_base')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('rate_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->foreignId('related_entry_id')
                ->nullable()
                ->after('payment_id')
                ->constrained('ledger_entries')
                ->nullOnDelete();
        });

        Schema::create('withdrawals', function (Blueprint $table) {
            $table->id();
            $table->string('withdrawal_number', 32)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('payout_method_id')->nullable()->constrained('payout_methods')->nullOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedBigInteger('fee_cents')->default(0);
            $table->unsignedBigInteger('net_payout_cents');
            $table->char('currency', 3)->default('USD');
            $table->json('payout_method_snapshot');
            $table->string('status', 20)->default('pending')->index();
            $table->string('seller_note', 500)->nullable();
            $table->string('admin_note', 500)->nullable();
            $table->string('provider_reference', 120)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('billing_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('company_name', 120)->nullable();
            $table->string('vat_id', 50)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('address_line1', 180)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('postal_code', 24)->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 32)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('counterparty_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->unique()->constrained('payments')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('contracts')->nullOnDelete();
            $table->string('purpose', 25)->index(); // order | milestone | timesheet | connects
            $table->unsignedBigInteger('subtotal_cents');
            $table->unsignedBigInteger('fee_cents')->default(0);
            $table->unsignedBigInteger('tax_cents')->default(0);
            $table->unsignedBigInteger('total_cents');
            $table->char('currency', 3)->default('USD');
            $table->json('billing_details');
            $table->json('line_items');
            $table->string('status', 20)->default('issued')->index();
            $table->timestamp('issued_at');
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('billing_profiles');
        Schema::dropIfExists('withdrawals');

        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('related_entry_id');
        });

        Schema::dropIfExists('currencies');
    }
};
