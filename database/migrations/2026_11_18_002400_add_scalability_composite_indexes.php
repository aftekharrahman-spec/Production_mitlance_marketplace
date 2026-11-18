<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add covering composite indexes across hot marketplace, search, settlement,
     * notification, and presence read paths for horizontal MySQL / SQLite scaling.
     *
     * @var array<string, list<array{name: string, columns: list<string>}>>
     */
    private const INDEXES = [
        'gigs' => [
            ['name' => 'gigs_status_cat_rank_idx', 'columns' => ['status', 'category_id', 'ranking_score']],
            ['name' => 'gigs_status_subcat_rank_idx', 'columns' => ['status', 'subcategory_id', 'ranking_score']],
            ['name' => 'gigs_status_price_idx', 'columns' => ['status', 'min_price_cents']],
            ['name' => 'gigs_status_orders_idx', 'columns' => ['status', 'orders_count']],
            ['name' => 'gigs_user_status_idx', 'columns' => ['user_id', 'status']],
        ],
        'users' => [
            ['name' => 'users_status_staff_seen_idx', 'columns' => ['status', 'is_staff', 'last_seen_at']],
            ['name' => 'users_status_staff_country_idx', 'columns' => ['status', 'is_staff', 'country_code']],
        ],
        'orders' => [
            ['name' => 'orders_status_created_idx', 'columns' => ['status', 'created_at']],
            ['name' => 'orders_seller_status_due_idx', 'columns' => ['seller_id', 'status', 'due_at']],
            ['name' => 'orders_buyer_status_created_idx', 'columns' => ['buyer_id', 'status', 'created_at']],
        ],
        'ledger_entries' => [
            ['name' => 'ledger_clearance_settlement_idx', 'columns' => ['entry_type', 'bucket', 'available_at']],
        ],
        'notifications' => [
            ['name' => 'notifications_notifiable_read_created_idx', 'columns' => ['notifiable_type', 'notifiable_id', 'read_at', 'created_at']],
        ],
        'project_jobs' => [
            ['name' => 'project_jobs_visibility_status_pub_idx', 'columns' => ['visibility', 'status', 'published_at']],
        ],
        'gig_tags' => [
            ['name' => 'gig_tags_tag_idx', 'columns' => ['tag']],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $tableName => $defs) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $defs): void {
                foreach ($defs as $def) {
                    if (Schema::hasColumns($tableName, $def['columns']) && ! Schema::hasIndex($tableName, $def['name'])) {
                        $table->index($def['columns'], $def['name']);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $tableName => $defs) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $defs): void {
                foreach ($defs as $def) {
                    if (Schema::hasIndex($tableName, $def['name'])) {
                        $table->dropIndex($def['name']);
                    }
                }
            });
        }
    }
};
