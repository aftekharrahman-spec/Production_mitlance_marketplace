<?php

namespace App\Http\Controllers\Support;

use App\Enums\KbArticleStatus;
use App\Http\Controllers\Controller;
use App\Models\KbArticle;
use App\Models\KbCategory;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\HtmlSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class KbDeskController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manage', KbArticle::class);

        $categories = KbCategory::query()
            ->withCount('articles')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (KbCategory $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
                'audience' => $c->audience,
                'sort_order' => $c->sort_order,
                'is_active' => $c->is_active,
                'articles_count' => (int) ($c->articles_count ?? 0),
            ])
            ->values();

        $articles = KbArticle::query()
            ->with(['category:id,name,slug', 'author:id,name'])
            ->latest('id')
            ->get()
            ->map(fn (KbArticle $a) => [
                'id' => $a->id,
                'kb_category_id' => $a->kb_category_id,
                'category_name' => $a->category->name,
                'title' => $a->title,
                'slug' => $a->slug,
                'excerpt' => $a->excerpt,
                'body_html' => $a->body_html,
                'status' => $a->status->value,
                'status_label' => $a->status->label(),
                'is_featured' => $a->is_featured,
                'views_count' => $a->views_count,
                'helpful_yes' => $a->helpful_yes,
                'helpful_no' => $a->helpful_no,
                'published_at' => $a->published_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('support/kb', [
            'categories' => $categories,
            'articles' => $articles,
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        Gate::authorize('manage', KbArticle::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'audience' => ['required', Rule::in(['all', 'buyer', 'seller'])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $baseSlug = Str::slug((string) $data['name']);
        $slug = $baseSlug;
        $i = 1;
        while (KbCategory::query()->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$i}";
            $i++;
        }

        KbCategory::query()->create([
            'name' => trim((string) $data['name']),
            'slug' => $slug,
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'audience' => (string) $data['audience'],
            'sort_order' => (int) ($data['sort_order'] ?? 10),
            'is_active' => true,
        ]);

        return back()->with('success', __('Help category created.'));
    }

    public function storeArticle(Request $request, HtmlSanitizer $sanitizer, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', KbArticle::class);

        $data = $request->validate([
            'kb_category_id' => ['required', 'integer', 'exists:kb_categories,id'],
            'title' => ['required', 'string', 'min:5', 'max:160'],
            'excerpt' => ['required', 'string', 'min:10', 'max:300'],
            'body_html' => ['required', 'string', 'min:20'],
            'status' => ['required', Rule::in(array_map(fn (KbArticleStatus $s) => $s->value, KbArticleStatus::cases()))],
            'is_featured' => ['nullable', 'boolean'],
        ]);

        /** @var User $staff */
        $staff = $request->user();
        $status = KbArticleStatus::from((string) $data['status']);

        $baseSlug = Str::slug((string) $data['title']);
        $slug = $baseSlug;
        $i = 1;
        while (KbArticle::query()->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$i}";
            $i++;
        }

        $cleanHtml = $sanitizer->sanitize((string) $data['body_html']);

        $article = KbArticle::query()->create([
            'kb_category_id' => (int) $data['kb_category_id'],
            'author_id' => $staff->id,
            'title' => trim((string) $data['title']),
            'slug' => $slug,
            'excerpt' => trim((string) $data['excerpt']),
            'body_html' => $cleanHtml !== '' ? $cleanHtml : '<p>'.e($sanitizer->toPlainText((string) $data['body_html'])).'</p>',
            'status' => $status,
            'is_featured' => (bool) ($data['is_featured'] ?? false),
            'published_at' => $status === KbArticleStatus::Published ? CarbonImmutable::now() : null,
        ]);

        $audit->log(
            action: 'kb.article.created',
            summary: "Created KB article \"{$article->title}\"",
            actor: $staff,
            auditable: $article,
            metadata: ['status' => $status->value],
        );

        return back()->with('success', __('Knowledge base article created.'));
    }

    public function updateArticle(Request $request, KbArticle $article, HtmlSanitizer $sanitizer, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', $article);

        $data = $request->validate([
            'kb_category_id' => ['sometimes', 'integer', 'exists:kb_categories,id'],
            'title' => ['sometimes', 'string', 'min:5', 'max:160'],
            'excerpt' => ['sometimes', 'string', 'min:10', 'max:300'],
            'body_html' => ['sometimes', 'string', 'min:20'],
            'status' => ['sometimes', Rule::in(array_map(fn (KbArticleStatus $s) => $s->value, KbArticleStatus::cases()))],
            'is_featured' => ['sometimes', 'boolean'],
        ]);

        /** @var User $staff */
        $staff = $request->user();

        if (isset($data['body_html'])) {
            $clean = $sanitizer->sanitize((string) $data['body_html']);
            $data['body_html'] = $clean !== '' ? $clean : '<p>'.e($sanitizer->toPlainText((string) $data['body_html'])).'</p>';
        }

        if (isset($data['status']) && $data['status'] === KbArticleStatus::Published->value && $article->published_at === null) {
            $data['published_at'] = CarbonImmutable::now();
        }

        $article->fill($data)->save();

        $audit->log(
            action: 'kb.article.updated',
            summary: "Updated KB article \"{$article->title}\"",
            actor: $staff,
            auditable: $article,
            metadata: ['status' => $article->status->value],
        );

        return back()->with('success', __('Article updated.'));
    }

    public function destroyArticle(Request $request, KbArticle $article, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', $article);

        /** @var User $staff */
        $staff = $request->user();

        $title = $article->title;
        $article->delete();

        $audit->log(
            action: 'kb.article.deleted',
            summary: "Deleted KB article \"{$title}\"",
            actor: $staff,
        );

        return back()->with('success', __('Article deleted.'));
    }
}
