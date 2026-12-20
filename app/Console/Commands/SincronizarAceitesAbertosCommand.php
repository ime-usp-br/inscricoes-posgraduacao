<?php

namespace App\Console\Commands;

use App\Models\Periodo;
use App\Services\AceiteInscricaoService;
use Illuminate\Console\Command;
use RuntimeException;

class SincronizarAceitesAbertosCommand extends Command
{
    protected $signature = 'aceites:sincronizar-abertos {--dry-run : Apenas calcula o que seria feito}';

    protected $description = 'Cria convites e enfileira as notificações para os períodos com aceite aberto.';

    public function handle(AceiteInscricaoService $service): int
    {
        $periodos = Periodo::query()
            ->aceitesAbertos()
            ->orderBy('id')
            ->get();

        if ($periodos->isEmpty()) {
            $this->info('Nenhum período com aceite aberto.');

            return self::SUCCESS;
        }

        foreach ($periodos as $periodo) {
            $this->info("Período: {$periodo->nomeExibicao()}");

            try {
                $resultado = $service->sincronizar($periodo, (bool) $this->option('dry-run'));
            } catch (RuntimeException $exception) {
                $this->error($exception->getMessage());

                continue;
            }

            if (! (bool) $this->option('dry-run')) {
                AceiteInscricaoService::registrarUltimaSincronizacao(
                    $periodo,
                    'automatica',
                    $resultado,
                    'Execução automática',
                );
            }

            $this->table(
                ['Métrica', 'Quantidade'],
                collect($resultado)
                    ->map(fn (int $valor, string $chave): array => [$chave, $valor])
                    ->values()
                    ->all()
            );
        }

        return self::SUCCESS;
    }
}
