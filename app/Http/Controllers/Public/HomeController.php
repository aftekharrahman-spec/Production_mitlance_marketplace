<?php

namespace App\Http\Controllers\Public;

use App\Enums\GigStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigTag;
use App\Models\ProjectJob;
use App\Models\SellerProfile;
use App\Models\User;
use App\Presenters\GigCardPresenter;
use App\Presenters\JobPresenter;
use App\Services\GigSearchService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request, GigSearchService $search): Response
    {
        $viewer = $request->user();

        $categories = Category::query()
            ->where('level', 1)
            ->where('is_active', true)
            ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        $gigCountsByCategory = Gig::query()
            ->active()
            ->whereNotNull('category_id')
            ->selectRaw('category_id, COUNT(*) as total')
            ->groupBy('category_id')
            ->pluck('total', 'category_id');

        $trending = $search->search(['sort' => 'best_selling'], 6);

        $popularTags = GigTag::query()
            ->selectRaw('tag, COUNT(*) as total')
            ->groupBy('tag')
            ->orderByDesc('total')
            ->limit(5)
            ->pluck('tag')
            ->all();

        if ($popularTags === []) {
            $popularTags = ['Laravel SaaS', 'Logo Design', 'AI Agents', 'Figma UI/UX', 'Technical SEO'];
        }

        return Inertia::render('welcome', [
            'categories' => $categories->map(fn (Category $cat) => [
                'id' => $cat->id,
                'name' => $cat->name,
                'slug' => $cat->slug,
                'icon' => $cat->icon,
                'description' => $cat->description,
                'gigs_count' => (int) ($gigCountsByCategory[$cat->id] ?? 0),
                'subcategories' => $cat->children->map(fn (Category $sub) => [
                    'id' => $sub->id,
                    'name' => $sub->name,
                    'slug' => $sub->slug,
                ])->values(),
            ])->values(),
            'featuredGigs' => GigCardPresenter::collection($trending->items(), $viewer),
            'featuredJobs' => ProjectJob::query()
                ->publiclyBrowseable()
                ->with(['category:id,name,slug', 'subcategory:id,name,slug', 'skills:id,name,slug', 'buyer:id,name,username,country_code'])
                ->latest('id')
                ->limit(3)
                ->get()
                ->map(fn (ProjectJob $job) => JobPresenter::card($job))
                ->values(),
            'popularTags' => $popularTags,
            'platformStats' => [
                'activeGigs' => Gig::query()->where('status', GigStatus::Active->value)->count(),
                'activeSellers' => SellerProfile::query()->count(),
                'countries' => max(1, (int) User::marketplaceMembers()->whereNotNull('country_code')->distinct('country_code')->count('country_code')),
                'categories' => $categories->count(),
            ],
        ]);
    }
}
