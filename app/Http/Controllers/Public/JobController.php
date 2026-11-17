<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ProjectJob;
use App\Models\Skill;
use App\Models\User;
use App\Presenters\JobPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JobController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim($request->string('q')->toString());
        $catSlug = $request->string('category')->toString();
        $contractType = $request->string('type')->toString();
        $level = $request->string('level')->toString();
        $skillSlug = $request->string('skill')->toString();
        $sort = $request->string('sort', 'newest')->toString();

        $jobs = ProjectJob::query()
            ->publiclyBrowseable()
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
                $query->where(fn ($sub) => $sub->where('title', 'like', $like)->orWhere('description', 'like', $like));
            })
            ->when($catSlug !== '', fn ($query) => $query->whereHas('category', fn ($cq) => $cq->where('slug', $catSlug)))
            ->when(in_array($contractType, ['fixed', 'hourly'], true), fn ($query) => $query->where('contract_type', $contractType))
            ->when(in_array($level, ['entry', 'intermediate', 'expert'], true), fn ($query) => $query->where('experience_level', $level))
            ->when($skillSlug !== '', fn ($query) => $query->whereHas('skills', fn ($sq) => $sq->where('slug', $skillSlug)))
            ->with([
                'category:id,name,slug',
                'subcategory:id,name,slug',
                'skills:id,name,slug',
                'buyer:id,name,username,country_code',
            ])
            ->when($sort === 'budget_desc', fn ($query) => $query->orderByDesc('budget_max_cents'))
            ->when($sort === 'budget_asc', fn ($query) => $query->orderBy('budget_max_cents'))
            ->when($sort === 'fewest_proposals', fn ($query) => $query->orderBy('proposals_count'))
            ->when(! in_array($sort, ['budget_desc', 'budget_asc', 'fewest_proposals'], true), fn ($query) => $query->latest('id'))
            ->paginate(12)
            ->withQueryString();

        /** @var User|null $viewer */
        $viewer = $request->user();

        return Inertia::render('jobs/index', [
            'jobs' => collect($jobs->items())->map(fn (ProjectJob $j) => JobPresenter::card($j))->values(),
            'pagination' => [
                'current_page' => $jobs->currentPage(),
                'last_page' => $jobs->lastPage(),
                'total' => $jobs->total(),
                'prev_url' => $jobs->previousPageUrl(),
                'next_url' => $jobs->nextPageUrl(),
            ],
            'categories' => Category::query()->where('level', 1)->where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'slug']),
            'popularSkills' => Skill::query()->where('is_active', true)->orderBy('name')->limit(20)->get(['id', 'name', 'slug']),
            'filters' => [
                'q' => $q,
                'category' => $catSlug,
                'type' => $contractType,
                'level' => $level,
                'skill' => $skillSlug,
                'sort' => $sort,
            ],
            'viewerConnects' => $viewer && $viewer->isSeller() ? $viewer->connects_balance : null,
        ]);
    }

    public function show(Request $request, ProjectJob $projectJob): Response
    {
        Gate::authorize('view', $projectJob);

        $projectJob->load([
            'category:id,name,slug',
            'subcategory:id,name,slug',
            'skills:id,name,slug',
            'buyer:id,name,username,country_code',
        ]);

        /** @var User|null $viewer */
        $viewer = $request->user();
        $viewerProposal = $viewer && $viewer->isSeller()
            ? $projectJob->proposals()->where('seller_id', $viewer->id)->with('contract:id,proposal_id')->first()
            : null;

        return Inertia::render('jobs/show', [
            'job' => JobPresenter::detail($projectJob, $viewer, $viewerProposal),
        ]);
    }

    public function downloadAttachment(ProjectJob $projectJob, int $index): StreamedResponse
    {
        Gate::authorize('view', $projectJob);

        $files = $projectJob->attachments ?? [];
        $file = $files[$index] ?? null;
        abort_if(! is_array($file) || empty($file['path']), 404);

        $disk = $file['disk'];
        $path = $file['path'];
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, $file['original_name']);
    }
}
