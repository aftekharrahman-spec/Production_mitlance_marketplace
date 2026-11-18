<?php

namespace App\Http\Controllers\Public;

use App\Contracts\GigSearchEngineInterface;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\User;
use App\Presenters\GigCardPresenter;
use App\Services\Cache\MarketplaceCacheService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GigCatalogController extends Controller
{
    public function index(
        Request $request,
        GigSearchEngineInterface $search,
        MarketplaceCacheService $cache,
    ): Response {
        $filters = [
            'q' => $request->string('q')->toString(),
            'category' => $request->string('category')->toString(),
            'subcategory' => $request->string('subcategory')->toString(),
            'min_price' => $request->input('min_price'),
            'max_price' => $request->input('max_price'),
            'delivery' => $request->input('delivery'),
            'level' => $request->input('level'),
            'country' => $request->string('country')->toString(),
            'online' => $request->input('online'),
            'options' => $request->input('options', []),
            'sort' => $request->string('sort', 'recommended')->toString(),
        ];

        $paginator = $search->search($filters, 12);

        $taxonomy = $cache->rememberTaxonomy('catalog.tree.v1', function (): array {
            return Category::query()
                ->where('level', 1)
                ->where('is_active', true)
                ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
                ->orderBy('sort_order')
                ->get()
                ->map(fn (Category $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'slug' => $c->slug,
                    'subcategories' => $c->children->map(fn (Category $s) => [
                        'id' => $s->id,
                        'name' => $s->name,
                        'slug' => $s->slug,
                    ])->values()->all(),
                ])->values()->all();
        });

        $metadataFilters = [];
        if ($filters['subcategory'] !== '') {
            $subSlug = $filters['subcategory'];
            $metadataFilters = $cache->rememberTaxonomy('subcat.meta.'.sha1($subSlug), function () use ($subSlug): array {
                $activeSubcategory = Category::query()
                    ->where('slug', $subSlug)
                    ->where('level', 2)
                    ->with('metadataAttributes.options')
                    ->first();

                if (! $activeSubcategory) {
                    return [];
                }

                return $activeSubcategory->metadataAttributes->map(fn ($attr) => [
                    'id' => $attr->id,
                    'name' => $attr->name,
                    'options' => $attr->options->map(fn ($o) => ['id' => $o->id, 'label' => $o->label])->values()->all(),
                ])->values()->all();
            });
        }

        $countries = $cache->rememberCatalog('active.seller.countries.v1', function (): array {
            return User::marketplaceMembers()
                ->whereHas('gigs', fn ($q) => $q->active())
                ->whereNotNull('country_code')
                ->distinct()
                ->orderBy('country_code')
                ->pluck('country_code')
                ->values()
                ->all();
        });

        return Inertia::render('gigs/index', [
            'gigs' => GigCardPresenter::collection($paginator->items(), $request->user()),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'prev_url' => $paginator->previousPageUrl(),
                'next_url' => $paginator->nextPageUrl(),
            ],
            'taxonomy' => $taxonomy,
            'metadataFilters' => $metadataFilters,
            'countries' => $countries,
            'filters' => [
                'q' => $filters['q'],
                'category' => $filters['category'],
                'subcategory' => $filters['subcategory'],
                'min_price' => $filters['min_price'] ? (string) $filters['min_price'] : '',
                'max_price' => $filters['max_price'] ? (string) $filters['max_price'] : '',
                'delivery' => $filters['delivery'] ? (string) $filters['delivery'] : '',
                'level' => is_array($filters['level']) ? $filters['level'] : array_values(array_filter(explode(',', (string) $filters['level']))),
                'country' => $filters['country'],
                'online' => filter_var($filters['online'], FILTER_VALIDATE_BOOLEAN),
                'options' => array_map('intval', (array) $filters['options']),
                'sort' => $filters['sort'],
            ],
        ]);
    }
}
