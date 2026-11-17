<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Gig;
use App\Models\GigTag;
use App\Models\ProjectJob;
use App\Models\Skill;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TaxonomyController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CategoriesManage->value), 403);

        $categories = Category::query()
            ->with('parent:id,name,level')
            ->orderBy('level')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $c) => [
                'id' => $c->id,
                'parent_id' => $c->parent_id,
                'parent_name' => $c->parent?->name,
                'level' => $c->level,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
                'icon' => $c->icon,
                'service_type_required' => $c->service_type_required,
                'is_active' => $c->is_active,
                'sort_order' => $c->sort_order,
            ])
            ->values();

        $skills = Skill::query()
            ->with('category:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (Skill $s) => [
                'id' => $s->id,
                'category_id' => $s->category_id,
                'category_name' => $s->category !== null ? $s->category->name : 'Global',
                'name' => $s->name,
                'slug' => $s->slug,
                'is_active' => $s->is_active,
            ])
            ->values();

        $topTags = GigTag::query()
            ->selectRaw('slug, MAX(tag) as tag, COUNT(*) as uses_count')
            ->groupBy('slug')
            ->orderByDesc('uses_count')
            ->limit(25)
            ->get()
            ->map(fn ($row) => [
                'slug' => (string) $row->slug,
                'tag' => (string) $row->tag,
                'uses_count' => (int) $row->getAttribute('uses_count'),
            ])
            ->values();

        return Inertia::render('admin/categories/index', [
            'categories' => $categories,
            'skills' => $skills,
            'topTags' => $topTags,
        ]);
    }

    public function storeCategory(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CategoriesManage->value), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'level' => ['required', Rule::in([1, 2, 3])],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:40'],
            'service_type_required' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $level = (int) $data['level'];
        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($level === 1 && $parentId !== null) {
            return back()->with('error', __('Root Level 1 categories cannot have a parent.'));
        }

        if ($level > 1) {
            $parent = $parentId ? Category::query()->find($parentId) : null;
            if ($parent === null || $parent->level !== ($level - 1)) {
                return back()->with('error', __("Level {$level} category requires a valid Level ".($level - 1).' parent.'));
            }
        }

        $baseSlug = Str::slug((string) $data['name']);
        $slug = $baseSlug;
        $i = 1;
        while (Category::query()->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$i}";
            $i++;
        }

        $category = Category::query()->create([
            'parent_id' => $parentId,
            'level' => $level,
            'name' => trim((string) $data['name']),
            'slug' => $slug,
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'icon' => isset($data['icon']) && trim((string) $data['icon']) !== '' ? trim((string) $data['icon']) : 'layers',
            'service_type_required' => (bool) ($data['service_type_required'] ?? false),
            'is_active' => true,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        $audit->log(
            action: 'taxonomy.category.created',
            summary: "Created Level {$level} category \"{$category->name}\"",
            actor: $actor,
            auditable: $category,
        );

        return back()->with('success', __("Category \"{$category->name}\" created."));
    }

    public function updateCategory(Request $request, Category $category, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CategoriesManage->value), 403);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:999'],
            'service_type_required' => ['sometimes', 'boolean'],
        ]);

        $category->fill($data)->save();

        $audit->log(
            action: 'taxonomy.category.updated',
            summary: "Updated category \"{$category->name}\"",
            actor: $actor,
            auditable: $category,
            metadata: $data,
        );

        return back()->with('success', __("Updated category \"{$category->name}\"."));
    }

    public function destroyCategory(Request $request, Category $category, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CategoriesManage->value), 403);

        if ($category->children()->exists()) {
            return back()->with('error', __('Delete child subcategories or service types before deleting this category.'));
        }

        $hasGigs = Gig::withTrashed()
            ->where(fn ($q) => $q->where('category_id', $category->id)
                ->orWhere('subcategory_id', $category->id)
                ->orWhere('service_type_id', $category->id))
            ->exists();

        $hasJobs = ProjectJob::withTrashed()
            ->where(fn ($q) => $q->where('category_id', $category->id)->orWhere('subcategory_id', $category->id))
            ->exists();

        if ($hasGigs || $hasJobs) {
            return back()->with('error', __('Category has existing gigs or jobs; deactivate it instead of deleting.'));
        }

        $name = $category->name;
        $category->delete();

        $audit->log(
            action: 'taxonomy.category.deleted',
            summary: "Deleted unused category \"{$name}\"",
            actor: $actor,
        );

        return back()->with('success', __("Category \"{$name}\" removed."));
    }

    public function storeSkill(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CategoriesManage->value), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $baseSlug = Str::slug((string) $data['name']);
        $slug = $baseSlug;
        $i = 1;
        while (Skill::query()->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$i}";
            $i++;
        }

        $skill = Skill::query()->create([
            'name' => trim((string) $data['name']),
            'slug' => $slug,
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
            'is_active' => true,
        ]);

        $audit->log(
            action: 'taxonomy.skill.created',
            summary: "Created skill \"{$skill->name}\"",
            actor: $actor,
            auditable: $skill,
        );

        return back()->with('success', __("Skill \"{$skill->name}\" added."));
    }

    public function updateSkill(Request $request, Skill $skill, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CategoriesManage->value), 403);

        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $skill->forceFill(['is_active' => (bool) $data['is_active']])->save();

        $audit->log(
            action: 'taxonomy.skill.updated',
            summary: ($skill->is_active ? 'Activated' : 'Disabled')." skill \"{$skill->name}\"",
            actor: $actor,
            auditable: $skill,
        );

        return back()->with('success', __('Skill status updated.'));
    }

    public function pruneTag(Request $request, string $slug, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::CategoriesManage->value), 403);

        $deleted = GigTag::query()->where('slug', $slug)->delete();

        $audit->log(
            action: 'taxonomy.tag.pruned',
            summary: "Removed tag \"{$slug}\" across {$deleted} gig(s)",
            actor: $actor,
            metadata: ['slug' => $slug, 'removed_count' => $deleted],
        );

        return back()->with('success', __("Tag \"{$slug}\" removed from {$deleted} gig(s)."));
    }
}
