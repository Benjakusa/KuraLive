<?php

namespace App\Console\Commands;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class MaintainPartitions extends Command
{
    protected $signature = 'db:partitions:maintain';

    protected $description = 'Create upcoming quarterly results partitions and alert on default rows';

    public function handle(): int
    {
        $database = DB::connection('pgsql_direct');
        try {
            for ($offset = 1; $offset <= 4; $offset++) {
                $month = (int) now()->month;
                $quarterStartMonth = (int) (floor(($month - 1) / 3) * 3 + 1);
                $start = (new DateTimeImmutable(now()->year.'-'.str_pad((string) $quarterStartMonth, 2, '0', STR_PAD_LEFT).'-01'))
                    ->modify('+'.($offset * 3).' months');
                $end = $start->modify('+3 months');
                $quarter = (int) ceil(((int) $start->format('n')) / 3);
                $name = sprintf('results_y%s_q%d', $start->format('Y'), $quarter);
                $from = $start->format('Y-m-d');
                $to = $end->format('Y-m-d');

                $database->statement(
                    sprintf(
                        'CREATE TABLE IF NOT EXISTS %s PARTITION OF results FOR VALUES FROM (%s) TO (%s)',
                        $name,
                        $database->getPdo()->quote($from),
                        $database->getPdo()->quote($to),
                    ),
                );
            }

            if ($this->call('db:results-indexes:maintain') !== self::SUCCESS) {
                return self::FAILURE;
            }

            $defaultRows = (int) $database->table('results_default')->count();
            if ($defaultRows > 0) {
                Log::critical('Results default partition contains rows; move them to matching quarterly partitions', [
                    'partition' => 'results_default',
                    'row_count' => $defaultRows,
                ]);
                $this->error("results_default contains {$defaultRows} rows");

                return self::FAILURE;
            }
        } catch (Throwable $exception) {
            Log::error('Results partition maintenance failed', ['exception' => $exception::class]);
            $this->error('Partition maintenance failed');

            return self::FAILURE;
        }

        $this->info('Created four upcoming results partitions; results_default is empty');

        return self::SUCCESS;
    }
}
