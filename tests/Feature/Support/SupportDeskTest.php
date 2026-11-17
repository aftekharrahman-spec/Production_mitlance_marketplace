<?php

use App\Enums\ContractStatus;
use App\Enums\GigPackageTier;
use App\Enums\JobContractType;
use App\Enums\KbArticleStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\SupportChatStatus;
use App\Enums\TicketStatus;
use App\Events\SupportChatMessageSent;
use App\Models\AuditLog;
use App\Models\CannedReply;
use App\Models\Category;
use App\Models\Contract;
use App\Models\Conversation;
use App\Models\Gig;
use App\Models\GigPackage;
use App\Models\KbArticle;
use App\Models\KbCategory;
use App\Models\Message;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\SupportChat;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Services\EscrowLedgerService;
use Database\Seeders\KbSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array{buyer: User, otherBuyer: User, seller: User, support: User, admin: User, superAdmin: User, gig: Gig}
 */
function setupSupportDeskActors(): array
{
    $category = Category::query()->where('level', 1)->firstOrFail();

    $buyer = User::factory()->buyer()->create([
        'name' => 'Ben SupportBuyer',
        'username' => 'sup_buyer_'.fake()->unique()->numberBetween(100, 9999),
        'country_code' => 'US',
    ]);

    $otherBuyer = User::factory()->buyer()->create([
        'name' => 'Olivia Outsider',
        'username' => 'sup_other_'.fake()->unique()->numberBetween(100, 9999),
    ]);

    $seller = User::factory()->seller()->create([
        'name' => 'Sofia SupportSeller',
        'username' => 'sup_seller_'.fake()->unique()->numberBetween(100, 9999),
        'country_code' => 'GB',
    ]);
    SellerProfile::query()->create([
        'user_id' => $seller->id,
        'display_name' => $seller->name,
        'tagline' => 'Full-Stack Architect',
        'onboarding_step' => 4,
    ])->forceFill(['onboarding_completed_at' => now()])->save();

    $support = User::factory()->staff(Role::Support)->create([
        'username' => 'sup_agent_'.fake()->unique()->numberBetween(100, 9999),
    ]);
    $admin = User::factory()->staff(Role::Admin)->create([
        'username' => 'sup_admin_'.fake()->unique()->numberBetween(100, 9999),
    ]);
    $superAdmin = User::factory()->staff(Role::SuperAdmin)->create([
        'username' => 'sup_super_'.fake()->unique()->numberBetween(100, 9999),
    ]);

    $gig = Gig::factory()->active()->create([
        'user_id' => $seller->id,
        'category_id' => $category->id,
        'title' => 'I will engineer production Laravel support platforms',
        'min_price_cents' => 8000,
    ]);

    GigPackage::query()->create([
        'gig_id' => $gig->id,
        'tier' => GigPackageTier::Basic,
        'name' => 'Basic',
        'description' => 'Core deliverable package',
        'delivery_days' => 5,
        'revisions' => 2,
        'price_cents' => 8000,
        'features' => ['source_code' => true],
        'is_active' => true,
    ]);

    return compact('buyer', 'otherBuyer', 'seller', 'support', 'admin', 'superAdmin', 'gig');
}

it('serves public knowledge base articles, tracks feedback, and guards staff KB editing', function () {
    $this->seed(KbSeeder::class);
    ['buyer' => $buyer, 'support' => $support] = setupSupportDeskActors();

    $article = KbArticle::query()->where('slug', 'how-hirely-escrow-protects-funds')->firstOrFail();

    $this->get(route('help.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('help/index')
            ->has('categories')
            ->has('articles')
        );

    $this->get(route('help.index', ['q' => 'Escrow', 'audience' => 'all']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('articles.0.slug', $article->slug)
        );

    $initialViews = $article->views_count;
    $this->get(route('help.articles.show', $article->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('help/show')
            ->where('article.views_count', $initialViews + 1)
        );

    $this->post(route('help.articles.feedback', $article->id), ['helpful' => true])
        ->assertRedirect();
    expect($article->fresh()?->helpful_yes)->toBe(1);

    // Non-staff blocked from KB management
    $this->actingAs($buyer)->get(route('support.kb.index'))->assertForbidden();
    $this->actingAs($buyer)->post(route('support.kb.categories.store'), [
        'name' => 'Hack Category',
        'audience' => 'all',
    ])->assertForbidden();

    // Support staff can create category & sanitized KB article (XSS stripped)
    $this->actingAs($support)->get(route('support.kb.index'))->assertOk();
    $this->actingAs($support)->post(route('support.kb.categories.store'), [
        'name' => 'Tax & Compliance',
        'description' => 'W-8BEN and VAT details',
        'audience' => 'seller',
    ])->assertSessionHasNoErrors();

    $taxCat = KbCategory::query()->where('name', 'Tax & Compliance')->firstOrFail();

    $this->actingAs($support)->post(route('support.kb.articles.store'), [
        'kb_category_id' => $taxCat->id,
        'title' => 'Submitting Your Tax Form Safely',
        'excerpt' => 'Complete W-8BEN tax profile verification inside Seller Studio.',
        'body_html' => '<script>alert("xss")</script><h3>Tax Profile</h3><p>Submit <strong>W-8BEN</strong> cleanly.</p>',
        'status' => KbArticleStatus::Published->value,
        'is_featured' => true,
    ])->assertSessionHasNoErrors();

    $created = KbArticle::query()->where('title', 'Submitting Your Tax Form Safely')->firstOrFail();
    expect($created->body_html)->not->toContain('<script>')
        ->and($created->body_html)->toContain('<strong>W-8BEN</strong>')
        ->and($created->status)->toBe(KbArticleStatus::Published);
});

it('manages support ticket SLA lifecycle, isolates internal notes, and uses canned replies', function () {
    Storage::fake('local');
    $this->seed(KbSeeder::class);
    ['buyer' => $buyer, 'otherBuyer' => $otherBuyer, 'seller' => $seller, 'support' => $support, 'gig' => $gig] = setupSupportDeskActors();

    $order = Order::query()->create([
        'order_number' => Order::generateOrderNumber(),
        'gig_id' => $gig->id,
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'gig_title' => $gig->title,
        'package_tier' => GigPackageTier::Basic,
        'package_name' => 'Basic',
        'package_description' => 'Core deliverable package',
        'delivery_days' => 5,
        'revisions_allowed' => 2,
        'unit_price_cents' => 8000,
        'extras_cents' => 0,
        'subtotal_cents' => 8000,
        'buyer_fee_cents' => 600,
        'seller_commission_cents' => 1600,
        'seller_net_cents' => 6400,
        'total_cents' => 8600,
        'currency' => 'USD',
        'status' => OrderStatus::InProgress,
    ]);

    // Customer submits urgent ticket linked to order with private attachment
    $customerFile = UploadedFile::fake()->create('invoice-proof.pdf', 120, 'application/pdf');
    $this->actingAs($buyer)->post(route('tickets.store'), [
        'subject' => 'Clarification needed on invoice VAT display',
        'category' => 'billing_escrow',
        'priority' => 'urgent',
        'related_order_id' => $order->id,
        'body' => 'Could you confirm whether my VAT ID appears on my escrow invoice?',
        'attachments' => [$customerFile],
    ])->assertSessionHasNoErrors();

    $ticket = SupportTicket::query()->firstOrFail();
    expect($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->first_response_due_at)->not->toBeNull()
        ->and($ticket->resolution_due_at)->not->toBeNull();

    $customerReply = $ticket->replies()->firstOrFail();

    // Unrelated user cannot view ticket or download attachment
    $this->actingAs($otherBuyer)->get(route('tickets.show', $ticket->id))->assertForbidden();
    $this->actingAs($otherBuyer)->get(route('tickets.attachments.download', [$ticket->id, $customerReply->id, 0]))->assertForbidden();

    // Owner can download own attachment
    $this->actingAs($buyer)->get(route('tickets.attachments.download', [$ticket->id, $customerReply->id, 0]))->assertOk();

    // Support claims ticket and creates a Canned Reply
    $this->actingAs($support)->post(route('support.tickets.assign', $ticket->id), ['claim' => true])->assertSessionHasNoErrors();
    expect($ticket->fresh()?->assigned_agent_id)->toBe($support->id)
        ->and($ticket->fresh()?->status)->toBe(TicketStatus::InProgress);

    $this->actingAs($support)->post(route('support.canned-replies.store'), [
        'title' => 'VAT Invoice Confirmation',
        'shortcut' => '/vat-ok',
        'category' => 'billing_escrow',
        'body' => 'Your saved VAT ID automatically prints onto every future PDF invoice.',
    ])->assertSessionHasNoErrors();
    $canned = CannedReply::query()->where('shortcut', '/vat-ok')->firstOrFail();

    // Staff posts an Internal Note with internal attachment — MUST be hidden from customer
    $internalFile = UploadedFile::fake()->create('fraud-check-internal.txt', 16, 'text/plain');
    $this->actingAs($support)->post(route('support.tickets.replies.store', $ticket->id), [
        'body' => 'INTERNAL ONLY: Checked ledger and Stripe chargeback score = low risk.',
        'is_internal_note' => true,
        'attachments' => [$internalFile],
    ])->assertSessionHasNoErrors();

    /** @var SupportTicketReply $internalReply */
    $internalReply = SupportTicketReply::query()->where('is_internal_note', true)->firstOrFail();

    // Customer cannot see internal note or download internal attachment, while staff can
    $this->actingAs($buyer)
        ->get(route('tickets.show', $ticket->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('replies', 1));
    $this->actingAs($buyer)->get(route('tickets.attachments.download', [$ticket->id, $internalReply->id, 0]))->assertNotFound();
    $this->actingAs($support)->get(route('support.tickets.attachments.download', [$ticket->id, $internalReply->id, 0]))->assertOk();

    // Support sends public reply using canned text -> stamps first_responded_at and switches status
    $this->actingAs($support)->post(route('support.tickets.replies.store', $ticket->id), [
        'body' => $canned->body,
        'is_internal_note' => false,
        'next_status' => 'waiting_on_customer',
    ])->assertSessionHasNoErrors();

    $ticket->refresh();
    expect($ticket->first_responded_at)->not->toBeNull()
        ->and($ticket->status)->toBe(TicketStatus::WaitingOnCustomer)
        ->and($buyer->notifications()->count())->toBeGreaterThan(0);

    // Buyer replies -> status transitions back to WaitingOnAgent
    $this->actingAs($buyer)->post(route('tickets.replies.store', $ticket->id), [
        'body' => 'Confirmed! Thanks for checking quickly.',
    ])->assertSessionHasNoErrors();
    expect($ticket->fresh()?->status)->toBe(TicketStatus::WaitingOnAgent);

    // SLA breach scanner detects overdue tickets
    $overdueTicket = SupportTicket::query()->create([
        'ticket_number' => 'TKT-OVERDUE-01',
        'user_id' => $buyer->id,
        'subject' => 'Overdue response check',
        'category' => 'general',
        'priority' => 'urgent',
        'status' => TicketStatus::Open,
        'first_response_due_at' => now()->subHours(2),
        'resolution_due_at' => now()->addHours(8),
        'last_reply_at' => now()->subHours(4),
    ]);

    $this->artisan('support:check-sla')->assertExitCode(0);
    expect($overdueTicket->fresh()?->sla_breached_at)->not->toBeNull();
});

it('operates real-time live support chat polling, claiming, conversion to ticket, and closing', function () {
    Event::fake([SupportChatMessageSent::class]);
    ['buyer' => $buyer, 'otherBuyer' => $otherBuyer, 'support' => $support] = setupSupportDeskActors();

    // Buyer starts live chat
    $res = $this->actingAs($buyer)->postJson(route('member.chat.start'), [
        'subject' => 'Payment method help',
        'page_context' => '/billing',
        'body' => 'Hi support, my card zip verification failed.',
    ])->assertCreated();

    $chatId = (int) $res->json('chat.id');
    expect($res->json('chat.status'))->toBe(SupportChatStatus::Waiting->value);
    Event::assertDispatched(SupportChatMessageSent::class);

    // Another member cannot access or message this chat
    $this->actingAs($otherBuyer)->getJson(route('member.chat.poll', $chatId))->assertForbidden();
    $this->actingAs($otherBuyer)->postJson(route('member.chat.messages.store', $chatId), ['body' => 'Intrusion'])->assertForbidden();

    // Support Agent opens Live Chat Desk and claims chat
    $this->actingAs($support)->get(route('support.chat.index'))->assertOk();
    $this->actingAs($support)->post(route('support.chat.claim', $chatId))->assertRedirect();

    $chat = SupportChat::query()->findOrFail($chatId);
    expect($chat->status)->toBe(SupportChatStatus::Active)
        ->and($chat->assigned_agent_id)->toBe($support->id);

    // Support sends reply -> Buyer polls incrementally and receives it
    $replyRes = $this->actingAs($support)->postJson(route('support.chat.messages.store', $chatId), [
        'body' => 'Try matching the 5-digit billing postal code from your card statement.',
    ])->assertCreated();
    $agentMsgId = (int) $replyRes->json('message.id');

    $pollRes = $this->actingAs($buyer)->getJson(route('member.chat.poll', $chatId).'?after_id='.($agentMsgId - 1))->assertOk();
    expect($pollRes->json('messages'))->toHaveCount(1)
        ->and($pollRes->json('messages.0.body'))->toContain('5-digit billing postal code');

    // Convert live chat to tracked ticket
    $this->actingAs($support)->post(route('support.chat.convert-ticket', $chatId))->assertRedirect();
    $convertedTicket = SupportTicket::query()->where('user_id', $buyer->id)->latest('id')->firstOrFail();
    expect($convertedTicket->assigned_agent_id)->toBe($support->id)
        ->and($convertedTicket->replies()->firstOrFail()->body)->toContain('card zip verification failed');

    // Close chat -> customer can no longer post to closed session
    $this->actingAs($support)->post(route('support.chat.close', $chatId))->assertRedirect();
    expect($chat->fresh()?->status)->toBe(SupportChatStatus::Closed);
    $this->actingAs($buyer)->postJson(route('member.chat.messages.store', $chatId), ['body' => 'After close'])->assertForbidden();
});

it('provides user 360 lookup and strictly read-only order, contract, and conversation inspection', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'support' => $support, 'gig' => $gig] = setupSupportDeskActors();

    $order = Order::query()->create([
        'order_number' => Order::generateOrderNumber(),
        'gig_id' => $gig->id,
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'gig_title' => $gig->title,
        'package_tier' => GigPackageTier::Basic,
        'package_name' => 'Basic',
        'package_description' => 'Core deliverable package',
        'delivery_days' => 5,
        'revisions_allowed' => 2,
        'unit_price_cents' => 8000,
        'extras_cents' => 0,
        'subtotal_cents' => 8000,
        'buyer_fee_cents' => 600,
        'seller_commission_cents' => 1600,
        'seller_net_cents' => 6400,
        'total_cents' => 8600,
        'currency' => 'USD',
        'status' => OrderStatus::InProgress,
    ]);

    $contract = Contract::query()->create([
        'contract_number' => 'CTR-SUP-1001',
        'buyer_id' => $buyer->id,
        'seller_id' => $seller->id,
        'title' => 'Support Inspection Architecture Contract',
        'description' => 'Read-only contract inspection verification.',
        'contract_type' => JobContractType::Fixed,
        'agreed_amount_cents' => 50000,
        'status' => ContractStatus::Active,
        'started_at' => now(),
    ]);

    $conversation = Conversation::forPair($buyer->id, $seller->id, $gig->id);
    $msg = Message::query()->create([
        'conversation_id' => $conversation->id,
        'sender_id' => $buyer->id,
        'body' => 'Ping me at test@example.org for quick file sharing',
        'is_flagged' => true,
        'flag_reasons' => ['email'],
    ]);
    $conversation->forceFill(['last_message_id' => $msg->id, 'last_message_at' => now()])->save();

    // Non-staff blocked from user lookup and inspections
    $this->actingAs($buyer)->get(route('support.users.index'))->assertForbidden();
    $this->actingAs($buyer)->get(route('support.conversations.show', $conversation->id))->assertForbidden();

    // Support Agent searches user and views 360 profile
    $this->actingAs($support)
        ->get(route('support.users.index', ['q' => $buyer->email]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('support/users')
            ->where('users.0.id', $buyer->id)
        );

    $this->actingAs($support)
        ->get(route('support.users.show', $buyer->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('support/user-show')
            ->where('canImpersonate', false)
            ->has('orders', 1)
            ->has('contracts', 1)
            ->has('conversations', 1)
        );

    // Support inspects Order, Contract & Conversation read-only
    $this->actingAs($support)
        ->get(route('support.orders.show', $order->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('orders/show')
            ->where('order.role', 'staff')
            ->where('order.abilities.can_deliver', false)
        );

    $this->actingAs($support)
        ->get(route('support.contracts.show', $contract->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('contracts/show')
            ->where('contract.role', 'staff')
        );

    $this->actingAs($support)
        ->get(route('support.conversations.show', $conversation->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('support/conversation-show')
            ->has('messages', 1)
            ->where('messages.0.is_flagged', true)
        );

    // Support remains strictly blocked from mutating member entities
    $this->actingAs($support)->post(route('inbox.messages.store', $conversation->id), ['body' => 'Staff hijack'])->assertRedirect(route('support.dashboard'));
    $this->actingAs($support)->post(route('contracts.end', $contract->id))->assertRedirect(route('support.dashboard'));
    expect(app(EscrowLedgerService::class)->platformSummary()['escrow_held_cents'])->toBe(0);
});

it('restricts audited impersonation strictly to Super Admin and restores original session cleanly', function () {
    ['buyer' => $buyer, 'seller' => $seller, 'support' => $support, 'admin' => $admin, 'superAdmin' => $superAdmin] = setupSupportDeskActors();

    // Buyer, Seller, Support, and regular Admin MUST be denied 403
    $this->actingAs($buyer)->post(route('support.users.impersonate', $seller->id))->assertForbidden();
    $this->actingAs($support)->post(route('support.users.impersonate', $buyer->id))->assertForbidden();
    $this->actingAs($admin)->post(route('support.users.impersonate', $buyer->id))->assertForbidden();

    // Super Admin cannot impersonate another staff account
    $this->actingAs($superAdmin)
        ->post(route('support.users.impersonate', $support->id))
        ->assertSessionHasErrors('impersonation');

    // Super Admin impersonates Buyer
    $this->actingAs($superAdmin)
        ->post(route('support.users.impersonate', $buyer->id))
        ->assertRedirect(route('dashboard'));

    expect(auth()->id())->toBe($buyer->id);

    $startAudit = AuditLog::query()->where('action', 'user.impersonation.started')->firstOrFail();
    expect($startAudit->actor_id)->toBe($superAdmin->id)
        ->and($startAudit->impersonated_user_id)->toBe($buyer->id);

    // Dashboard renders Buyer view with shared impersonating metadata
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('impersonating.active', true)
            ->where('impersonating.impersonator_id', $superAdmin->id)
            ->where('impersonating.target_name', $buyer->name)
        );

    // Stopping impersonation restores Super Admin and writes stop audit entry
    $this->post(route('impersonate.stop'))
        ->assertRedirect(route('support.users.show', $buyer->id));

    expect(auth()->id())->toBe($superAdmin->id);

    $stopAudit = AuditLog::query()->where('action', 'user.impersonation.stopped')->firstOrFail();
    expect($stopAudit->actor_id)->toBe($superAdmin->id)
        ->and($stopAudit->impersonated_user_id)->toBe($buyer->id);
});
