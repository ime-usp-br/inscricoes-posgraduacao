<?php

namespace App\Console\Commands;

use App\Models\Periodo;
use App\Services\AceiteInscricaoService;
use Illuminate\Console\Command;

class EnviarLembretesAceiteCommand extends Command
{
    protected $signature = 'aceites:enviar-lembretes
                            {--periodo= : ID do período (padrão: período ativo ou mais recente)}
                            {--dry-run : Apenas calcula o que seria feito}';

    protected $description = 'Envia o lembrete do último dia para candidatos com pendências de aceite.';

    public function handle(AceiteInscricaoService $service): int
    {
        $periodo = $this->resolverPeriodo();

        if ($periodo === null) {
            $this->error('Nenhum período encontrado.');

            return self::FAILURE;
        }

        $this->info("Período: {$periodo->ano}/{$periodo->semestre}");

        $resultado = $service->enviarLembretes($periodo, (bool) $this->option('dry-run'));

        $this->table(
            ['Métrica', 'Quantidade'],
            collect($resultado)
                ->map(fn (int $valor, string $chave): array => [$chave, $valor])
                ->values()
                ->all()
        );

        return self::SUCCESS;
    }

    private function resolverPeriodo(): ?Periodo
    {
        $periodoId = $this->option('periodo');

        if (is_numeric($periodoId)) {
            return Periodo::query()->find((int) $periodoId);
        }

        return Periodo::ativoParaAceites()
            ?? Periodo::emAndamento()
            ?? Periodo::query()->orderByDesc('ano')->orderByDesc('semestre')->first();
    }
}
