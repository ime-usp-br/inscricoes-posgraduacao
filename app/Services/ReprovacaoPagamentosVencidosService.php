<?php

namespace App\Services;

use App\Enums\InscricaoStatus;
use App\Models\Inscricao;
use App\Models\Periodo;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReprovacaoPagamentosVencidosService
{
    public const JUSTIFICATIVA = 'Pagamento não identificado até o fim do prazo de pagamento.';

    /**
     * @return array{
     *     avaliados: int,
     *     reprovados: int,
     *     reprovarias: int,
     *     isencao_pendente: int,
     *     dentro_do_prazo: int,
     *     sem_pagamento_em_aberto: int,
     *     falhas: int
     * }
     */
    public function reprovar(Periodo $periodo, bool $dryRun = false): array
    {
        $resultado = [
            'avaliados' => 0,
            'reprovados' => 0,
            'reprovarias' => 0,
            'isencao_pendente' => 0,
            'dentro_do_prazo' => 0,
            'sem_pagamento_em_aberto' => 0,
            'falhas' => 0,
        ];

        Inscricao::query()
            ->where('periodo_id', $periodo->id)
            ->where('etapa_concluida', '>=', 3)
            ->whereNotIn('status', [
                InscricaoStatus::ReprovadoSecretaria->value,
                InscricaoStatus::ReprovadoProfessor->value,
            ])
            ->whereNotNull('pagamentos_disciplinas')
            ->with([
                'periodo',
                'solicitacaoIsencao',
                'disciplinaObrigatoria',
                'disciplinaOpcional1',
                'disciplinaOpcional2',
            ])
            ->chunkById(100, function ($inscricoes) use (&$resultado, $dryRun, $periodo): void {
                foreach ($inscricoes as $inscricao) {
                    $resultado['avaliados']++;

                    if (
                        ! $inscricao->isCandidatoSujeitoAPagamento()
                        || $inscricao->slotsComPagamentoEmAbertoParaReprovacao() === []
                    ) {
                        $resultado['sem_pagamento_em_aberto']++;

                        continue;
                    }

                    if ($inscricao->temIsencaoPendente()) {
                        $resultado['isencao_pendente']++;

                        continue;
                    }

                    if (! $inscricao->prazoPagamentoExpirado()) {
                        $resultado['dentro_do_prazo']++;

                        continue;
                    }

                    if ($dryRun) {
                        $resultado['reprovarias']++;

                        continue;
                    }

                    try {
                        $disciplinasReprovadas = $inscricao->reprovarDisciplinasComPagamentoEmAbertoPelaSecretaria(self::JUSTIFICATIVA);

                        if ($disciplinasReprovadas > 0) {
                            $resultado['reprovados']++;
                        }

                        Log::info('Disciplinas reprovadas automaticamente por pagamento não identificado.', [
                            'inscricao_id' => $inscricao->id,
                            'periodo_id' => $periodo->id,
                            'disciplinas_reprovadas' => $disciplinasReprovadas,
                        ]);
                    } catch (Throwable $exception) {
                        $resultado['falhas']++;
                        Log::warning('Falha ao reprovar disciplinas por pagamento não identificado.', [
                            'inscricao_id' => $inscricao->id,
                            'periodo_id' => $periodo->id,
                            'erro' => $exception->getMessage(),
                        ]);
                    }
                }
            });

        return $resultado;
    }
}
