<?php

namespace App\Console\Commands;

use App\Models\{SmsReminder, Subscription};
use App\Services\SmsReminderService;
use Illuminate\Console\Command;

class SmsReminders extends Command
{
    protected $signature = 'sms:reminders {--send : Submit due-date reminders to OpenSMS} {--sync : Check pending message statuses only}';
    protected $description = 'Preview due-date SMS reminders; send only with --send, or synchronize with --sync';

    public function handle(SmsReminderService $reminders): int
    {
        if (($this->option('send') || $this->option('sync')) && !$reminders->client->configured()) {
            $this->error('OpenSMS is disabled or unconfigured. No messages were sent.');
            return self::FAILURE;
        }
        $failures = 0;
        if ($this->option('sync')) {
            SmsReminder::where('status', 'creating')->where('updated_at', '<', now()->subMinutes(2))
                ->update(['status' => 'review', 'error' => 'Submission was interrupted. Check OpenSMS before sending another reminder.']);
            SmsReminder::where('provider', 'opensms')->whereIn('status', ['pending', 'review'])->where('created_at', '>=', now()->subDays(7))->whereNotNull('provider_id')->chunkById(100, function ($rows) use ($reminders, &$failures) {
                foreach ($rows as $row) {
                    try { $reminders->sync($row); }
                    catch (\Throwable $e) { $failures++; $this->warn('Unable to verify SMS reminder #'.$row->id); }
                }
            });
        } else {
            $today = now('Asia/Manila');
            Subscription::where('active', true)->whereDate('start_date', '<=', $today->toDateString())
                ->whereHas('subscriber', fn ($q) => $q->whereHas('smsReminderPreference', fn ($p) => $p->where('enabled', true)))
                ->chunkById(100, function ($subs) use ($reminders, $today, &$failures) {
                    foreach ($subs as $sub) {
                        if (!$sub->dueDateForMonth($today->copy()->startOfMonth())->isSameDay($today)) continue;
                        try {
                            $preview = $reminders->preview($sub, false);
                            if (!$preview['eligible']) continue;
                            if ($this->option('send')) {
                                $row = $reminders->send($sub, null, 'scheduled', null);
                                $this->line('Subscription #'.$sub->id.': '.$row->status);
                                if (in_array($row->status, ['failed', 'review'], true)) $failures++;
                            } else $this->line('Would remind subscription #'.$sub->id.' (due '.$preview['due_date'].').');
                        } catch (\Throwable $e) { $failures++; $this->warn('Unable to prepare reminder for subscription #'.$sub->id); }
                    }
                });
            if (!$this->option('send')) $this->info('Preview only. No messages or payment links were created.');
        }
        return $failures ? self::FAILURE : self::SUCCESS;
    }
}
