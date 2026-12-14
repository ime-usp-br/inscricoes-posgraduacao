<?php

namespace App\Console\Commands;

use App\Models\Periodo;
use App\Services\ReprovacaoPagamentosVencidosService;
use Illuminate\Console\Command;

class ReprovarPagamentosVencidosCommand extends Command
{
    protected $signature = 'pagamentos:reprovar-vencidos
                            {--periodo= : ID do período (padrão: todos os períodos com inscrições encerradas)}
                            {--dry-run : Apenas exibe o que seria alterado}';

    protected $description = 'Reprova automaticamente inscrições com pagamento em aberto após o prazo.';

    public function handle(ReprovacaoPagamentosVencidosService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $periodoId = $this->option('periodo');

        if (is_numeric($periodoId)) {
            $periodo = Periodo::query()->find((int) $periodoId);

            if ($periodo === null) {
                $this->error('Período não encontrado.');

                return self::FAILURE;
            }

            $periodos = collect([$periodo]);
        } else {
            $periodos = Periodo::query()
                ->where('data_fim_inscricao', '<', now())
                ->orderByDesc('ano')
                ->orderByDesc('semestre')
                ->get();
        }

        if ($periodos->isEmpty()) {
            $this->info('Nenhum período encerrado encontrado.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->warn('Modo dry-run: nada será persistido.');
        }

        foreach ($periodos as $periodo) {
            $resultado = $service->reprovar($periodo, $dryRun);

            $this->info("Período {$periodo->ano}/{$periodo->semestre}");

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
