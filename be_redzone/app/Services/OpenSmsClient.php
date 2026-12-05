<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class OpenSmsClient
{
    public function configured(): bool
    {
        return (bool) config('opensms.enabled') && filled(config('opensms.api_key'));
    }

    public function send(string $phone, string $message, string $key): array
    {
        abort_unless($this->configured(), 503, 'OpenSMS is disabled or its API key is missing.');
        $body = ['to' => $phone, 'message' => $message];
        if (filled(config('opensms.device_id'))) $body['deviceId'] = config('opensms.device_id');
        try {
            $response = Http::withToken(config('opensms.api_key'))->acceptJson()->withHeaders(['Idempotency-Key' => $key])
                ->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects' => false])
                ->post('https://opensms.dev/api/v1/messages', $body);
        } catch (\Throwable $e) {
            return ['status' => 'review', 'error' => 'SMS submission was not confirmed. Check OpenSMS before sending another reminder.'];
        }
        $id = $response->json('id'); $status = $response->json('status'); $kind = $response->json('failureKind');
        if ($response->successful() && is_string($id) && preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $id)
            && in_array($status, ['pending', 'sent', 'failed'], true)) {
            return ['provider_id' => $id, 'status' => $status === 'failed' && $kind === 'ambiguous' ? 'review' : $status,
                'failure_kind' => in_array($kind, ['confirmed', 'ambiguous', 'unavailable'], true) ? $kind : null,
                'error' => $status === 'failed' ? 'OpenSMS reported a failed submission. Review its dashboard.' : null];
        }
        $rejected = in_array($response->status(), [400, 401, 403, 404, 422, 429], true);
        return ['status' => $rejected ? 'failed' : 'review',
            'error' => $rejected ? 'OpenSMS rejected this request (HTTP '.$response->status().'). Check its dashboard and configuration.'
                : 'SMS submission was not confirmed. Check OpenSMS before sending another reminder.'];
    }

    public function status(string $id, string $phone): array
    {
        abort_unless($this->configured(), 503, 'OpenSMS is disabled or its API key is missing.');
        abort_unless(preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $id), 422);
        try {
            $response = Http::withToken(config('opensms.api_key'))->acceptJson()->connectTimeout(5)->timeout(15)
                ->withOptions(['allow_redirects' => false])->get('https://opensms.dev/api/v1/messages/'.rawurlencode($id));
        } catch (\Throwable $e) { abort(502, 'Unable to check OpenSMS. The reminder was not resent.'); }
        abort_unless($response->successful() && $response->json('id') === $id && $response->json('to') === $phone,
            502, 'OpenSMS could not verify this message or recipient.');
        $status = $response->json('status'); $kind = $response->json('failureKind');
        abort_unless(in_array($status, ['pending', 'sent', 'failed'], true), 502, 'Unexpected OpenSMS message status.');
        return ['status' => $status === 'failed' && $kind === 'ambiguous' ? 'review' : $status,
            'failure_kind' => in_array($kind, ['confirmed', 'ambiguous', 'unavailable'], true) ? $kind : null,
            'error' => $status === 'failed' ? 'OpenSMS reported failure. Review its dashboard before sending another reminder.' : null];
    }
}
