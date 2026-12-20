<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class MaintainResultIndexes extends Command
{
    protected $signature = 'db:results-indexes:maintain';

    protected $description = 'Build the agent and created_at index concurrently on every results partition';

    public function handle(): int
    {
        $database = DB::connection('pgsql_direct');
        try {
            $partitions = $database->select(<<<'SQL'
                SELECT child.relname AS table_name
                FROM pg_inherits inheritance
                JOIN pg_class child ON child.oid = inheritance.inhrelid
                WHERE inheritance.inhparent = 'results'::regclass
                ORDER BY child.relname
                SQL);
            $database->statement('CREATE INDEX IF NOT EXISTS idx_results_agent_created_at ON ONLY results (agent_id, created_at DESC)');

            foreach ($partitions as $partition) {
                $table = $this->quoteIdentifier((string) $partition->table_name);
                $indexName = 'idx_'.(string) $partition->table_name.'_agent_created_at';
                $index = $this->quoteIdentifier($indexName);
                $alreadyAttached = $database->selectOne(<<<'SQL'
                    SELECT EXISTS (
                        SELECT 1
                        FROM pg_inherits attached
                        JOIN pg_class child_index ON child_index.oid = attached.inhrelid
                        JOIN pg_index child_definition ON child_definition.indexrelid = child_index.oid
                        JOIN pg_class child_table ON child_table.oid = child_definition.indrelid
                        WHERE attached.inhparent = 'idx_results_agent_created_at'::regclass
                          AND child_table.relname = ?
                    ) AS attached
                    SQL, [(string) $partition->table_name]);
                if ($alreadyAttached?->attached) {
                    continue;
                }
                $database->getPdo()->exec("CREATE INDEX CONCURRENTLY IF NOT EXISTS {$index} ON {$table} (agent_id, created_at DESC)");
                $attached = $database->selectOne(
                    'SELECT EXISTS (SELECT 1 FROM pg_inherits WHERE inhparent = ?::regclass AND inhrelid = ?::regclass) AS attached',
                    ['idx_results_agent_created_at', $indexName],
                );
                if (! $attached?->attached) {
                    $database->statement("ALTER INDEX idx_results_agent_created_at ATTACH PARTITION {$index}");
                }
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Could not maintain results indexes; check PostgreSQL logs');

            return self::FAILURE;
        }

        $this->info('Agent/timestamp indexes are attached on all results partitions');

        return self::SUCCESS;
    }

    private function quoteIdentifier(string $identifier): string
    {
        if (preg_match('/^[a-z][a-z0-9_]{0,62}$/', $identifier) !== 1) {
            throw new \RuntimeException('Unexpected PostgreSQL identifier');
        }

        return '"'.$identifier.'"';
    }
}
