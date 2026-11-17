<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\CmsBanner;
use App\Models\CmsFaq;
use App\Models\CmsPage;
use App\Models\CmsPost;
use App\Models\KbArticle;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\HtmlSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ContentManagementController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContentManage->value), 403);

        return Inertia::render('admin/content/index', [
            'pages' => CmsPage::query()->orderBy('title')->get()->map(fn (CmsPage $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'slug' => $p->slug,
                'excerpt' => $p->excerpt,
                'body_html' => $p->body_html,
                'meta_title' => $p->meta_title,
                'meta_description' => $p->meta_description,
                'is_published' => $p->is_published,
                'show_in_footer' => $p->show_in_footer,
                'updated_at' => $p->updated_at?->toIso8601String(),
            ])->values(),
            'posts' => CmsPost::query()->latest('id')->get()->map(fn (CmsPost $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'slug' => $p->slug,
                'category' => $p->category,
                'excerpt' => $p->excerpt,
                'body_html' => $p->body_html,
                'is_published' => $p->is_published,
                'is_featured' => $p->is_featured,
                'published_at' => $p->published_at?->toIso8601String(),
            ])->values(),
            'banners' => CmsBanner::query()->orderBy('sort_order')->latest('id')->get()->map(fn (CmsBanner $b) => [
                'id' => $b->id,
                'title' => $b->title,
                'subtitle' => $b->subtitle,
                'cta_label' => $b->cta_label,
                'cta_url' => $b->cta_url,
                'placement' => $b->placement,
                'tone' => $b->tone,
                'is_active' => $b->is_active,
                'sort_order' => $b->sort_order,
            ])->values(),
            'faqs' => CmsFaq::query()->orderBy('sort_order')->orderBy('id')->get()->map(fn (CmsFaq $f) => [
                'id' => $f->id,
                'question' => $f->question,
                'answer' => $f->answer,
                'audience' => $f->audience,
                'sort_order' => $f->sort_order,
                'is_active' => $f->is_active,
            ])->values(),
            'kbCount' => KbArticle::query()->count(),
        ]);
    }

    public function storePage(Request $request, HtmlSanitizer $sanitizer, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContentManage->value), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'slug' => ['nullable', 'string', 'max:180', 'alpha_dash', 'unique:cms_pages,slug'],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'body_html' => ['required', 'string', 'min:20'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:255'],
            'is_published' => ['nullable', 'boolean'],
            'show_in_footer' => ['nullable', 'boolean'],
        ]);

        $slug = isset($data['slug']) && trim((string) $data['slug']) !== ''
            ? strtolower(trim((string) $data['slug']))
            : Str::slug((string) $data['title']);
        if (CmsPage::query()->where('slug', $slug)->exists()) {
            $slug .= '-'.Str::lower(Str::random(4));
        }

        $clean = $sanitizer->sanitize((string) $data['body_html']);

        $page = CmsPage::query()->create([
            'title' => trim((string) $data['title']),
            'slug' => $slug,
            'excerpt' => isset($data['excerpt']) ? trim((string) $data['excerpt']) : null,
            'body_html' => $clean !== '' ? $clean : '<p>'.e($sanitizer->toPlainText((string) $data['body_html'])).'</p>',
            'meta_title' => $data['meta_title'] ?? null,
            'meta_description' => $data['meta_description'] ?? null,
            'is_published' => (bool) ($data['is_published'] ?? true),
            'show_in_footer' => (bool) ($data['show_in_footer'] ?? true),
            'updated_by' => $actor->id,
        ]);

        $audit->log(
            action: 'cms.page.created',
            summary: "Created CMS page /pages/{$page->slug}",
            actor: $actor,
            auditable: $page,
        );

        return back()->with('success', __("CMS Page \"{$page->title}\" created."));
    }

    public function updatePage(Request $request, CmsPage $cmsPage, HtmlSanitizer $sanitizer, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContentManage->value), 403);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'min:3', 'max:160'],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'body_html' => ['sometimes', 'string', 'min:20'],
            'is_published' => ['sometimes', 'boolean'],
            'show_in_footer' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['body_html'])) {
            $clean = $sanitizer->sanitize((string) $data['body_html']);
            $data['body_html'] = $clean !== '' ? $clean : '<p>'.e($sanitizer->toPlainText((string) $data['body_html'])).'</p>';
        }
        $data['updated_by'] = $actor->id;

        $cmsPage->fill($data)->save();

        $audit->log(
            action: 'cms.page.updated',
            summary: "Updated CMS page /pages/{$cmsPage->slug}",
            actor: $actor,
            auditable: $cmsPage,
        );

        return back()->with('success', __('CMS Page updated.'));
    }

    public function storePost(Request $request, HtmlSanitizer $sanitizer, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContentManage->value), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'min:5', 'max:160'],
            'category' => ['required', Rule::in(['product', 'guides', 'safety', 'community'])],
            'excerpt' => ['required', 'string', 'min:10', 'max:300'],
            'body_html' => ['required', 'string', 'min:20'],
            'is_published' => ['nullable', 'boolean'],
            'is_featured' => ['nullable', 'boolean'],
        ]);

        $baseSlug = Str::slug((string) $data['title']);
        $slug = $baseSlug;
        $i = 1;
        while (CmsPost::query()->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$i}";
            $i++;
        }

        $isPublished = (bool) ($data['is_published'] ?? true);
        $clean = $sanitizer->sanitize((string) $data['body_html']);

        $post = CmsPost::query()->create([
            'title' => trim((string) $data['title']),
            'slug' => $slug,
            'category' => (string) $data['category'],
            'excerpt' => trim((string) $data['excerpt']),
            'body_html' => $clean !== '' ? $clean : '<p>'.e($sanitizer->toPlainText((string) $data['body_html'])).'</p>',
            'is_published' => $isPublished,
            'is_featured' => (bool) ($data['is_featured'] ?? false),
            'published_at' => $isPublished ? CarbonImmutable::now() : null,
            'author_id' => $actor->id,
        ]);

        $audit->log(
            action: 'cms.post.created',
            summary: "Published blog post \"{$post->title}\"",
            actor: $actor,
            auditable: $post,
        );

        return back()->with('success', __('Blog post saved.'));
    }

    public function updatePost(Request $request, CmsPost $cmsPost, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContentManage->value), 403);

        $data = $request->validate([
            'is_published' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['is_published']) && (bool) $data['is_published'] && $cmsPost->published_at === null) {
            $data['published_at'] = CarbonImmutable::now();
        }

        $cmsPost->fill($data)->save();

        $audit->log(
            action: 'cms.post.updated',
            summary: "Updated blog post \"{$cmsPost->title}\"",
            actor: $actor,
            auditable: $cmsPost,
        );

        return back()->with('success', __('Blog post updated.'));
    }

    public function destroyPost(Request $request, CmsPost $cmsPost, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContentManage->value), 403);

        $title = $cmsPost->title;
        $cmsPost->delete();

        $audit->log(action: 'cms.post.deleted', summary: "Deleted blog post \"{$title}\"", actor: $actor);

        return back()->with('success', __('Blog post removed.'));
    }

    public function storeBanner(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContentManage->value), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'min:4', 'max:140'],
            'subtitle' => ['nullable', 'string', 'max:240'],
            'cta_label' => ['nullable', 'string', 'max:60'],
            'cta_url' => ['nullable', 'string', 'max:200'],
            'placement' => ['required', Rule::in(['home_hero', 'marketplace_top', 'dashboard_notice'])],
            'tone' => ['required', Rule::in(['brand', 'emerald', 'amber'])],
        ]);

        $banner = CmsBanner::query()->create([...$data, 'is_active' => true, 'sort_order' => 1]);

        $audit->log(action: 'cms.banner.created', summary: "Created banner \"{$banner->title}\"", actor: $actor, auditable: $banner);

        return back()->with('success', __('Banner created.'));
    }

    public function toggleBanner(Request $request, CmsBanner $cmsBanner, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContentManage->value), 403);

        $cmsBanner->forceFill(['is_active' => ! $cmsBanner->is_active])->save();

        $audit->log(
            action: 'cms.banner.toggled',
            summary: ($cmsBanner->is_active ? 'Enabled' : 'Disabled')." banner \"{$cmsBanner->title}\"",
            actor: $actor,
            auditable: $cmsBanner,
        );

        return back()->with('success', __('Banner state updated.'));
    }

    public function storeFaq(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContentManage->value), 403);

        $data = $request->validate([
            'question' => ['required', 'string', 'min:6', 'max:240'],
            'answer' => ['required', 'string', 'min:10', 'max:2000'],
            'audience' => ['required', Rule::in(['all', 'buyer', 'seller'])],
        ]);

        $faq = CmsFaq::query()->create([...$data, 'is_active' => true, 'sort_order' => 10]);

        $audit->log(action: 'cms.faq.created', summary: "Added FAQ \"{$faq->question}\"", actor: $actor, auditable: $faq);

        return back()->with('success', __('FAQ entry added.'));
    }

    public function destroyFaq(Request $request, CmsFaq $cmsFaq, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContentManage->value), 403);

        $q = $cmsFaq->question;
        $cmsFaq->delete();

        $audit->log(action: 'cms.faq.deleted', summary: "Removed FAQ \"{$q}\"", actor: $actor);

        return back()->with('success', __('FAQ deleted.'));
    }
}
