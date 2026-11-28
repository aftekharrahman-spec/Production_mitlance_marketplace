<?php

namespace App\Http\Controllers\Public;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CmsPage;
use App\Models\CmsPost;
use App\Models\Contest;
use App\Models\Gig;
use App\Models\KbArticle;
use App\Models\PlatformSetting;
use App\Models\ProjectJob;
use App\Models\User;
use App\Services\Cache\MarketplaceCacheService;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

class SitemapController extends Controller
{
    public function __invoke(MarketplaceCacheService $cache): Response
    {
        $xml = $cache->rememberSitemap(fn (): string => $this->compileXml());

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=900, stale-while-revalidate=300',
        ]);
    }

    /**
     * Serve Google Search Console HTML file verification (e.g. GET /google1234567890abcdef.html).
     */
    public function googleVerificationFile(string $token): Response
    {
        $configuredFile = PlatformSetting::seoSettings()['google_html_verification_file'];
        $requestedFile = 'google'.strtolower($token).'.html';

        abort_if($configuredFile === null || strtolower($configuredFile) !== $requestedFile, 404);

        return response("google-site-verification: {$requestedFile}", 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function compileXml(): string
    {
        $seo = PlatformSetting::seoSettings();
        $today = now()->toAtomString();

        /** @var list<array{loc: string, lastmod: string, changefreq: string, priority: string}> $entries */
        $entries = [
            ['loc' => url('/'), 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '1.0'],
            ['loc' => route('gigs.index'), 'lastmod' => $today, 'changefreq' => 'hourly', 'priority' => '0.9'],
            ['loc' => route('jobs.index'), 'lastmod' => $today, 'changefreq' => 'hourly', 'priority' => '0.9'],
            ['loc' => route('contests.index'), 'lastmod' => $today, 'changefreq' => 'hourly', 'priority' => '0.9'],
            ['loc' => route('categories.index'), 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.8'],
            ['loc' => route('help.index'), 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.7'],
            ['loc' => route('blog.index'), 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.8'],
        ];

        if ($seo['sitemap_include_categories']) {
            $categories = Category::query()
                ->where('is_active', true)
                ->whereIn('level', [1, 2])
                ->with('parent:id,slug')
                ->orderBy('level')
                ->orderBy('sort_order')
                ->get(['id', 'parent_id', 'level', 'slug', 'updated_at']);

            foreach ($categories as $cat) {
                $lastmod = ($cat->updated_at ?? now())->toAtomString();
                if ($cat->level === 1) {
                    $entries[] = [
                        'loc' => route('categories.show', ['category' => $cat->slug]),
                        'lastmod' => $lastmod,
                        'changefreq' => 'daily',
                        'priority' => '0.8',
                    ];
                } elseif ($cat->parent) {
                    $entries[] = [
                        'loc' => route('categories.show', ['category' => $cat->parent->slug, 'subcategory' => $cat->slug]),
                        'lastmod' => $lastmod,
                        'changefreq' => 'daily',
                        'priority' => '0.7',
                    ];
                }
            }
        }

        if ($seo['sitemap_include_gigs']) {
            $gigsCount = 0;
            Gig::query()
                ->active()
                ->with('seller:id,username')
                ->orderByDesc('is_featured')
                ->orderByDesc('ranking_score')
                ->orderBy('id')
                ->select(['id', 'user_id', 'slug', 'is_featured', 'ranking_score', 'updated_at'])
                ->chunkById(250, function (Collection $gigs) use (&$entries, &$gigsCount): bool {
                    /** @var Gig $gig */
                    foreach ($gigs as $gig) {
                        if ($gigsCount >= 2000) {
                            return false;
                        }

                        if ($gig->seller->username) {
                            $priority = ($gig->is_featured || (float) $gig->ranking_score >= 75.0) ? '0.9' : '0.8';
                            $entries[] = [
                                'loc' => route('gigs.show', ['username' => $gig->seller->username, 'slug' => $gig->slug]),
                                'lastmod' => ($gig->updated_at ?? now())->toAtomString(),
                                'changefreq' => 'daily',
                                'priority' => $priority,
                            ];
                            $gigsCount++;
                        }
                    }

                    return true;
                });
        }

        if ($seo['sitemap_include_sellers']) {
            $sellerCount = 0;
            User::marketplaceMembers()
                ->where('status', 'active')
                ->whereNotNull('username')
                ->whereHas('roles', fn ($q) => $q->where('name', Role::Seller->value))
                ->select(['id', 'username', 'updated_at'])
                ->chunkById(250, function (Collection $sellers) use (&$entries, &$sellerCount): bool {
                    /** @var User $seller */
                    foreach ($sellers as $seller) {
                        if ($sellerCount >= 2000) {
                            return false;
                        }

                        $entries[] = [
                            'loc' => route('sellers.show', ['username' => $seller->username]),
                            'lastmod' => ($seller->updated_at ?? now())->toAtomString(),
                            'changefreq' => 'weekly',
                            'priority' => '0.7',
                        ];
                        $sellerCount++;
                    }

                    return true;
                });
        }

        if ($seo['sitemap_include_jobs']) {
            ProjectJob::query()
                ->publiclyBrowseable()
                ->latest('published_at')
                ->limit(1000)
                ->get(['id', 'slug', 'updated_at'])
                ->each(function (ProjectJob $job) use (&$entries): void {
                    $entries[] = [
                        'loc' => route('jobs.show', ['projectJob' => $job->slug]),
                        'lastmod' => ($job->updated_at ?? now())->toAtomString(),
                        'changefreq' => 'daily',
                        'priority' => '0.8',
                    ];
                });

            Contest::query()
                ->publiclyBrowseable()
                ->latest('id')
                ->limit(500)
                ->get(['id', 'slug', 'updated_at'])
                ->each(function (Contest $contest) use (&$entries): void {
                    $entries[] = [
                        'loc' => route('contests.show', ['contest' => $contest->slug]),
                        'lastmod' => ($contest->updated_at ?? now())->toAtomString(),
                        'changefreq' => 'hourly',
                        'priority' => '0.8',
                    ];
                });
        }

        foreach (CmsPage::query()->published()->get(['slug', 'updated_at']) as $page) {
            $entries[] = [
                'loc' => route('pages.show', ['cmsPage' => $page->slug]),
                'lastmod' => ($page->updated_at ?? now())->toAtomString(),
                'changefreq' => 'monthly',
                'priority' => '0.6',
            ];
        }

        foreach (CmsPost::query()->published()->get(['slug', 'updated_at']) as $post) {
            $entries[] = [
                'loc' => route('blog.show', ['cmsPost' => $post->slug]),
                'lastmod' => ($post->updated_at ?? now())->toAtomString(),
                'changefreq' => 'weekly',
                'priority' => '0.7',
            ];
        }

        foreach (KbArticle::query()->published()->get(['slug', 'updated_at']) as $article) {
            $entries[] = [
                'loc' => route('help.articles.show', ['article' => $article->slug]),
                'lastmod' => ($article->updated_at ?? now())->toAtomString(),
                'changefreq' => 'weekly',
                'priority' => '0.6',
            ];
        }

        $seen = [];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($entries as $entry) {
            if (isset($seen[$entry['loc']])) {
                continue;
            }
            $seen[$entry['loc']] = true;
            $xml .= "  <url>\n";
            $xml .= '    <loc>'.e($entry['loc'])."</loc>\n";
            $xml .= '    <lastmod>'.e($entry['lastmod'])."</lastmod>\n";
            $xml .= '    <changefreq>'.e($entry['changefreq'])."</changefreq>\n";
            $xml .= '    <priority>'.e($entry['priority'])."</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>';

        return $xml;
    }
}
