<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SqlMigrate extends Command
{
    protected $signature = 'db:sql-migrate';

    protected $description = 'Apply numbered raw SQL migrations from database/sql';

    public function handle(): int
    {
        $database = DB::connection('pgsql_direct');
        $database->statement('CREATE TABLE IF NOT EXISTS schema_migrations (migration VARCHAR(255) PRIMARY KEY, applied_at TIMESTAMPTZ NOT NULL DEFAULT NOW())');
        $files = glob(database_path('sql/*.sql')) ?: [];
        sort($files, SORT_STRING);

        foreach ($files as $file) {
            $name = basename($file);
            if ($database->table('schema_migrations')->where('migration', $name)->exists()) {
                continue;
            }

            $sql = file_get_contents($file);
            if (! is_string($sql) || trim($sql) === '') {
                throw new RuntimeException("SQL migration {$name} is empty or unreadable");
            }

            $this->line("Applying {$name}");
            $database->getPdo()->exec($sql);
            $database->table('schema_migrations')->insert(['migration' => $name]);
        }

        $this->info('Raw SQL migrations are up to date');

        return self::SUCCESS;
    }
}
