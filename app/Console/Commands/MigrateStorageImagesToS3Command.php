<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Models\Movie;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MigrateStorageImagesToS3Command extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'storage:migrate-to-s3
        {--source-disk=local : Disco de origem onde as imagens estão armazenadas}
        {--target-disk=s3 : Disco S3 de destino para o qual as imagens serão enviadas}
        {--keep-local : Mantém as imagens no armazenamento local após a migração}
        {--as-url : Salva a URL completa do S3 no banco de dados (padrão)}
        {--as-path : Salva o caminho relativo no S3 no banco de dados em vez da URL completa}
        {--chunk=100 : Quantidade de registros processados por lote}
        {--dry-run : Simula o processo de migração sem transferir arquivos, alterar banco ou deletar arquivos}
        {--force : Executa em ambiente de produção sem confirmação interativa}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migra imagens (capas de livros e pôsteres de filmes) do storage local para o S3, atualiza o banco e remove os arquivos locais.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $sourceDisk = (string) $this->option('source-disk');
        $targetDisk = (string) $this->option('target-disk');
        $keepLocal = (bool) $this->option('keep-local');
        $storeAsPath = (bool) $this->option('as-path');
        $dryRun = (bool) $this->option('dry-run');
        $chunkSize = max(1, (int) $this->option('chunk'));
        $force = (bool) $this->option('force');

        if ($dryRun) {
            $this->warn('🧪 Modo DRY-RUN ativado. Nenhuma alteração real será feita.');
        }

        if (app()->environment('production') && ! $force && ! $dryRun) {
            if (! $this->confirm('Você está em ambiente de PRODUÇÃO. Deseja realmente prosseguir com a migração?')) {
                $this->info('Operação cancelada pelo usuário.');

                return self::SUCCESS;
            }
        }

        // Validação da configuração dos discos
        if (! config("filesystems.disks.{$sourceDisk}")) {
            $this->error("Disco de origem '{$sourceDisk}' não está configurado em config/filesystems.php.");

            return self::FAILURE;
        }

        if (! config("filesystems.disks.{$targetDisk}")) {
            $this->error("Disco de destino '{$targetDisk}' não está configurado em config/filesystems.php.");

            return self::FAILURE;
        }

        $this->info("Iniciando migração de imagens de '{$sourceDisk}' para '{$targetDisk}'...");

        $stats = [
            'books' => ['total' => 0, 'migrated' => 0, 'skipped' => 0, 'failed' => 0],
            'movies' => ['total' => 0, 'migrated' => 0, 'skipped' => 0, 'failed' => 0],
        ];

        // 1. Migração de capas de Livros
        $this->line('');
        $this->info('📚 Migrando capas de livros (Book::cover_path)...');
        $this->migrateCollection(
            modelClass: Book::class,
            column: 'cover_path',
            targetPrefix: 'covers',
            sourceDisk: $sourceDisk,
            targetDisk: $targetDisk,
            keepLocal: $keepLocal,
            storeAsPath: $storeAsPath,
            dryRun: $dryRun,
            chunkSize: $chunkSize,
            statsRef: $stats['books']
        );

        // 2. Migração de pôsteres de Filmes
        $this->line('');
        $this->info('🎬 Migrando pôsteres de filmes (Movie::poster_path)...');
        $this->migrateCollection(
            modelClass: Movie::class,
            column: 'poster_path',
            targetPrefix: 'posters',
            sourceDisk: $sourceDisk,
            targetDisk: $targetDisk,
            keepLocal: $keepLocal,
            storeAsPath: $storeAsPath,
            dryRun: $dryRun,
            chunkSize: $chunkSize,
            statsRef: $stats['movies']
        );

        // Resumo final
        $this->line('');
        $this->table(
            ['Entidade', 'Total Analisado', 'Migrados', 'Ignorados/Já no S3', 'Falhas'],
            [
                ['Livros', $stats['books']['total'], $stats['books']['migrated'], $stats['books']['skipped'], $stats['books']['failed']],
                ['Filmes', $stats['movies']['total'], $stats['movies']['migrated'], $stats['movies']['skipped'], $stats['movies']['failed']],
            ]
        );

        $hasFailures = ($stats['books']['failed'] > 0 || $stats['movies']['failed'] > 0);

        if ($hasFailures) {
            $this->warn('⚠️ A migração foi concluída com algumas falhas. Verifique os logs.');

            return self::FAILURE;
        }

        $this->info('✅ Migração de imagens para o S3 concluída com sucesso!');

        return self::SUCCESS;
    }

    /**
     * Processa a migração para uma entidade específica.
     *
     * @param  class-string<Model>  $modelClass
     * @param  array{total: int, migrated: int, skipped: int, failed: int}  $statsRef
     */
    private function migrateCollection(
        string $modelClass,
        string $column,
        string $targetPrefix,
        string $sourceDisk,
        string $targetDisk,
        bool $keepLocal,
        bool $storeAsPath,
        bool $dryRun,
        int $chunkSize,
        array &$statsRef
    ): void {
        $query = $modelClass::whereNotNull($column)->where($column, '!=', '');
        $count = $query->count();
        $statsRef['total'] = $count;

        if ($count === 0) {
            $this->line("Nenhum registro com {$column} preenchido.");

            return;
        }

        $progressBar = $this->output->createProgressBar($count);
        $progressBar->start();

        $query->chunkById($chunkSize, function ($items) use (
            $column,
            $targetPrefix,
            $sourceDisk,
            $targetDisk,
            $keepLocal,
            $storeAsPath,
            $dryRun,
            $progressBar,
            &$statsRef
        ) {
            foreach ($items as $item) {
                $originalPath = (string) $item->{$column};

                // Se já for uma URL externa ou S3, ignora
                if ($this->isAlreadyRemote($originalPath, $targetDisk)) {
                    $statsRef['skipped']++;
                    $progressBar->advance();

                    continue;
                }

                // Normalização do caminho local e destino S3
                $normalizedSourcePath = $this->sanitizeRelativePath($originalPath);
                $targetRelativePath = $this->generateTargetKey($normalizedSourcePath, $targetPrefix, $item->user_id ?? 'common');

                // Verifica se o arquivo de origem existe
                if (! Storage::disk($sourceDisk)->exists($normalizedSourcePath)) {
                    $this->warn("\n[AVISO] Arquivo não encontrado no disco '{$sourceDisk}': {$normalizedSourcePath} (ID: {$item->id})");
                    $statsRef['skipped']++;
                    $progressBar->advance();

                    continue;
                }

                if ($dryRun) {
                    $statsRef['migrated']++;
                    $progressBar->advance();

                    continue;
                }

                try {
                    $stream = Storage::disk($sourceDisk)->readStream($normalizedSourcePath);
                    if ($stream === false || $stream === null) {
                        throw new \RuntimeException("Falha ao abrir stream de leitura para '{$normalizedSourcePath}'.");
                    }

                    // Upload via stream para o disco S3
                    $uploaded = Storage::disk($targetDisk)->writeStream($targetRelativePath, $stream, [
                        'visibility' => 'public',
                    ]);

                    if (is_resource($stream)) {
                        fclose($stream);
                    }

                    if (! $uploaded && ! Storage::disk($targetDisk)->exists($targetRelativePath)) {
                        throw new \RuntimeException("Falha ao salvar arquivo no destino '{$targetDisk}': {$targetRelativePath}");
                    }

                    // Determina o valor a ser salvo no banco
                    $newDbValue = $storeAsPath
                        ? $targetRelativePath
                        : Storage::disk($targetDisk)->url($targetRelativePath);

                    // Atualiza o banco dentro de uma transação
                    DB::transaction(function () use ($item, $column, $newDbValue) {
                        $item->update([$column => $newDbValue]);
                    });

                    // Remove do armazenamento local se solicitado
                    if (! $keepLocal) {
                        Storage::disk($sourceDisk)->delete($normalizedSourcePath);
                    }

                    $statsRef['migrated']++;
                } catch (Throwable $e) {
                    $statsRef['failed']++;
                    Log::error("Erro na migração de imagem (ID: {$item->id}): {$e->getMessage()}", [
                        'exception' => $e,
                        'model' => get_class($item),
                        'id' => $item->id,
                        'source' => $normalizedSourcePath,
                        'target' => $targetRelativePath,
                    ]);
                    $this->error("\n[ERRO] Falha ao migrar {$column} ID {$item->id}: {$e->getMessage()}");
                }

                $progressBar->advance();
            }
        });

        $progressBar->finish();
        $this->line('');
    }

    /**
     * Sanitiza o caminho relativo prevenindo Directory Traversal.
     */
    private function sanitizeRelativePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = ltrim($path, '/');

        // Impede traversal com ../
        $segments = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($segments);
            } else {
                $segments[] = $part;
            }
        }

        return implode('/', $segments);
    }

    /**
     * Gera a chave/caminho limpo no bucket S3.
     */
    private function generateTargetKey(string $sourcePath, string $prefix, mixed $userId): string
    {
        $filename = basename($sourcePath);

        return "{$prefix}/{$userId}/{$filename}";
    }

    /**
     * Determina se o registro já aponta para um endereço remoto ou S3.
     */
    private function isAlreadyRemote(string $path, string $targetDisk): bool
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return true;
        }

        return false;
    }
}
