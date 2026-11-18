<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Media & Object Storage Disks
    |--------------------------------------------------------------------------
    |
    | Decouples user avatars and uploaded gig media from a single local disk.
    | Set MEDIA_DISK=s3 (with Cloudflare R2, S3, or Spaces credentials + AWS_URL)
    | when scaling horizontally across multiple application servers.
    |
    */
    'media_disk' => env('MEDIA_DISK', 'public'),
    'private_disk' => env('PRIVATE_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Catalog Search Driver
    |--------------------------------------------------------------------------
    |
    | "database" runs indexed SQL queries optimized for single & read-replica
    | setups. Bind a custom GigSearchEngineInterface driver (e.g. Meilisearch)
    | by toggling GIG_SEARCH_DRIVER when catalog volume exceeds 100k listings.
    |
    */
    'search' => [
        'driver' => env('GIG_SEARCH_DRIVER', 'database'),
        'max_option_filters' => (int) env('SEARCH_MAX_OPTION_FILTERS', 10),
        'max_per_page' => (int) env('SEARCH_MAX_PER_PAGE', 48),
    ],

    /*
    |--------------------------------------------------------------------------
    | Read-Through Cache TTLs (Seconds)
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'enabled' => filter_var(env('MARKETPLACE_CACHE_ENABLED', true), FILTER_VALIDATE_BOOL),
        'taxonomy_ttl' => (int) env('CACHE_TTL_TAXONOMY', 3600),
        'home_ttl' => (int) env('CACHE_TTL_HOME', 300),
        'catalog_ttl' => (int) env('CACHE_TTL_CATALOG', 300),
        'sitemap_ttl' => (int) env('CACHE_TTL_SITEMAP', 1800),
        'user_badges_ttl' => (int) env('CACHE_TTL_USER_BADGES', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Telemetry & Background Workers
    |--------------------------------------------------------------------------
    */
    'telemetry' => [
        'async' => filter_var(env('TELEMETRY_ASYNC', false), FILTER_VALIDATE_BOOL),
        'queue' => env('TELEMETRY_QUEUE', 'default'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Performance Diagnostics & Reverse Proxies
    |--------------------------------------------------------------------------
    */
    'performance' => [
        'slow_query_ms' => (int) env('SLOW_QUERY_MS', 500),
        'log_slow_queries' => filter_var(env('LOG_SLOW_QUERIES', true), FILTER_VALIDATE_BOOL),
    ],

    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'rate_limits' => [
        'marketplace_browse' => (int) env('RATE_LIMIT_BROWSE', 120),
        'marketplace_write' => (int) env('RATE_LIMIT_WRITE', 45),
        'search_suggest' => (int) env('RATE_LIMIT_SEARCH', 90),
    ],
];
