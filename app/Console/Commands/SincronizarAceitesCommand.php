<?php

namespace App\Console\Commands;

use App\Models\Periodo;
use App\Services\AceiteInscricaoService;
use Illuminate\Console\Command;
use RuntimeException;

class SincronizarAceitesCommand extends Command
{
    protected $signature = 'aceites:sincronizar
                            {--periodo= : ID do período (padrão: período ativo ou mais recente)}
                            {--dry-run : Apenas calcula o que seria feito}
                            {--reenviar : Reenvia convites pendentes já notificados}';

    protected $description = 'Cria convites de aceite e enfileira as notificações para as inscrições elegíveis.';

    public function handle(AceiteInscricaoService $service): int
    {
        $periodo = $this->resolverPeriodo();

        if ($periodo === null) {
            $this->error('Nenhum período encontrado.');

            return self::FAILURE;
        }

        $this->info("Período: {$periodo->ano}/{$periodo->semestre}");

        if ($this->option('dry-run')) {
            $this->warn('Modo dry-run: nada será persistido ou enviado.');
        }

        try {
            $resultado = $service->sincronizar(
                $periodo,
                (bool) $this->option('dry-run'),
                (bool) $this->option('reenviar')
            );
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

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
