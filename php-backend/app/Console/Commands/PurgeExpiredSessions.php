<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PurgeExpiredSessions extends Command
{
    protected $signature = 'sessions:purge-expired';

    protected $description = 'Delete expired user sessions in bounded batches';

    public function handle(): int
    {
        do {
            $tokens = DB::table('user_sessions')->where('expires_at', '<', now())
                ->limit(5_000)
                ->pluck('token');
            if ($tokens->isNotEmpty()) {
                DB::table('user_sessions')->whereIn('token', $tokens)->delete();
                usleep(100_000);
            }
        } while ($tokens->isNotEmpty());

        return self::SUCCESS;
    }
}
