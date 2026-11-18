<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gig_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gig_id')->constrained('gigs')->cascadeOnDelete();
            $table->date('stat_date');
            $table->unsignedInteger('impressions_count')->default(0);
            $table->unsignedInteger('clicks_count')->default(0);
            $table->unsignedInteger('orders_count')->default(0);
            $table->unsignedInteger('cancelled_orders_count')->default(0);
            $table->unsignedInteger('saves_count')->default(0);
            $table->unsignedBigInteger('revenue_cents')->default(0);
            $table->timestamps();

            $table->unique(['gig_id', 'stat_date'], 'gig_daily_stats_gig_date_unique');
            $table->index('stat_date', 'gig_daily_stats_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gig_daily_stats');
    }
};
