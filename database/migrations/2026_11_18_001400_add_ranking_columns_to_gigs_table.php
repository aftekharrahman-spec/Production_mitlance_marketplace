<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gigs', function (Blueprint $table) {
            $table->decimal('ranking_score', 6, 2)->default(50.00)->after('orders_count');
            $table->json('ranking_breakdown')->nullable()->after('ranking_score');
            $table->boolean('is_featured')->default(false)->after('ranking_breakdown');
            $table->decimal('admin_boost_score', 5, 2)->default(0.00)->after('is_featured');
            $table->unsignedInteger('saves_count')->default(0)->after('admin_boost_score');
            $table->timestamp('ranked_at')->nullable()->after('published_at');

            $table->index(['status', 'is_featured', 'ranking_score'], 'gigs_status_featured_ranking_idx');
        });
    }

    public function down(): void
    {
        Schema::table('gigs', function (Blueprint $table) {
            $table->dropIndex('gigs_status_featured_ranking_idx');
            $table->dropColumn([
                'ranking_score',
                'ranking_breakdown',
                'is_featured',
                'admin_boost_score',
                'saves_count',
                'ranked_at',
            ]);
        });
    }
};
