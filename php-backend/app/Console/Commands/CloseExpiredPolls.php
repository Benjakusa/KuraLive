<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class CloseExpiredPolls extends Command
{
    protected $signature = 'polls:close-expired';

    protected $description = 'Close expired active polls in bounded batches';

    public function handle(): int
    {
        do {
            $polls = DB::table('polls')->where('status', 'active')
                ->where('ends_at', '<', now())
                ->limit(500)
                ->get(['id', 'share_token']);
            foreach ($polls as $poll) {
                DB::table('polls')->where('id', $poll->id)->update(['status' => 'closed']);
                try {
                    Cache::store('redis')->forget('poll:public:'.$poll->share_token);
                    Cache::store('redis')->forget('poll:vote:'.$poll->share_token);
                } catch (Throwable) {
                    // Poll cache TTL bounds stale status when Redis is unavailable.
                }
            }
        } while ($polls->isNotEmpty());

        return self::SUCCESS;
    }
}
