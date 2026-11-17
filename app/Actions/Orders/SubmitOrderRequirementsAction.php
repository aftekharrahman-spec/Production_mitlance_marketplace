<?php

namespace App\Actions\Orders;

use App\Enums\GigRequirementType;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderRequirementAnswer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubmitOrderRequirementsAction
{
    /**
     * @param  array<int, array<string, mixed>>  $answersByReqId
     */
    public function execute(Order $order, User $buyer, array $answersByReqId): Order
    {
        return DB::transaction(function () use ($order, $buyer, $answersByReqId) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::RequirementsPending) {
                throw ValidationException::withMessages([
                    'requirements' => __('Order requirements have already been submitted.'),
                ]);
            }

            $snapshot = $locked->requirements_snapshot ?? [];

            foreach ($snapshot as $idx => $req) {
                $reqId = (int) $req['id'];
                $input = $answersByReqId[$reqId] ?? [];
                $type = GigRequirementType::from((string) $req['type']);
                $isRequired = (bool) $req['is_required'];

                $text = isset($input['text']) ? trim((string) $input['text']) : null;
                $options = isset($input['options']) && is_array($input['options']) ? array_values(array_filter(array_map('strval', $input['options']))) : null;
                $file = $input['file'] ?? null;

                if ($isRequired) {
                    $missing = match ($type) {
                        GigRequirementType::FreeText => $text === null || $text === '',
                        GigRequirementType::Url => $text === null || filter_var($text, FILTER_VALIDATE_URL) === false,
                        GigRequirementType::MultipleChoice => $options === null || $options === [],
                        GigRequirementType::File => ! $file instanceof UploadedFile,
                    };

                    if ($missing) {
                        throw ValidationException::withMessages([
                            "answers.{$reqId}" => __('Question :num requires a valid response.', ['num' => $idx + 1]),
                        ]);
                    }
                } elseif ($type === GigRequirementType::Url && $text !== null && $text !== '' && filter_var($text, FILTER_VALIDATE_URL) === false) {
                    throw ValidationException::withMessages([
                        "answers.{$reqId}" => __('Question :num must be a valid URL.', ['num' => $idx + 1]),
                    ]);
                }

                $fileMeta = [
                    'file_disk' => null,
                    'file_path' => null,
                    'file_original_name' => null,
                    'file_mime' => null,
                    'file_size_bytes' => null,
                ];

                if ($file instanceof UploadedFile) {
                    $storedPath = $file->store("orders/{$locked->id}/requirements", 'local');
                    $fileMeta = [
                        'file_disk' => 'local',
                        'file_path' => $storedPath,
                        'file_original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                        'file_mime' => $file->getMimeType(),
                        'file_size_bytes' => $file->getSize(),
                    ];
                }

                OrderRequirementAnswer::query()->create([
                    'order_id' => $locked->id,
                    'gig_requirement_id' => $reqId,
                    'question' => (string) $req['question'],
                    'type' => $type->value,
                    'answer_text' => $text !== '' ? $text : null,
                    'answer_json' => $options !== [] ? $options : null,
                    ...$fileMeta,
                ]);
            }

            $now = CarbonImmutable::now();
            $dueAt = $now->addDays($locked->delivery_days + $locked->extra_days);

            $locked->forceFill([
                'status' => OrderStatus::InProgress,
                'requirements_submitted_at' => $now,
                'started_at' => $now,
                'due_at' => $dueAt,
            ])->save();

            $locked->gig()->increment('orders_count');

            $locked->recordEvent(
                actorId: $buyer->id,
                type: 'requirements_submitted',
                summary: 'Buyer submitted project requirements. Work is now in progress.',
            );

            return $locked;
        });
    }
}
