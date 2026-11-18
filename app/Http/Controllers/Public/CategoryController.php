<?php

namespace App\Http\Controllers\Public;

use App\Contracts\GigSearchEngineInterface;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Gig;
use App\Presenters\GigCardPresenter;
use App\Services\Cache\MarketplaceCacheService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(MarketplaceCacheService $cache): Response
    {
        $categoriesPayload = $cache->rememberCatalog('categories.index.v1', function (): array {
            $categories = Category::query()
                ->where('level', 1)
                ->where('is_active', true)
                ->with([
                    'children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->with([
                        'children' => fn ($sq) => $sq->where('is_active', true)->orderBy('sort_order'),
                    ]),
                ])
                ->orderBy('sort_order')
                ->get();

            $catCounts = Gig::query()
                ->active()
                ->selectRaw('category_id, COUNT(*) as total')
                ->groupBy('category_id')
                ->pluck('total', 'category_id');

            $subCounts = Gig::query()
                ->active()
                ->selectRaw('subcategory_id, COUNT(*) as total')
                ->groupBy('subcategory_id')
                ->pluck('total', 'subcategory_id');

            return $categories->map(fn (Category $cat) => [
                'id' => $cat->id,
                'name' => $cat->name,
                'slug' => $cat->slug,
                'icon' => $cat->icon,
                'description' => $cat->description,
                'gigs_count' => (int) ($catCounts[$cat->id] ?? 0),
                'subcategories' => $cat->children->map(fn (Category $sub) => [
                    'id' => $sub->id,
                    'name' => $sub->name,
                    'slug' => $sub->slug,
                    'gigs_count' => (int) ($subCounts[$sub->id] ?? 0),
                    'service_types' => $sub->children->map(fn (Category $srv) => [
                        'id' => $srv->id,
                        'name' => $srv->name,
                        'slug' => $srv->slug,
                    ])->values()->all(),
                ])->values()->all(),
            ])->values()->all();
        });

        return Inertia::render('categories/index', [
            'categories' => $categoriesPayload,
        ]);
    }

    public function show(
        Request $request,
        GigSearchEngineInterface $search,
        Category $category,
        ?Category $subcategory = null,
    ): Response {
        abort_unless($category->level === 1 && $category->is_active, 404);

        if ($subcategory !== null) {
            abort_unless($subcategory->level === 2 && $subcategory->parent_id === $category->id && $subcategory->is_active, 404);
            $subcategory->load('metadataAttributes.options');
        }

        $category->load(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')]);

        $filters = [
            'category' => $category->slug,
            'subcategory' => $subcategory !== null ? $subcategory->slug : $request->string('subcategory')->toString(),
            'sort' => $request->string('sort', 'recommended')->toString(),
            'min_price' => $request->input('min_price'),
            'max_price' => $request->input('max_price'),
            'delivery' => $request->input('delivery'),
            'level' => $request->input('level'),
            'online' => $request->input('online'),
            'options' => $request->input('options', []),
        ];

        $paginator = $search->search($filters, 12);

        return Inertia::render('categories/show', [
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'subcategories' => $category->children->map(fn (Category $sub) => [
                    'id' => $sub->id,
                    'name' => $sub->name,
                    'slug' => $sub->slug,
                ])->values(),
            ],
            'activeSubcategory' => $subcategory ? [
                'id' => $subcategory->id,
                'name' => $subcategory->name,
                'slug' => $subcategory->slug,
                'metadata_attributes' => $subcategory->metadataAttributes->map(fn ($attr) => [
                    'id' => $attr->id,
                    'name' => $attr->name,
                    'options' => $attr->options->map(fn ($opt) => ['id' => $opt->id, 'label' => $opt->label])->values(),
                ])->values(),
            ] : null,
            'gigs' => GigCardPresenter::collection($paginator->items(), $request->user()),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'prev_url' => $paginator->previousPageUrl(),
                'next_url' => $paginator->nextPageUrl(),
            ],
            'filters' => [
                'sort' => $filters['sort'],
                'min_price' => $filters['min_price'] ? (string) $filters['min_price'] : '',
                'max_price' => $filters['max_price'] ? (string) $filters['max_price'] : '',
                'delivery' => $filters['delivery'] ? (string) $filters['delivery'] : '',
                'level' => is_array($filters['level']) ? $filters['level'] : array_values(array_filter(explode(',', (string) $filters['level']))),
                'online' => filter_var($filters['online'], FILTER_VALIDATE_BOOLEAN),
                'options' => array_map('intval', (array) $filters['options']),
            ],
        ]);
    }
}
