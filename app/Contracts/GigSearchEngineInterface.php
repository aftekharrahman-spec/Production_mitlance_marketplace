<?php

namespace App\Contracts;

use App\Models\Gig;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface GigSearchEngineInterface
{
    /**
     * Search & filter active marketplace gigs with driver-specific optimizations.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Gig>
     */
    public function search(array $filters, int $perPage = 12): LengthAwarePaginator;
}
