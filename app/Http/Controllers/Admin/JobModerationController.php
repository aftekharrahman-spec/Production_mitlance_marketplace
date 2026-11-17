<?php

namespace App\Http\Controllers\Admin;

use App\Enums\JobStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\ProjectJob;
use App\Models\User;
use App\Notifications\MarketplaceAlert;
use App\Services\AuditLogger;
use App\Services\Jobs\ConnectsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class JobModerationController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::JobsModerate->value), 403);

        $statusFilter = $request->string('status', 'open')->toString();
        $search = trim($request->string('q')->toString());
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';

        $counts = ProjectJob::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $jobs = ProjectJob::query()
            ->when(
                in_array($statusFilter, array_map(fn (JobStatus $s) => $s->value, JobStatus::cases()), true),
                fn ($q) => $q->where('status', $statusFilter),
            )
            ->when($search !== '', fn ($q) => $q->where('title', 'like', $like)->orWhere('slug', 'like', $like))
            ->with(['buyer:id,name,username,email', 'category:id,name'])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('admin/jobs/index', [
            'filters' => [
                'status' => $statusFilter,
                'q' => $search,
            ],
            'counts' => [
                'open' => (int) ($counts[JobStatus::Open->value] ?? 0),
                'in_review' => (int) ($counts[JobStatus::InReview->value] ?? 0),
                'hired' => (int) ($counts[JobStatus::Hired->value] ?? 0),
                'closed' => (int) ($counts[JobStatus::Closed->value] ?? 0),
                'cancelled' => (int) ($counts[JobStatus::Cancelled->value] ?? 0),
            ],
            'jobs' => collect($jobs->items())->map(fn (ProjectJob $j) => [
                'id' => $j->id,
                'title' => $j->title,
                'slug' => $j->slug,
                'category_name' => $j->category->name,
                'contract_type' => $j->contract_type->label(),
                'budget_max_cents' => $j->budget_max_cents,
                'proposals_count' => $j->proposals_count,
                'status' => $j->status->value,
                'status_label' => $j->status->label(),
                'buyer' => [
                    'id' => $j->buyer->id,
                    'name' => $j->buyer->name,
                    'username' => $j->buyer->username,
                ],
                'created_at' => $j->created_at?->toIso8601String(),
            ])->values(),
            'pagination' => [
                'current_page' => $jobs->currentPage(),
                'last_page' => $jobs->lastPage(),
                'total' => $jobs->total(),
                'prev_url' => $jobs->previousPageUrl(),
                'next_url' => $jobs->nextPageUrl(),
            ],
        ]);
    }

    public function moderate(
        Request $request,
        ProjectJob $projectJob,
        ConnectsService $connects,
        AuditLogger $audit,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::JobsModerate->value), 403);

        $data = $request->validate([
            'action' => ['required', Rule::in(['close', 'cancel', 'reopen'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $actionName = (string) $data['action'];
        $previous = $projectJob->status->value;
        $refunded = 0;

        if ($actionName === 'reopen') {
            if ($projectJob->status === JobStatus::Hired) {
                return back()->with('error', __('Hired jobs already have active contracts and cannot be reopened.'));
            }

            $projectJob->forceFill([
                'status' => JobStatus::Open,
                'closed_at' => null,
            ])->save();
        } else {
            $nextStatus = $actionName === 'cancel' ? JobStatus::Cancelled : JobStatus::Closed;

            $refunded = DB::transaction(function () use ($projectJob, $nextStatus, $connects): int {
                $wasOpen = $projectJob->status->acceptsProposals();
                $projectJob->forceFill([
                    'status' => $nextStatus,
                    'closed_at' => CarbonImmutable::now(),
                ])->save();

                return $wasOpen ? $connects->refundForClosedJob($projectJob) : 0;
            });

            $projectJob->buyer->notify(new MarketplaceAlert(
                category: 'orders',
                title: "Job Moderated: \"{$projectJob->title}\"",
                body: 'Admin updated your job status to '.$nextStatus->label().(isset($data['reason']) && $data['reason'] !== '' ? ". Reason: {$data['reason']}" : '.'),
                actionUrl: route('jobs.mine.show', $projectJob->id, absolute: false),
                actionLabel: 'Inspect Job',
                meta: ['project_job_id' => $projectJob->id],
            ));
        }

        $audit->log(
            action: 'job.moderated',
            summary: "Moderated job \"{$projectJob->title}\" ({$previous} -> {$projectJob->status->value})",
            actor: $actor,
            auditable: $projectJob,
            metadata: ['action' => $actionName, 'refunded_connects_applicants' => $refunded, 'reason' => $data['reason'] ?? null],
        );

        return back()->with('success', $refunded > 0
            ? __("Job {$projectJob->status->label()} and refunded Connects to {$refunded} applicant(s).")
            : __("Job status updated to {$projectJob->status->label()}."));
    }
}
