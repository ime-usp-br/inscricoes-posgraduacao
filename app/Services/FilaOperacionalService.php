<?php

namespace App\Services;

use App\Models\FailedJob;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class FilaOperacionalService
{
    /**
     * @return array{falhas: int, pendentes: int}
     */
    public function resumo(): array
    {
        return [
            'falhas' => FailedJob::query()->count(),
            'pendentes' => $this->contarPendentes(),
        ];
    }

    public function reprocessar(string $uuid): void
    {
        $existe = FailedJob::query()->where('uuid', $uuid)->exists();

        if (! $existe) {
            throw new RuntimeException('Job falhado não encontrado.');
        }

        Artisan::call('queue:retry', ['id' => [$uuid]]);
    }

    public function reprocessarTodos(): void
    {
        Artisan::call('queue:retry', ['id' => ['all']]);
    }

    private function contarPendentes(): int
    {
        if (config('queue.default') !== 'database') {
            return 0;
        }

        try {
            if (! Schema::hasTable('jobs')) {
                return 0;
            }

            return DB::table('jobs')->count();
        } catch (Throwable) {
            return 0;
        }
    }
}
