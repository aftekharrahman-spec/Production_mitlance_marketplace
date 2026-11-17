<?php

namespace App\Http\Controllers\Support;

use App\Enums\GigMediaType;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\ContractMilestone;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\OrderRequirementAnswer;
use App\Models\User;
use App\Presenters\ContractPresenter;
use App\Presenters\InboxPresenter;
use App\Presenters\OrderPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InspectionController extends Controller
{
    public function showOrder(Request $request, Order $order): Response
    {
        Gate::authorize('view', $order);

        /** @var User $staff */
        $staff = $request->user();

        $order->load([
            'buyer:id,name,username,avatar_path,country_code',
            'seller:id,name,username,avatar_path,country_code',
            'gig.media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            'latestPayment.invoice:id,payment_id,invoice_number',
            'requirementAnswers',
            'deliveries',
            'revisions',
            'extensionRequests',
            'cancellationRequests',
            'events.actor:id,name',
            'reviews.reviewer:id,name,username,avatar_path',
            'dispute',
        ]);

        return Inertia::render('orders/show', [
            'order' => OrderPresenter::workspace($order, $staff),
        ]);
    }

    public function downloadOrderRequirement(Order $order, OrderRequirementAnswer $answer): StreamedResponse
    {
        Gate::authorize('view', $order);
        abort_unless($answer->order_id === $order->id && $answer->file_path, 404);

        $disk = $answer->file_disk ?? 'local';
        abort_unless(Storage::disk($disk)->exists($answer->file_path), 404);

        return Storage::disk($disk)->download($answer->file_path, $answer->file_original_name ?? 'requirement-attachment');
    }

    public function downloadOrderDelivery(Order $order, OrderDelivery $delivery, int $index): StreamedResponse
    {
        Gate::authorize('view', $order);
        abort_unless($delivery->order_id === $order->id, 404);

        $files = $delivery->files ?? [];
        $file = $files[$index] ?? null;
        abort_if(! is_array($file) || empty($file['path']), 404);

        $disk = (string) $file['disk'];
        $path = (string) $file['path'];
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, (string) $file['original_name']);
    }

    public function showContract(Request $request, Contract $contract): Response
    {
        Gate::authorize('view', $contract);

        /** @var User $staff */
        $staff = $request->user();

        $contract->load([
            'buyer:id,name,username,avatar_path',
            'seller:id,name,username,avatar_path',
            'milestones',
            'timesheets',
            'reviews.reviewer:id,name,username,avatar_path',
            'dispute',
        ]);

        return Inertia::render('contracts/show', [
            'contract' => ContractPresenter::workspace($contract, $staff),
        ]);
    }

    public function downloadContractMilestoneFile(Contract $contract, ContractMilestone $milestone, int $index): StreamedResponse
    {
        Gate::authorize('view', $contract);
        abort_unless($milestone->contract_id === $contract->id, 404);

        $files = $milestone->submissions ?? [];
        $file = $files[$index] ?? null;
        abort_if(! is_array($file) || empty($file['path']), 404);

        $disk = (string) $file['disk'];
        $path = (string) $file['path'];
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, (string) $file['original_name']);
    }

    public function showConversation(Request $request, Conversation $conversation): Response
    {
        Gate::authorize('inspectReadOnly', $conversation);

        /** @var User $staff */
        $staff = $request->user();

        $conversation->load([
            'participantOne:id,name,username,email',
            'participantTwo:id,name,username,email',
            'contextGig:id,title,slug',
        ]);

        $messages = $conversation->messages()
            ->with(['sender:id,name,avatar_path', 'customOffer.gig:id,title'])
            ->orderBy('id')
            ->limit(250)
            ->get()
            ->map(fn (Message $m) => InboxPresenter::message($m, $staff))
            ->values();

        return Inertia::render('support/conversation-show', [
            'conversation' => [
                'id' => $conversation->id,
                'participant_one' => [
                    'id' => $conversation->participantOne->id,
                    'name' => $conversation->participantOne->name,
                    'username' => $conversation->participantOne->username,
                    'email' => $conversation->participantOne->email,
                ],
                'participant_two' => [
                    'id' => $conversation->participantTwo->id,
                    'name' => $conversation->participantTwo->name,
                    'username' => $conversation->participantTwo->username,
                    'email' => $conversation->participantTwo->email,
                ],
                'context_gig' => $conversation->contextGig ? [
                    'title' => $conversation->contextGig->title,
                ] : null,
            ],
            'messages' => $messages,
        ]);
    }
}
