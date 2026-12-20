<?php

namespace App\Console\Commands;

use App\Services\IntegracoesUspService;
use Illuminate\Console\Command;

class CheckIntegracoesUspCommand extends Command
{
    protected $signature = 'usp:check-integrations
                            {--testar-conexao : Testa a conectividade real com Senha Única, Replicado e WSPIX}';

    protected $description = 'Verifica a configuração e a saúde das integrações com Senha Única, Replicado e WSPIX.';

    public function handle(IntegracoesUspService $service): int
    {
        $testarConexao = (bool) $this->option('testar-conexao');

        $resultados = [
            $service->verificarSenhaUnica($testarConexao),
            $service->verificarReplicado($testarConexao),
            $service->verificarWspix($testarConexao),
        ];

        $this->table(
            ['Integração', 'Status', 'Detalhe'],
            array_map(
                fn (array $resultado): array => [
                    $resultado['integracao'],
                    $resultado['status'],
                    $resultado['detalhe'],
                ],
                $resultados,
            ),
        );

        $falhas = array_filter(
            $resultados,
            fn (array $resultado): bool => $resultado['status'] === 'FALHA',
        );

        if ($falhas !== []) {
            $this->error('Uma ou mais integrações apresentaram falha na verificação.');

            return self::FAILURE;
        }

        $this->info('Todas as integrações verificadas estão OK.');

        return self::SUCCESS;
    }
}
