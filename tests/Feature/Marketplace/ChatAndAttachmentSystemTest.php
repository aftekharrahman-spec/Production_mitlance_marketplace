<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    Storage::fake('local');
});

test('buyer and seller can start a conversation, exchange messages, and poll incremental updates with read receipts', function () {
    $buyer = User::factory()->buyer()->create(['status' => 'active']);
    $seller = User::factory()->seller()->create(['status' => 'active', 'username' => 'chat_seller_pro']);

    // Buyer starts conversation with seller
    $startResponse = $this->actingAs($buyer)->post(route('inbox.start'), [
        'username' => 'chat_seller_pro',
    ]);

    $conversation = Conversation::query()->firstOrFail();
    $startResponse->assertRedirect(route('inbox.show', $conversation));

    // Buyer sends a text message via JSON API
    $sendRes = $this->actingAs($buyer)->postJson(route('inbox.messages.store', $conversation), [
        'body' => 'Hello Sofia! Can we discuss the architecture requirements?',
    ]);

    $sendRes->assertCreated()
        ->assertJsonPath('message.body', 'Hello Sofia! Can we discuss the architecture requirements?')
        ->assertJsonPath('message.is_mine', true);

    $firstMessageId = (int) $sendRes->json('message.id');

    // Seller polls for new messages after 0 -> receives buyer's message and marks it read
    $pollRes = $this->actingAs($seller)->getJson(route('inbox.poll', $conversation).'?after_id=0');
    $pollRes->assertOk()
        ->assertJsonCount(1, 'messages')
        ->assertJsonPath('messages.0.id', $firstMessageId)
        ->assertJsonPath('messages.0.is_mine', false);

    // Buyer polls -> sees counterparty_read_message_id updated to firstMessageId ("Seen" state)
    $buyerPoll = $this->actingAs($buyer)->getJson(route('inbox.poll', $conversation).'?after_id='.$firstMessageId);
    $buyerPoll->assertOk()
        ->assertJsonCount(0, 'messages')
        ->assertJsonPath('counterparty_read_message_id', $firstMessageId);
});

test('buyer and seller can upload and send image, video, pdf, and archive attachments with kind classification', function () {
    $buyer = User::factory()->buyer()->create(['status' => 'active']);
    $seller = User::factory()->seller()->create(['status' => 'active']);
    $conversation = Conversation::forPair($buyer->id, $seller->id);

    $imageFile = UploadedFile::fake()->image('wireframe-mockup.png', 800, 600);
    $videoFile = UploadedFile::fake()->create('demo-walkthrough.mp4', 512, 'video/mp4');
    $pdfFile = UploadedFile::fake()->create('project-specification.pdf', 256, 'application/pdf');
    $zipFile = UploadedFile::fake()->create('assets-bundle.zip', 128, 'application/zip');

    // Buyer uploads image + pdf + video + zip in one message
    $res = $this->actingAs($buyer)->postJson(route('inbox.messages.store', $conversation), [
        'body' => 'Here are the wireframe image, walkthrough video, PDF spec, and asset archive.',
        'attachments' => [$imageFile, $videoFile, $pdfFile, $zipFile],
    ]);

    $res->assertCreated()
        ->assertJsonCount(4, 'message.attachments')
        ->assertJsonPath('message.attachments.0.original_name', 'wireframe-mockup.png')
        ->assertJsonPath('message.attachments.0.kind', 'image')
        ->assertJsonPath('message.attachments.1.original_name', 'demo-walkthrough.mp4')
        ->assertJsonPath('message.attachments.1.kind', 'video')
        ->assertJsonPath('message.attachments.2.original_name', 'project-specification.pdf')
        ->assertJsonPath('message.attachments.2.kind', 'pdf')
        ->assertJsonPath('message.attachments.3.original_name', 'assets-bundle.zip')
        ->assertJsonPath('message.attachments.3.kind', 'archive');

    // Seller replies with an attachment-only message (no text body required when attachment is present)
    $sellerPdf = UploadedFile::fake()->create('architecture-proposal.pdf', 180, 'application/pdf');
    $sellerRes = $this->actingAs($seller)->postJson(route('inbox.messages.store', $conversation), [
        'attachments' => [$sellerPdf],
    ]);

    $sellerRes->assertCreated()
        ->assertJsonPath('message.body', null)
        ->assertJsonPath('message.attachments.0.original_name', 'architecture-proposal.pdf')
        ->assertJsonPath('message.attachments.0.kind', 'pdf');
});

test('attachment preview endpoint supports inline display, ETag 304 caching, HTTP 206 byte-range video streaming, and attachment download', function () {
    $buyer = User::factory()->buyer()->create(['status' => 'active']);
    $seller = User::factory()->seller()->create(['status' => 'active']);
    $conversation = Conversation::forPair($buyer->id, $seller->id);

    $videoBytes = str_repeat('MITLANCE_VIDEO_STREAM_DATA_', 100); // 2700 bytes
    $videoFile = UploadedFile::fake()->createWithContent('product-demo.mp4', $videoBytes);

    $res = $this->actingAs($seller)->postJson(route('inbox.messages.store', $conversation), [
        'body' => 'Streaming demo video',
        'attachments' => [$videoFile],
    ]);
    $res->assertCreated();

    $message = Message::query()->latest('id')->firstOrFail();

    // 1. Inline Preview (200 OK with ETag & Accept-Ranges: bytes)
    $previewUrl = route('inbox.attachments.preview', [
        'conversation' => $conversation->id,
        'message' => $message->id,
        'index' => 0,
    ]);

    $previewRes = $this->actingAs($buyer)->get($previewUrl);
    $previewRes->assertOk()
        ->assertHeader('Accept-Ranges', 'bytes')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($previewRes->headers->get('Content-Disposition'))->toContain('inline')
        ->and($previewRes->streamedContent())->toBe($videoBytes);

    $etag = (string) $previewRes->headers->get('ETag');
    expect($etag)->not->toBe('');

    // 2. ETag Conditional GET returns 304 Not Modified immediately
    $cachedRes = $this->actingAs($buyer)
        ->withHeaders(['If-None-Match' => $etag])
        ->get($previewUrl);
    $cachedRes->assertStatus(304);

    // 3. HTTP 206 Partial Content Byte-Range request for video seeking
    $rangeRes = $this->actingAs($buyer)
        ->withHeaders(['Range' => 'bytes=0-26'])
        ->get($previewUrl);

    $rangeRes->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 0-26/'.strlen($videoBytes))
        ->assertHeader('Content-Length', '27');

    expect($rangeRes->streamedContent())->toBe('MITLANCE_VIDEO_STREAM_DATA_');

    // 4. Download endpoint forces attachment disposition
    $downloadUrl = route('inbox.attachments.download', [
        'conversation' => $conversation->id,
        'message' => $message->id,
        'index' => 0,
    ]);

    $downloadRes = $this->actingAs($buyer)->get($downloadUrl);
    $downloadRes->assertOk();
    expect($downloadRes->headers->get('Content-Disposition'))->toContain('attachment');
});

test('chat attachment system rejects dangerous executable extensions and blocks unauthorized third-party users', function () {
    $buyer = User::factory()->buyer()->create(['status' => 'active']);
    $seller = User::factory()->seller()->create(['status' => 'active']);
    $intruder = User::factory()->buyer()->create(['status' => 'active']);
    $conversation = Conversation::forPair($buyer->id, $seller->id);

    // Dangerous .php or .exe file is rejected with 422
    $malicious = UploadedFile::fake()->create('shell.php', 10, 'application/x-php');
    $this->actingAs($buyer)
        ->postJson(route('inbox.messages.store', $conversation), [
            'body' => 'Testing security filter',
            'attachments' => [$malicious],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['attachments.0']);

    // Valid image uploaded by buyer
    $validImg = UploadedFile::fake()->image('safe.jpg', 200, 200);
    $this->actingAs($buyer)
        ->postJson(route('inbox.messages.store', $conversation), [
            'attachments' => [$validImg],
        ])
        ->assertCreated();

    $message = Message::query()->latest('id')->firstOrFail();

    // Intruder cannot view thread, poll, preview, or download attachments
    $this->actingAs($intruder)->get(route('inbox.show', $conversation))->assertForbidden();
    $this->actingAs($intruder)->getJson(route('inbox.poll', $conversation))->assertForbidden();
    $this->actingAs($intruder)->get(route('inbox.attachments.preview', [$conversation, $message, 0]))->assertForbidden();
    $this->actingAs($intruder)->get(route('inbox.attachments.download', [$conversation, $message, 0]))->assertForbidden();
});
