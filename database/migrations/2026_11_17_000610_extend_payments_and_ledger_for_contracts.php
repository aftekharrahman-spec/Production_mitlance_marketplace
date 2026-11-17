<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->nullable()->change();
            $table->string('purpose', 25)->default('order')->after('order_id');
            $table->foreignId('contract_id')->nullable()->after('purpose')->constrained('contracts')->nullOnDelete();
            $table->foreignId('contract_milestone_id')->nullable()->after('contract_id')->constrained('contract_milestones')->nullOnDelete();
            $table->foreignId('contract_timesheet_id')->nullable()->after('contract_milestone_id')->constrained('contract_timesheets')->nullOnDelete();
        });

        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->foreignId('contract_id')->nullable()->after('order_id')->constrained('contracts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contract_id');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contract_timesheet_id');
            $table->dropConstrainedForeignId('contract_milestone_id');
            $table->dropConstrainedForeignId('contract_id');
            $table->dropColumn('purpose');
        });
    }
};
