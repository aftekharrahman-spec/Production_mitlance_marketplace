<?php

namespace App\Http\Controllers\Public;

use App\Enums\KbArticleStatus;
use App\Http\Controllers\Controller;
use App\Models\KbArticle;
use App\Models\KbCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HelpCenterController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $categorySlug = $request->string('category')->toString();
        $audience = $request->string('audience', 'all')->toString();
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';

        $categories = KbCategory::query()
            ->where('is_active', true)
            ->when(
                in_array($audience, ['buyer', 'seller'], true),
                fn ($q) => $q->whereIn('audience', ['all', $audience]),
            )
            ->withCount(['articles as published_count' => fn ($q) => $q->where('status', KbArticleStatus::Published->value)])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (KbCategory $cat) => [
                'id' => $cat->id,
                'name' => $cat->name,
                'slug' => $cat->slug,
                'description' => $cat->description,
                'icon' => $cat->icon,
                'audience' => $cat->audience,
                'published_count' => (int) ($cat->published_count ?? 0),
            ])
            ->values();

        $articles = KbArticle::query()
            ->published()
            ->with('category:id,name,slug,audience')
            ->when($search !== '', function ($q) use ($like): void {
                $q->where(fn ($sq) => $sq->where('title', 'like', $like)
                    ->orWhere('excerpt', 'like', $like)
                    ->orWhere('body_html', 'like', $like));
            })
            ->when($categorySlug !== '', fn ($q) => $q->whereHas('category', fn ($cq) => $cq->where('slug', $categorySlug)))
            ->when(
                in_array($audience, ['buyer', 'seller'], true),
                fn ($q) => $q->whereHas('category', fn ($cq) => $cq->whereIn('audience', ['all', $audience])),
            )
            ->orderByDesc('is_featured')
            ->orderByDesc('views_count')
            ->orderBy('title')
            ->get()
            ->map(fn (KbArticle $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'slug' => $a->slug,
                'excerpt' => $a->excerpt,
                'is_featured' => $a->is_featured,
                'views_count' => $a->views_count,
                'helpful_yes' => $a->helpful_yes,
                'category' => [
                    'name' => $a->category->name,
                    'slug' => $a->category->slug,
                    'audience' => $a->category->audience,
                ],
                'published_at' => $a->published_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('help/index', [
            'filters' => [
                'q' => $search,
                'category' => $categorySlug,
                'audience' => in_array($audience, ['all', 'buyer', 'seller'], true) ? $audience : 'all',
            ],
            'categories' => $categories,
            'articles' => $articles,
        ]);
    }

    public function show(KbArticle $article): Response
    {
        abort_unless($article->status === KbArticleStatus::Published, 404);

        $article->increment('views_count');
        $article->load('category:id,name,slug,audience');

        $related = KbArticle::query()
            ->published()
            ->where('kb_category_id', $article->kb_category_id)
            ->where('id', '!=', $article->id)
            ->orderByDesc('views_count')
            ->limit(4)
            ->get(['id', 'title', 'slug', 'excerpt'])
            ->map(fn (KbArticle $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'slug' => $a->slug,
                'excerpt' => $a->excerpt,
            ])
            ->values();

        return Inertia::render('help/show', [
            'article' => [
                'id' => $article->id,
                'title' => $article->title,
                'slug' => $article->slug,
                'excerpt' => $article->excerpt,
                'body_html' => $article->body_html,
                'views_count' => $article->views_count,
                'helpful_yes' => $article->helpful_yes,
                'helpful_no' => $article->helpful_no,
                'published_at' => $article->published_at?->toIso8601String(),
                'category' => [
                    'name' => $article->category->name,
                    'slug' => $article->category->slug,
                    'audience' => $article->category->audience,
                ],
            ],
            'related' => $related,
        ]);
    }

    public function feedback(Request $request, KbArticle $article): RedirectResponse
    {
        abort_unless($article->status === KbArticleStatus::Published, 404);

        $data = $request->validate([
            'helpful' => ['required', 'boolean'],
        ]);

        if ((bool) $data['helpful']) {
            $article->increment('helpful_yes');
        } else {
            $article->increment('helpful_no');
        }

        return back()->with('success', __('Thank you for your feedback.'));
    }
}
