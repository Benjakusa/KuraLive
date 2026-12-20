<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendSmsCampaign implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function __construct(public string $campaignId, public int $offset = 0)
    {
        $this->onQueue('sms');
    }

    public function handle(): void
    {
        $campaign = DB::table('sms_campaigns')->where('id', $this->campaignId)->first();
        if ($campaign === null) {
            return;
        }
        $recipients = is_array($campaign->recipient_numbers) ? $campaign->recipient_numbers : json_decode((string) $campaign->recipient_numbers, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($recipients)) {
            DB::table('sms_campaigns')->where('id', $this->campaignId)->update(['status' => 'failed']);

            return;
        }
        $batch = array_slice($recipients, $this->offset, 10);
        if ($this->offset === 0) {
            DB::table('sms_campaigns')->where('id', $this->campaignId)->update(['status' => 'sending']);
        }
        $sid = (string) config('services.twilio.account_sid');
        $token = (string) config('services.twilio.auth_token');
        $from = (string) config('services.twilio.phone_number');
        $sent = 0;
        $failed = 0;
        foreach ($batch as $recipient) {
            $phone = is_array($recipient) ? (string) ($recipient['phone'] ?? '') : (string) $recipient;
            if ($phone === '' || $sid === '' || $token === '' || $from === '') {
                $failed++;

                continue;
            }
            $body = (string) $campaign->message;
            if (is_array($recipient)) {
                $body = str_replace(
                    ['{name}', '{station}', '{county}'],
                    [(string) ($recipient['name'] ?? ''), (string) ($recipient['station'] ?? ''), (string) ($recipient['county'] ?? '')],
                    $body,
                );
            }
            try {
                $response = Http::asForm()->withBasicAuth($sid, $token)->connectTimeout(3)->timeout(10)->post(
                    "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json",
                    ['To' => $phone, 'From' => $from, 'Body' => $body],
                );
                $response->successful() ? $sent++ : $failed++;
            } catch (\Throwable $exception) {
                Log::warning('Twilio message request failed', ['campaign_id' => $this->campaignId, 'error' => $exception::class]);
                $failed++;
            }
        }
        DB::table('sms_campaigns')->where('id', $this->campaignId)->increment('sent_count', $sent);
        DB::table('sms_campaigns')->where('id', $this->campaignId)->increment('failed_count', $failed);
        $nextOffset = $this->offset + count($batch);
        if ($nextOffset < count($recipients)) {
            self::dispatch($this->campaignId, $nextOffset);
        } else {
            DB::table('sms_campaigns')->where('id', $this->campaignId)->update(['status' => 'sent', 'sent_at' => now()]);
        }
    }

    public function failed(\Throwable $exception): void
    {
        DB::table('sms_campaigns')->where('id', $this->campaignId)->update(['status' => 'failed']);
        Log::error('SMS campaign exhausted retries', ['campaign_id' => $this->campaignId, 'error' => $exception::class]);
    }
}
