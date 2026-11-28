<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class MigrateSqliteDataCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:migrate-from-sqlite
        {--source= : Caminho para o arquivo SQLite de origem (padrão: database/database.sqlite)}
        {--truncate : Limpa os dados das tabelas no banco de destino antes de importar}
        {--dry-run : Simula a leitura e mostra quantos registros seriam migrados sem gravar no destino}
        {--chunk=200 : Quantidade de registros inseridos por lote}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migra os dados do banco SQLite antigo para a conexão padrão atual mantendo o mesmo esquema.';

    /**
     * Tabelas na ordem de dependência das chaves estrangeiras.
     *
     * @var list<string>
     */
    private const TABLES = [
        'users',
        'personal_access_tokens',
        'tags',
        'books',
        'reviews',
        'book_tag',
        'reading_logs',
        'movies',
        'movie_reviews',
        'movie_tag',
        'suggestions',
        'suggested_media',
        'rejected_suggestions',
        'writing_entries',
        'tag_writing_entry',
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $sourcePath = $this->resolveSourcePath();
        $targetConnectionName = Config::get('database.default');
        $dryRun = (bool) $this->option('dry-run');
        $truncate = (bool) $this->option('truncate');
        $chunkSize = max(1, (int) $this->option('chunk'));

        if (! is_file($sourcePath)) {
            $this->error("Arquivo SQLite não encontrado: {$sourcePath}");

            return self::FAILURE;
        }

        if ($targetConnectionName === 'sqlite') {
            $targetSqlitePath = realpath((string) Config::get('database.connections.sqlite.database')) ?: Config::get('database.connections.sqlite.database');
            if (realpath($sourcePath) === $targetSqlitePath) {
                $this->error('A conexão atual já aponta para o mesmo arquivo SQLite de origem. Configure o .env para a conexão de destino (ex: pgsql) antes de rodar este comando.');

                return self::FAILURE;
            }
        }

        $sourceConnectionName = 'sqlite_legacy_migration';
        Config::set("database.connections.{$sourceConnectionName}", [
            'driver' => 'sqlite',
            'database' => $sourcePath,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge($sourceConnectionName);

        $source = DB::connection($sourceConnectionName);
        $target = DB::connection($targetConnectionName);

        $this->info("Origem (SQLite): {$sourcePath}");
        $this->info("Destino ({$targetConnectionName} / {$target->getDriverName()}): {$target->getDatabaseName()}");

        if ($dryRun) {
            $this->warn('Modo --dry-run ativado: nenhum dado será alterado no destino.');
        }

        $tablesToMigrate = $this->resolveTables($sourceConnectionName, $targetConnectionName);

        if ($tablesToMigrate === []) {
            $this->warn('Nenhuma tabela compatível encontrada entre origem e destino.');

            return self::SUCCESS;
        }

        $summary = [];
        $targetNonEmpty = [];

        foreach ($tablesToMigrate as $table) {
            $sourceCount = $source->table($table)->count();
            $targetCount = $target->table($table)->count();
            $summary[$table] = $sourceCount;

            if ($targetCount > 0) {
                $targetNonEmpty[$table] = $targetCount;
            }
        }

        $this->table(
            ['Tabela', 'Registros no SQLite', 'Registros no Destino'],
            collect($tablesToMigrate)->map(fn (string $table) => [
                $table,
                $summary[$table],
                $targetNonEmpty[$table] ?? 0,
            ])->all()
        );

        if ($dryRun) {
            $this->info('Simulação concluída.');

            return self::SUCCESS;
        }

        if ($targetNonEmpty !== [] && ! $truncate) {
            $this->warn('O banco de destino já possui registros em uma ou mais tabelas.');

            if (! $this->confirm('Deseja continuar mesmo assim? (Recomendado usar --truncate se quiser substituir os dados)', false)) {
                $this->info('Operação cancelada.');

                return self::SUCCESS;
            }
        }

        if ($truncate && ! $this->confirm('Tem certeza que deseja LIMPAR as tabelas listadas no banco de destino antes de importar?', false)) {
            $this->info('Operação cancelada.');

            return self::SUCCESS;
        }

        try {
            $target->transaction(function () use ($source, $target, $targetConnectionName, $tablesToMigrate, $truncate, $chunkSize): void {
                if ($truncate) {
                    $this->line('Limpando tabelas de destino...');
                    foreach (array_reverse($tablesToMigrate) as $table) {
                        $target->table($table)->delete();
                    }
                }

                foreach ($tablesToMigrate as $table) {
                    $this->migrateTable($source, $target, $targetConnectionName, $table, $chunkSize);
                }

                if ($target->getDriverName() === 'pgsql') {
                    $this->resetPostgresSequences($target, $tablesToMigrate);
                }
            });
        } catch (Throwable $e) {
            $this->error('Erro ao migrar dados (transação revertida): '.$e->getMessage());

            return self::FAILURE;
        } finally {
            DB::disconnect($sourceConnectionName);
        }

        $this->newLine();
        $this->info('Migração de dados concluída com sucesso!');

        return self::SUCCESS;
    }

    private function resolveSourcePath(): string
    {
        $sourceOption = $this->option('source');

        if (! is_string($sourceOption) || trim($sourceOption) === '') {
            return database_path('database.sqlite');
        }

        if (str_starts_with($sourceOption, DIRECTORY_SEPARATOR)) {
            return $sourceOption;
        }

        return base_path($sourceOption);
    }

    /**
     * @return list<string>
     */
    private function resolveTables(string $sourceConnection, string $targetConnection): array
    {
        $sourceSchema = Schema::connection($sourceConnection);
        $targetSchema = Schema::connection($targetConnection);
        $validTables = [];

        foreach (self::TABLES as $table) {
            if (! $sourceSchema->hasTable($table)) {
                $this->warn("Tabela '{$table}' não existe no SQLite de origem; ignorando.");

                continue;
            }

            if (! $targetSchema->hasTable($table)) {
                $this->warn("Tabela '{$table}' não existe no banco de destino (rode 'php artisan migrate' antes); ignorando.");

                continue;
            }

            $validTables[] = $table;
        }

        return $validTables;
    }

    private function migrateTable(
        Connection $source,
        Connection $target,
        string $targetConnectionName,
        string $table,
        int $chunkSize
    ): void {
        $rows = $source->table($table)->get();

        if ($rows->isEmpty()) {
            $this->line(" - {$table}: 0 registros (pulando)");

            return;
        }

        $targetColumns = Schema::connection($targetConnectionName)->getColumns($table);
        $targetColumnNames = array_column($targetColumns, 'name');
        $booleanColumns = [];

        foreach ($targetColumns as $column) {
            $typeName = strtolower((string) ($column['type_name'] ?? ''));
            $type = strtolower((string) ($column['type'] ?? ''));

            if (in_array($typeName, ['bool', 'boolean'], true) || str_contains($type, 'bool')) {
                $booleanColumns[$column['name']] = true;
            }
        }

        $payload = [];

        foreach ($rows as $row) {
            $record = [];

            foreach ((array) $row as $column => $value) {
                if (! in_array($column, $targetColumnNames, true)) {
                    continue;
                }

                if (isset($booleanColumns[$column]) && $value !== null) {
                    $value = (bool) $value;
                }

                $record[$column] = $value;
            }

            $payload[] = $record;
        }

        foreach (array_chunk($payload, $chunkSize) as $chunk) {
            $target->table($table)->insert($chunk);
        }

        $count = count($payload);
        $this->info(" - {$table}: {$count} registro(s) migrado(s)");
    }

    /**
     * Atualiza as sequences do PostgreSQL para evitar conflito de IDs em novos inserts.
     *
     * @param  list<string>  $tables
     */
    private function resetPostgresSequences(Connection $target, array $tables): void
    {
        $this->line('Atualizando sequences do PostgreSQL...');

        foreach ($tables as $table) {
            $sequence = $target->selectOne(
                'SELECT pg_get_serial_sequence(?, ?) AS seq',
                [$table, 'id']
            );

            if (! $sequence || empty($sequence->seq)) {
                continue;
            }

            $maxId = $target->table($table)->max('id');

            if ($maxId === null) {
                $target->selectOne('SELECT setval(?, 1, false)', [$sequence->seq]);
            } else {
                $target->selectOne('SELECT setval(?, ?, true)', [$sequence->seq, (int) $maxId]);
            }
        }
    }
}
