<?php

namespace Tests\Feature;

use App\Models\{Payment, Plan, SmsReminder, SmsReminderPreference, Subscriber, Subscription, User};
use App\Services\SmsReminderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-05 09:00:00', 'Asia/Manila'));
        config(['opensms.enabled' => true, 'opensms.include_payment_link' => false, 'opensms.api_key' => 'opensms_example', 'opensms.device_id' => str_repeat('d', 24), 'paymongo.enabled' => false]);
        Http::preventStrayRequests();
    }

    private function account(string $phone = '0917 123 4567'): Subscription
    {
        $this->actingAs(User::factory()->create());
        $subscriber = Subscriber::create(['name' => 'SMS customer', 'email' => 'sms@example.com', 'phone' => $phone]);
        $plan = Plan::create(['name' => 'Fiber', 'price' => 1000]);
        return Subscription::create(['subscriber_id' => $subscriber->id, 'plan_id' => $plan->id, 'start_date' => '2026-12-05']);
    }

    private function batch(string $status): array
    {
        return ['id' => 'sms-123', 'to' => '+639171234567',
            'status' => $status === 'unknown' ? 'failed' : $status,
            'failureKind' => $status === 'unknown' ? 'ambiguous' : null];
    }

    private function base(Subscription $sub): string { return '/api/subscriptions/'.$sub->id.'/sms-reminder'; }

    private function optIn(Subscription $sub): array
    {
        return $this->putJson($this->base($sub).'/preference', ['enabled' => true, 'consent_note' => 'Subscriber requested billing SMS on December 5.'])
            ->assertOk()->assertJsonPath('opted_in', true)->json();
    }

    private function send(Subscription $sub, array $preview)
    {
        return $this->postJson($this->base($sub), ['preview_key' => $preview['preview_key']]);
    }

    public function test_phone_normalization_and_explicit_opt_in_are_required(): void
    {
        $sub = $this->account();
        $preview = $this->postJson($this->base($sub).'/preview')->assertOk()->assertJsonPath('eligible', false)->json();
        $this->send($sub, $preview)->assertUnprocessable();
        $this->putJson($this->base($sub).'/preference', ['enabled' => true])->assertUnprocessable();
        $this->optIn($sub);
        $service = app(SmsReminderService::class);
        foreach (['09171234567', '639171234567', '+63 (917) 123-4567'] as $phone) $this->assertSame('+639171234567', $service->phone($phone));
        $this->assertNull($service->phone('09171234567 / 09999999999'));
        $this->assertNull($service->phone('123'));
        Http::assertNothingSent();
    }

    public function test_submit_uses_opensms_auth_idempotency_and_records_acceptance_not_delivery(): void
    {
        $sub = $this->account(); $preview = $this->optIn($sub);
        Http::fake(['opensms.dev/api/v1/messages' => Http::response(['id' => 'sms-123', 'status' => 'pending'], 200)]);
        $this->send($sub, $preview)->assertOk()->assertJsonPath('status', 'pending');
        $this->send($sub, $preview)->assertOk()->assertJsonPath('status', 'pending');
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer opensms_example')
            && $r->hasHeader('Idempotency-Key') && $r['deviceId'] === str_repeat('d', 24) && $r['to'] === '+639171234567' && $r['message'] === $preview['message']);
        $this->assertDatabaseCount('sms_reminders', 1);
        $row = SmsReminder::first(); $this->assertNull($row->sent_at);
        $this->assertStringNotContainsString('+639171234567', $row->getRawOriginal('phone'));
        $this->assertStringNotContainsString('REDZONE', $row->getRawOriginal('message'));
        $this->getJson('/api/sms-reminders')->assertOk()->assertJsonPath('data.0.phone_masked', '+63******4567')
            ->assertDontSee('opensms_example')->assertDontSee('+639171234567');
    }

    public function test_payment_or_phone_changes_after_preview_prevent_send(): void
    {
        $sub = $this->account(); $preview = $this->optIn($sub);
        Payment::create(['subscription_id' => $sub->id, 'amount' => 100, 'payment_type' => 'payment', 'payment_date' => '2026-12-05']);
        $this->send($sub, $preview)->assertStatus(409);
        $sub->subscriber->update(['phone' => '09991234567']);
        $this->send($sub, $preview)->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_paid_invalid_phone_opt_out_and_disabled_gateway_do_not_send(): void
    {
        $sub = $this->account(); $preview = $this->optIn($sub);
        config(['opensms.enabled' => false]); $this->send($sub, $preview)->assertStatus(503);
        config(['opensms.enabled' => true]);
        $this->putJson($this->base($sub).'/preference', ['enabled' => false])->assertOk();
        $this->send($sub, $preview)->assertUnprocessable();
        $preview = $this->optIn($sub);
        Payment::create(['subscription_id' => $sub->id, 'amount' => 1000, 'payment_type' => 'payment', 'payment_date' => '2026-12-05']);
        $this->send($sub, $preview)->assertUnprocessable();
        $sub->subscriber->update(['phone' => 'invalid']);
        $this->putJson($this->base($sub).'/preference', ['enabled' => true, 'consent_note' => 'Confirmed'])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_server_failure_is_ambiguous_and_duplicate_click_does_not_retry(): void
    {
        $sub = $this->account(); $preview = $this->optIn($sub);
        Http::fake(['opensms.dev/api/v1/messages' => Http::response([], 500)]);
        $this->send($sub, $preview)->assertOk()->assertJsonPath('status', 'review');
        $this->send($sub, $preview)->assertOk()->assertJsonPath('status', 'review');
        Http::assertSentCount(1);
    }

    public function test_status_sync_records_gateway_sent_and_never_resends(): void
    {
        $sub = $this->account(); $preview = $this->optIn($sub);
        Http::fake(['opensms.dev/api/v1/messages' => Http::response(['id' => 'sms-123', 'status' => 'pending'], 200),
            'opensms.dev/api/v1/messages/sms-123' => Http::response($this->batch('sent'))]);
        $id = $this->send($sub, $preview)->assertOk()->json('id');
        $this->postJson('/api/sms-reminders/'.$id.'/sync')->assertOk()->assertJsonPath('status', 'sent');
        $this->assertNotNull(SmsReminder::find($id)->sent_at);
        $this->assertDatabaseCount('sms_reminders', 1);
        Http::assertSentCount(2);
    }

    public function test_connection_timeout_requires_review_without_retry(): void
    {
        $sub = $this->account(); $preview = $this->optIn($sub);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Connection timed out'));
        $this->send($sub, $preview)->assertOk()->assertJsonPath('status', 'review');
        $this->send($sub, $preview)->assertOk()->assertJsonPath('status', 'review');
        $this->assertDatabaseCount('sms_reminders', 1);
    }

    public function test_opensms_sync_uses_message_id_without_requiring_a_device(): void
    {
        $sub = $this->account(); $preview = $this->optIn($sub);
        config(['opensms.device_id' => null]);
        Http::fake(['opensms.dev/api/v1/messages' => Http::response(['id' => 'sms-123', 'status' => 'pending'], 202),
            'opensms.dev/api/v1/messages/sms-123' => Http::response($this->batch('sent'))]);
        $id = $this->send($sub, $preview)->assertOk()->json('id');
        $this->postJson('/api/sms-reminders/'.$id.'/sync')->assertOk()->assertJsonPath('status', 'sent');
        Http::assertSent(fn ($r) => $r->method() === 'POST' && !isset($r['deviceId']));
        Http::assertSentCount(2);
    }

    public function test_opensms_status_rejects_another_recipient_and_textbee_provider_ids(): void
    {
        $sub = $this->account(); $preview = $this->optIn($sub);
        $batch = $this->batch('sent'); $batch['to'] = '+639991234567';
        Http::fake(['opensms.dev/api/v1/messages' => Http::response(['id' => 'sms-123', 'status' => 'pending']),
            'opensms.dev/api/v1/messages/sms-123' => Http::response($batch)]);
        $id = $this->send($sub, $preview)->assertOk()->json('id');
        $this->postJson('/api/sms-reminders/'.$id.'/sync')->assertStatus(502);
        $this->assertSame('pending', SmsReminder::find($id)->status);
        SmsReminder::find($id)->update(['provider' => 'textbee']);
        $this->postJson('/api/sms-reminders/'.$id.'/sync')->assertStatus(409);
        Http::assertSentCount(2);
    }

    public function test_rejected_credentials_are_failed_and_not_resent(): void
    {
        $sub = $this->account(); $preview = $this->optIn($sub);
        Http::fake(['opensms.dev/api/v1/messages' => Http::response(['error' => ['message' => 'invalid key']], 401)]);
        $this->send($sub, $preview)->assertOk()->assertJsonPath('status', 'failed');
        $this->send($sub, $preview)->assertOk()->assertJsonPath('status', 'failed');
        Http::assertSentCount(1);
    }

    public function test_month_end_schedule_clamps_due_date_and_skips_disconnected_service(): void
    {
        $this->travelTo(Carbon::parse('2027-02-28 09:00:00', 'Asia/Manila'));
        $sub = $this->account(); $sub->update(['start_date' => '2026-12-31']); $this->optIn($sub);
        Http::fake(['opensms.dev/api/v1/messages' => Http::response(['id' => 'sms-123', 'status' => 'pending'], 200)]);
        $this->artisan('sms:reminders --send')->assertSuccessful();
        $this->assertDatabaseHas('sms_reminders', ['subscription_id' => $sub->id, 'due_date' => '2027-02-28']);
        $this->travelTo(Carbon::parse('2027-03-31 09:00:00', 'Asia/Manila'));
        $sub->update(['active' => false, 'deactivated_at' => '2027-03-01']);
        $this->artisan('sms:reminders --send')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_ambiguous_provider_failure_requires_review(): void
    {
        $sub = $this->account(); $preview = $this->optIn($sub);
        Http::fake(['opensms.dev/api/v1/messages' => Http::response(['id' => 'sms-123', 'status' => 'pending'], 200),
            'opensms.dev/api/v1/messages/sms-123' => Http::response($this->batch('unknown'))]);
        $id = $this->send($sub, $preview)->assertOk()->json('id');
        $this->postJson('/api/sms-reminders/'.$id.'/sync')->assertOk()->assertJsonPath('status', 'review');
        $this->assertDatabaseHas('sms_reminders', ['id' => $id, 'failure_kind' => 'ambiguous']);
    }

    public function test_dry_run_is_read_only_and_due_date_schedule_does_not_duplicate(): void
    {
        $sub = $this->account(); $this->optIn($sub);
        Http::fake(['opensms.dev/api/v1/messages' => Http::response(['id' => 'sms-123', 'status' => 'pending'], 200)]);
        $this->artisan('sms:reminders')->expectsOutputToContain('Preview only')->assertSuccessful();
        $this->assertDatabaseCount('sms_reminders', 0); $this->assertDatabaseCount('online_payment_requests', 0);
        Http::assertNothingSent();
        $this->artisan('sms:reminders --send')->assertSuccessful();
        $this->artisan('sms:reminders --send')->assertSuccessful();
        Http::assertSentCount(1);
        $this->travelTo(Carbon::parse('2026-12-06 09:00:00', 'Asia/Manila'));
        $this->artisan('sms:reminders --send')->assertSuccessful(); Http::assertSentCount(1);
    }

    public function test_send_includes_payment_link_only_when_explicitly_enabled(): void
    {
        config(['paymongo.enabled' => true, 'paymongo.mode' => 'test', 'paymongo.secret_key' => 'sk_test_example',
            'paymongo.webhook_secret' => 'test_secret', 'paymongo.public_url' => 'https://redzone.example']);
        $sub = $this->account(); $preview = $this->optIn($sub);
        $this->assertStringNotContainsString('http', $preview['message']);
        $this->assertStringNotContainsString('/pay#', $preview['message']);
        $this->assertLessThanOrEqual(160, strlen($preview['message']));
        $this->assertDatabaseCount('online_payment_requests', 0);
        config(['opensms.include_payment_link' => true]);
        $preview = $this->postJson($this->base($sub).'/preview')->assertOk()->json();
        $this->assertStringContainsString('https://redzone.example/pay#', $preview['message']);
        Http::fake(['opensms.dev/api/v1/messages' => Http::response(['id' => 'sms-123', 'status' => 'pending'], 200)]);
        $this->send($sub, $preview)->assertOk();
        $this->assertDatabaseCount('online_payment_requests', 1);
        Http::assertSentCount(1); // No PayMongo checkout or payment request was made.
    }

    public function test_plain_text_reminder_contains_bill_details_and_no_payment_url(): void
    {
        $sub = $this->account(); $preview = $this->optIn($sub);
        $this->assertStringContainsString('balance PHP 1000.00, due 2026-12-05', $preview['message']);
        $this->assertStringContainsString('Contact Redzone for payment options.', $preview['message']);
        $this->assertStringNotContainsString('http', $preview['message']);
        $this->assertLessThanOrEqual(160, strlen($preview['message']));
        $this->assertSame(0, preg_match('/[^\x20-\x7E]/', $preview['message']));
        Http::fake(['opensms.dev/api/v1/messages' => Http::response(['id' => 'sms-plain', 'status' => 'pending'], 202)]);
        $this->send($sub, $preview)->assertOk();
        Http::assertSent(fn ($request) => $request['message'] === $preview['message'] && !str_contains($request['message'], 'http'));
    }

    public function test_routes_require_staff_authentication(): void
    {
        $this->getJson('/api/sms-reminders')->assertUnauthorized();
        $this->postJson('/api/subscriptions/1/sms-reminder/preview')->assertUnauthorized();
        $this->putJson('/api/subscriptions/1/sms-reminder/preference', ['enabled' => true])->assertUnauthorized();
        $this->postJson('/api/subscriptions/1/sms-reminder', ['preview_key' => str_repeat('a', 64)])->assertUnauthorized();
        $this->postJson('/api/sms-reminders/1/sync')->assertUnauthorized();
    }
}
