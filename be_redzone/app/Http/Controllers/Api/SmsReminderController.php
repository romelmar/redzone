<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{SmsReminder, Subscription};
use App\Services\SmsReminderService;
use Illuminate\Http\Request;

class SmsReminderController extends Controller
{
    public function __construct(private SmsReminderService $reminders) {}

    public function preview(Subscription $subscription)
    {
        return response()->json($this->reminders->preview($subscription))->header('Cache-Control', 'no-store');
    }

    public function preference(Request $request, Subscription $subscription)
    {
        $data = $request->validate(['enabled' => 'required|boolean',
            'consent_note' => 'required_if:enabled,true|nullable|string|min:3|max:1000']);
        $this->reminders->preference($subscription, $data['enabled'], $data['consent_note'] ?? null, $request->user()->id);
        return response()->json($this->reminders->preview($subscription))->header('Cache-Control', 'no-store');
    }

    public function send(Request $request, Subscription $subscription)
    {
        $data = $request->validate(['preview_key' => 'required|string|size:64']);
        $row = $this->reminders->send($subscription, $data['preview_key'], 'manual', $request->user()->id);
        return response()->json(['id' => $row->id, 'status' => $row->status, 'error' => $row->error])
            ->header('Cache-Control', 'no-store');
    }

    public function index()
    {
        $rows = SmsReminder::with('subscription.subscriber:id,name')->orderByDesc('id')->paginate(25);
        $rows->getCollection()->transform(function ($row) {
            $data = $row->toArray();
            $data['phone_masked'] = $this->reminders->masked($row->phone);
            return $data;
        });
        return response()->json($rows)->header('Cache-Control', 'no-store');
    }

    public function sync(SmsReminder $smsReminder)
    {
        $row = $this->reminders->sync($smsReminder);
        return ['status' => $row->status, 'error' => $row->error];
    }
}
