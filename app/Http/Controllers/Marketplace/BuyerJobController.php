<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\JobContractType;
use App\Enums\JobDuration;
use App\Enums\JobExperienceLevel;
use App\Enums\JobStatus;
use App\Enums\JobVisibility;
use App\Enums\Role as RoleEnum;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ProjectJob;
use App\Models\ProjectJobInvitation;
use App\Models\Proposal;
use App\Models\SellerProfile;
use App\Models\Skill;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Presenters\JobPresenter;
use App\Services\Jobs\ConnectsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuyerJobController extends Controller
{
    public function mine(Request $request): Response
    {
        /** @var User $buyer */
        $buyer = $request->user();

        $jobs = $buyer->postedJobs()
            ->with(['category:id,name,slug', 'subcategory:id,name,slug', 'skills:id,name,slug', 'buyer:id,name,username,country_code'])
            ->latest('id')
            ->paginate(12);

        return Inertia::render('jobs/mine', [
            'jobs' => collect($jobs->items())->map(fn (ProjectJob $j) => JobPresenter::card($j))->values(),
            'pagination' => [
                'current_page' => $jobs->currentPage(),
                'last_page' => $jobs->lastPage(),
                'total' => $jobs->total(),
                'prev_url' => $jobs->previousPageUrl(),
                'next_url' => $jobs->nextPageUrl(),
            ],
        ]);
    }

    public function create(): Response
    {
        $categories = Category::query()
            ->where('level', 1)
            ->where('is_active', true)
            ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        return Inertia::render('jobs/create', [
            'categories' => $categories->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'subcategories' => $c->children->map(fn (Category $s) => ['id' => $s->id, 'name' => $s->name])->values(),
            ])->values(),
            'skills' => Skill::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'category_id']),
        ]);
    }

    public function store(Request $request, ConnectsService $connects): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:10', 'max:150'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['required', 'string', 'min:50', 'max:5000'],
            'contract_type' => ['required', Rule::enum(JobContractType::class)],
            'budget_min_dollars' => ['nullable', 'integer', 'min:5', 'max:200000'],
            'budget_max_dollars' => ['required', 'integer', 'min:5', 'max:200000'],
            'estimated_duration' => ['required', Rule::enum(JobDuration::class)],
            'experience_level' => ['required', Rule::enum(JobExperienceLevel::class)],
            'visibility' => ['required', Rule::enum(JobVisibility::class)],
            'skill_ids' => ['required', 'array', 'min:1', 'max:8'],
            'skill_ids.*' => ['integer', 'exists:skills,id'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:20480'],
        ]);

        if (! empty($data['budget_min_dollars']) && (int) $data['budget_min_dollars'] > (int) $data['budget_max_dollars']) {
            return back()->withErrors(['budget_min_dollars' => __('Minimum budget cannot exceed maximum budget.')]);
        }

        /** @var User $buyer */
        $buyer = $request->user();
        $contractType = JobContractType::from((string) $data['contract_type']);
        $maxCents = (int) $data['budget_max_dollars'] * 100;
        $minCents = ! empty($data['budget_min_dollars']) ? (int) $data['budget_min_dollars'] * 100 : null;

        /** @var array<int, mixed> $rawFiles */
        $rawFiles = is_array($request->file('attachments', [])) ? $request->file('attachments', []) : [];
        /** @var array<int, UploadedFile> $files */
        $files = array_values(array_filter($rawFiles, fn (mixed $f): bool => $f instanceof UploadedFile));

        $job = DB::transaction(function () use ($buyer, $data, $contractType, $minCents, $maxCents, $connects, $files) {
            $created = ProjectJob::query()->create([
                'buyer_id' => $buyer->id,
                'category_id' => (int) $data['category_id'],
                'subcategory_id' => ! empty($data['subcategory_id']) ? (int) $data['subcategory_id'] : null,
                'title' => trim((string) $data['title']),
                'slug' => ProjectJob::generateSlug((string) $data['title']),
                'description' => trim((string) $data['description']),
                'contract_type' => $contractType,
                'budget_min_cents' => $minCents,
                'budget_max_cents' => $maxCents,
                'estimated_duration' => JobDuration::from((string) $data['estimated_duration']),
                'experience_level' => JobExperienceLevel::from((string) $data['experience_level']),
                'visibility' => JobVisibility::from((string) $data['visibility']),
                'connects_cost' => $connects->jobCostForBudget($maxCents, $contractType),
                'status' => JobStatus::Open,
                'published_at' => CarbonImmutable::now(),
            ]);

            $created->skills()->sync(array_values(array_unique(array_map('intval', $data['skill_ids']))));

            if ($files !== []) {
                $stored = [];
                foreach ($files as $file) {
                    $path = $file->store("jobs/{$created->id}/brief", 'local');
                    $stored[] = [
                        'disk' => 'local',
                        'path' => $path,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                        'mime_type' => (string) ($file->getMimeType() ?? 'application/octet-stream'),
                        'size_bytes' => (int) $file->getSize(),
                    ];
                }
                $created->forceFill(['attachments' => $stored])->save();
            }

            return $created;
        });

        return redirect()->route('jobs.mine.show', $job)->with('success', __('Job posted live!'));
    }

    public function manage(Request $request, ProjectJob $projectJob): Response
    {
        Gate::authorize('manage', $projectJob);

        $projectJob->load([
            'category:id,name,slug',
            'subcategory:id,name,slug',
            'skills:id,name,slug',
            'buyer:id,name,username,country_code',
            'proposals.seller:id,name,username,avatar_path,country_code',
            'proposals.seller.sellerProfile:id,user_id,display_name,level,rating_avg,reviews_count',
            'proposals.contract:id,proposal_id',
            'invitations.seller:id,name,username,avatar_path',
        ]);

        return Inertia::render('jobs/manage', [
            'job' => JobPresenter::detail($projectJob, $request->user()),
            'proposals' => $projectJob->proposals->map(function (Proposal $p) {
                /** @var SellerProfile|null $profile */
                $profile = $p->seller->sellerProfile;

                return [
                    ...JobPresenter::proposalSummary($p),
                    'seller' => [
                        'id' => $p->seller->id,
                        'name' => $profile !== null ? $profile->display_name : $p->seller->name,
                        'username' => $p->seller->username,
                        'avatar' => $p->seller->avatar,
                        'country_code' => $p->seller->country_code,
                        'level' => $p->seller->sellerLevel()->label(),
                        'rating_avg' => $profile?->rating_avg,
                        'reviews_count' => $profile !== null ? $profile->reviews_count : 0,
                    ],
                ];
            })->values(),
            'invitations' => $projectJob->invitations->map(fn (ProjectJobInvitation $inv) => [
                'id' => $inv->id,
                'seller_name' => $inv->seller->name,
                'seller_username' => $inv->seller->username,
                'message' => $inv->message,
                'created_at' => $inv->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function invite(Request $request, ProjectJob $projectJob): RedirectResponse
    {
        Gate::authorize('manage', $projectJob);

        $data = $request->validate([
            'username' => ['required', 'string'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();

        $seller = User::marketplaceMembers()
            ->where('username', strtolower(trim((string) $data['username'])))
            ->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->where('name', RoleEnum::Seller->value))
            ->first();

        if (! $seller || $seller->id === $buyer->id) {
            return back()->withErrors(['username' => __('No active freelancer found with that username.')]);
        }

        ProjectJobInvitation::query()->updateOrCreate(
            ['project_job_id' => $projectJob->id, 'seller_id' => $seller->id],
            ['invited_by' => $buyer->id, 'message' => isset($data['message']) ? trim((string) $data['message']) : null],
        );

        $seller->notify(new MarketplaceAlert(
            category: 'offers',
            title: "You Were Invited to Apply: \"{$projectJob->title}\"",
            body: "{$buyer->name} invited you to submit a proposal on their project.",
            actionUrl: route('jobs.show', $projectJob, absolute: false),
            actionLabel: 'View Job Brief',
            meta: ['project_job_id' => $projectJob->id],
        ));

        return back()->with('success', __("Invitation sent to @{$seller->username}."));
    }

    public function close(ProjectJob $projectJob, ConnectsService $connects): RedirectResponse
    {
        Gate::authorize('manage', $projectJob);

        if (! $projectJob->status->acceptsProposals()) {
            return back()->with('error', __('Only open jobs can be closed.'));
        }

        $refundedCount = DB::transaction(function () use ($projectJob, $connects) {
            $projectJob->forceFill([
                'status' => JobStatus::Closed,
                'closed_at' => CarbonImmutable::now(),
            ])->save();

            return $connects->refundForClosedJob($projectJob);
        });

        return back()->with('success', $refundedCount > 0
            ? __('Job closed and Connects refunded to :n applicants.', ['n' => $refundedCount])
            : __('Job closed cleanly.'));
    }

    public function downloadProposalAttachment(Proposal $proposal, int $index): StreamedResponse
    {
        Gate::authorize('view', $proposal);

        $files = $proposal->attachments ?? [];
        $file = $files[$index] ?? null;
        abort_if(! is_array($file) || empty($file['path']), 404);

        $disk = $file['disk'];
        $path = $file['path'];
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, $file['original_name']);
    }
}
