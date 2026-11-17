<?php

namespace App\Http\Controllers\Public;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CmsPage;
use App\Models\CmsPost;
use App\Models\Gig;
use App\Models\KbArticle;
use App\Models\ProjectJob;
use App\Models\User;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = [
            url('/'),
            route('gigs.index'),
            route('jobs.index'),
            route('categories.index'),
            route('help.index'),
            route('blog.index'),
        ];

        $categories = Category::query()
            ->where('is_active', true)
            ->whereIn('level', [1, 2])
            ->with('parent:id,slug')
            ->get();

        foreach ($categories as $cat) {
            if ($cat->level === 1) {
                $urls[] = route('categories.show', ['category' => $cat->slug]);
            } elseif ($cat->parent) {
                $urls[] = route('categories.show', ['category' => $cat->parent->slug, 'subcategory' => $cat->slug]);
            }
        }

        $gigs = Gig::query()
            ->active()
            ->with('seller:id,username')
            ->latest('updated_at')
            ->limit(1000)
            ->get();

        foreach ($gigs as $gig) {
            if ($gig->seller->username) {
                $urls[] = route('gigs.show', ['username' => $gig->seller->username, 'slug' => $gig->slug]);
            }
        }

        $sellers = User::marketplaceMembers()
            ->where('status', 'active')
            ->whereNotNull('username')
            ->whereHas('roles', fn ($q) => $q->where('name', Role::Seller->value))
            ->pluck('username');

        foreach ($sellers as $username) {
            $urls[] = route('sellers.show', ['username' => $username]);
        }

        $jobs = ProjectJob::query()
            ->publiclyBrowseable()
            ->latest('published_at')
            ->limit(500)
            ->pluck('slug');

        foreach ($jobs as $slug) {
            $urls[] = route('jobs.show', ['projectJob' => $slug]);
        }

        foreach (CmsPage::query()->published()->pluck('slug') as $slug) {
            $urls[] = route('pages.show', ['cmsPage' => $slug]);
        }

        foreach (CmsPost::query()->published()->pluck('slug') as $slug) {
            $urls[] = route('blog.show', ['cmsPost' => $slug]);
        }

        foreach (KbArticle::query()->published()->pluck('slug') as $slug) {
            $urls[] = route('help.articles.show', ['article' => $slug]);
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach (array_unique($urls) as $loc) {
            $xml .= '  <url><loc>'.e($loc)."</loc></url>\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }
}
