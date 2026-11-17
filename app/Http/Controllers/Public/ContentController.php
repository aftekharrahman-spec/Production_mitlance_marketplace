<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\CmsFaq;
use App\Models\CmsPage;
use App\Models\CmsPost;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContentController extends Controller
{
    public function showPage(CmsPage $cmsPage): Response
    {
        abort_unless($cmsPage->is_published, 404);

        return Inertia::render('content/page', [
            'page' => [
                'title' => $cmsPage->title,
                'slug' => $cmsPage->slug,
                'excerpt' => $cmsPage->excerpt,
                'body_html' => $cmsPage->body_html,
                'meta_title' => $cmsPage->meta_title ?? $cmsPage->title,
                'meta_description' => $cmsPage->meta_description ?? $cmsPage->excerpt,
                'updated_at' => $cmsPage->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function blogIndex(Request $request): Response
    {
        $category = $request->string('category', 'all')->toString();

        $posts = CmsPost::query()
            ->published()
            ->when($category !== 'all' && $category !== '', fn ($q) => $q->where('category', $category))
            ->with('author:id,name')
            ->orderByDesc('is_featured')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (CmsPost $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'slug' => $p->slug,
                'category' => $p->category,
                'excerpt' => $p->excerpt,
                'is_featured' => $p->is_featured,
                'author_name' => $p->author !== null ? $p->author->name : 'Mitlance Editorial',
                'published_at' => $p->published_at?->toIso8601String(),
            ])
            ->values();

        $faqs = CmsFaq::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'question', 'answer', 'audience'])
            ->values();

        return Inertia::render('content/blog-index', [
            'categoryFilter' => $category,
            'posts' => $posts,
            'faqs' => $faqs,
        ]);
    }

    public function showPost(CmsPost $cmsPost): Response
    {
        abort_unless($cmsPost->is_published, 404);
        $cmsPost->load('author:id,name');

        return Inertia::render('content/blog-show', [
            'post' => [
                'id' => $cmsPost->id,
                'title' => $cmsPost->title,
                'slug' => $cmsPost->slug,
                'category' => $cmsPost->category,
                'excerpt' => $cmsPost->excerpt,
                'body_html' => $cmsPost->body_html,
                'author_name' => $cmsPost->author !== null ? $cmsPost->author->name : 'Mitlance Editorial',
                'published_at' => $cmsPost->published_at?->toIso8601String(),
            ],
        ]);
    }
}
