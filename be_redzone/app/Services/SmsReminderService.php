<?php

namespace App\Services;

use App\Models\{SmsReminder, SmsReminderPreference, Subscriber, Subscription};
use App\Services\PayMongo\OnlinePayments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SmsReminderService
{
    public function __construct(public OpenSmsClient $client, private OnlinePayments $payments) {}

    public function phone(?string $phone): ?string
    {
        $phone = preg_replace('/[\s().-]+/', '', $phone ?? '');
        if (preg_match('/^09\d{9}$/D', $phone)) return '+63'.substr($phone, 1);
        if (preg_match('/^639\d{9}$/D', $phone)) return '+'.$phone;
        return preg_match('/^\+639\d{9}$/D', $phone) ? $phone : null;
    }

    public function masked(?string $phone): ?string { return $phone ? '+63******'.substr($phone, -4) : null; }

    public function preference(Subscription $subscription, bool $enabled, ?string $note, int $userId): void
    {
        DB::transaction(function () use ($subscription, $enabled, $note, $userId) {
            $subscriber = Subscriber::whereKey($subscription->subscriber_id)->lockForUpdate()->firstOrFail();
            $phone = $this->phone($subscriber->phone);
            abort_if($enabled && !$phone, 422, 'Record a valid Philippine mobile number before enabling SMS reminders.');
            SmsReminderPreference::updateOrCreate(['subscriber_id' => $subscriber->id], [
                'enabled' => $enabled, 'phone' => $phone ?? '', 'consent_note' => $note, 'updated_by' => $userId,
            ]);
        });
    }

    public function preview(Subscription $subscription, bool $withLink = true): array
    {
        $quote = $this->payments->quote($subscription);
        $phone = $this->phone($subscription->subscriber?->phone);
        $pref = SmsReminderPreference::where('subscriber_id', $subscription->subscriber_id)->first();
        $consent = $pref?->enabled && $phone && $pref->phone === $phone;
        $reason = !$phone ? 'The subscriber needs a valid Philippine mobile number.'
            : (!$consent ? 'SMS reminders are off, or the phone changed. Confirm the subscriber opted in and save the preference.'
                : ($quote['amount_centavos'] <= 0 ? 'There is no outstanding balance.' : null));
        $url = null;
        if (!$reason && $withLink && config('opensms.include_payment_link', false) && $this->payments->gateway->configured()) {
            $link = $this->payments->create($subscription, auth()->id());
            $url = $this->payments->url($link);
        }
        $message = ($url && $this->payments->gateway->mode() === 'test' ? '[TEST] ' : '').'REDZONE: Subscription #'.$subscription->id.' balance PHP '.number_format($quote['amount_centavos'] / 100, 2, '.', '')
            .', due '.$quote['due_date'].'.'.($url ? ' Pay: '.$url : ' Contact Redzone for payment options.').' If paid, disregard.';
        // Bind staff approval to the current amount, phone, consent, message and Philippine date.
        $key = hash_hmac('sha256', json_encode([$subscription->id, $phone, $consent, $message,
            now('Asia/Manila')->toDateString()]), (string) config('app.key'));
        return ['subscription_id' => $subscription->id, 'phone' => $this->masked($phone),
            'opted_in' => (bool) $consent, 'eligible' => !$reason, 'reason' => $reason,
            'configured' => $this->client->configured(), 'message' => $message, 'preview_key' => $key,
            'amount_centavos' => $quote['amount_centavos'], 'billing_month' => $quote['billing_month'], 'due_date' => $quote['due_date']];
    }

    public function send(Subscription $subscription, ?string $expected, string $source, ?int $userId): SmsReminder
    {
        abort_unless($this->client->configured(), 503, 'OpenSMS is disabled or its API key is missing.');
        $reservation = DB::transaction(function () use ($subscription, $expected, $source, $userId) {
            $sub = Subscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            Subscriber::whereKey($sub->subscriber_id)->lockForUpdate()->firstOrFail();
            $today = now('Asia/Manila')->toDateString();
            $existing = SmsReminder::where('subscription_id', $sub->id)->where('reminder_date', $today)->first();
            if ($existing) return ['reminder' => $existing, 'send' => false];
            $preview = $this->preview($sub);
            abort_unless($preview['eligible'], 422, $preview['reason'] ?? 'Reminder is not eligible.');
            if ($expected !== null) abort_unless(hash_equals($preview['preview_key'], $expected), 409, 'The bill, phone or payment link changed. Review a fresh reminder preview.');
            if ($source === 'scheduled') abort_unless($sub->active && $preview['due_date'] === $today, 422, 'Not an active subscription due today.');
            $row = SmsReminder::create(['subscription_id' => $sub->id, 'created_by' => $userId,
                'reminder_date' => $today, 'billing_month' => $preview['billing_month'], 'due_date' => $preview['due_date'],
                'amount_centavos' => $preview['amount_centavos'], 'phone' => $this->phone($sub->subscriber->phone),
                'message' => $preview['message'], 'provider' => 'opensms', 'provider_device_id' => null, 'request_key' => (string) Str::uuid(), 'source' => $source]);
            return ['reminder' => $row, 'send' => true];
        });
        $reminder = $reservation['reminder'];
        if (!$reservation['send']) return $reminder;
        $result = $this->client->send($reminder->phone, $reminder->message, $reminder->request_key);
        if ($result['status'] === 'sent') $result['sent_at'] = now();
        // Persist the provider ID even if a scheduled recovery marked an interrupted attempt for review.
        $reminder->update($result);
        return $reminder->fresh();
    }

    public function sync(SmsReminder $reminder): SmsReminder
    {
        abort_unless($reminder->provider === 'opensms', 409, 'This record belongs to a previous SMS provider and cannot be checked with OpenSMS.');
        abort_unless($reminder->provider_id, 409, 'No confirmed OpenSMS message ID. Check the OpenSMS dashboard; this reminder will not be resent.');
        $result = $this->client->status($reminder->provider_id, $reminder->phone);
        DB::transaction(function () use ($reminder, $result) {
            $locked = SmsReminder::whereKey($reminder->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'delivered') return;
            if ($locked->status === 'sent' && $result['status'] === 'pending') return;
            if (in_array($result['status'], ['sent', 'delivered'], true) && !$locked->sent_at) $result['sent_at'] = now();
            if ($result['status'] === 'delivered') $result['delivered_at'] = now();
            $locked->update($result);
        });
        return $reminder->fresh();
    }
}
