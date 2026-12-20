<?php

namespace App\Services;

use App\Enums\AceiteDisciplinaDecisao;
use App\Enums\AceiteInscricaoStatus;
use App\Enums\AceiteNotificacaoStatus;
use App\Jobs\EnviarConviteAceiteJob;
use App\Jobs\EnviarLembreteAceiteJob;
use App\Models\AceiteDisciplina;
use App\Models\AceiteInscricao;
use App\Models\Inscricao;
use App\Models\Periodo;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class AceiteInscricaoService
{
    public static function chaveUltimaSincronizacao(int $periodoId, bool $todosPeriodos = false): string
    {
        return 'aceites.ultima_sincronizacao.'.($todosPeriodos ? 'todos' : (string) $periodoId);
    }

    /**
     * @param  array<string, int>  $resultado
     */
    public static function registrarUltimaSincronizacao(
        Periodo $periodo,
        string $origem,
        array $resultado,
        ?string $por = null,
    ): void {
        Cache::put(
            self::chaveUltimaSincronizacao($periodo->id),
            [
                'em' => now(),
                'por' => $por,
                'origem' => $origem,
                'resultado' => $resultado,
            ],
            now()->addYear()
        );
    }

    /**
     * Cria o convite para uma inscrição elegível. É idempotente para convites ainda pendentes.
     */
    public function criarConvite(Inscricao $inscricao, bool $enviarNotificacao = true): AceiteInscricao
    {
        $inscricao->refresh();
        $inscricao->loadMissing([
            'periodo',
            'disciplinaObrigatoria',
            'disciplinaOpcional1',
            'disciplinaOpcional2',
        ]);

        if (! $inscricao->podeReceberConviteAceite()) {
            throw new RuntimeException('Esta inscrição ainda não está elegível para o aceite de disciplinas.');
        }

        $prazo = $this->prazoAceiteDoPeriodo($inscricao->periodo);

        $aceite = DB::transaction(function () use ($inscricao, $prazo): AceiteInscricao {
            $aceite = AceiteInscricao::query()
                ->where('inscricao_id', $inscricao->id)
                ->lockForUpdate()
                ->first();

            if ($aceite === null) {
                $aceite = new AceiteInscricao([
                    'inscricao_id' => $inscricao->id,
                    'periodo_id' => $inscricao->periodo_id,
                    'status' => AceiteInscricaoStatus::Pendente,
                    'prazo_aceite_em' => $prazo,
                    'notificacao_status' => AceiteNotificacaoStatus::NaoEnviada,
                    'lembrete_status' => AceiteNotificacaoStatus::NaoEnviada,
                ]);
            } else {
                if ($aceite->prazo_aceite_em === null) {
                    $aceite->prazo_aceite_em = $prazo;
                }

                $aceite->periodo_id = $inscricao->periodo_id;
            }

            $aceite->save();

            return $aceite;
        });

        $aceite = $aceite->fresh(['inscricao', 'disciplinas']) ?? $aceite;

        if ($enviarNotificacao) {
            $this->enfileirarNotificacaoInicial($aceite);
        }

        return $aceite;
    }

    /**
     * Sincroniza os convites de um período, enviando apenas um e-mail inicial por inscrição.
     *
     * @return array{
     *     elegiveis: int,
     *     criados: int,
     *     enfileirados: int,
     *     ja_notificados: int,
     *     respondidos: int,
     *     sem_email: int,
     *     falhas: int,
     *     ignorados: int
     * }
     */
    public function sincronizar(Periodo $periodo, bool $dryRun = false, bool $reenviar = false): array
    {
        $this->prazoAceiteDoPeriodo($periodo);

        if ($periodo->data_inicio_aceite?->isFuture()) {
            throw new RuntimeException('O período de aceite ainda não foi iniciado.');
        }

        $resultado = [
            'elegiveis' => 0,
            'criados' => 0,
            'enfileirados' => 0,
            'ja_notificados' => 0,
            'respondidos' => 0,
            'sem_email' => 0,
            'falhas' => 0,
            'ignorados' => 0,
        ];

        Inscricao::query()
            ->where('periodo_id', $periodo->id)
            ->elegivelParaConviteAceite()
            ->with([
                'periodo',
                'aceiteInscricao.disciplinas',
                'disciplinaObrigatoria',
                'disciplinaOpcional1',
                'disciplinaOpcional2',
            ])
            ->chunkById(100, function (Collection $inscricoes) use (&$resultado, $dryRun, $reenviar): void {
                foreach ($inscricoes as $inscricao) {
                    $resultado['elegiveis']++;

                    $aceite = $inscricao->aceiteInscricao;

                    if ($aceite === null) {
                        if ($dryRun) {
                            $resultado['criados']++;

                            if ($this->temEmail($inscricao)) {
                                $resultado['enfileirados']++;
                            } else {
                                $resultado['sem_email']++;
                            }

                            continue;
                        }

                        try {
                            $novo = $this->criarConvite($inscricao, false);
                            $resultado['criados']++;

                            if ($this->temEmail($inscricao) && $this->enfileirarNotificacaoInicial($novo)) {
                                $resultado['enfileirados']++;
                            } elseif (! $this->temEmail($inscricao)) {
                                $resultado['sem_email']++;
                            }
                        } catch (Throwable $exception) {
                            $resultado['falhas']++;
                            Log::warning('Falha ao criar convite de aceite.', [
                                'inscricao_id' => $inscricao->id,
                                'erro' => $exception->getMessage(),
                            ]);
                        }

                        continue;
                    }

                    if ($aceite->status === AceiteInscricaoStatus::Respondido) {
                        $resultado['respondidos']++;

                        continue;
                    }

                    if (in_array($aceite->status, [AceiteInscricaoStatus::Expirado, AceiteInscricaoStatus::Cancelado], true)) {
                        $resultado['ignorados']++;

                        continue;
                    }

                    if (! $this->temEmail($inscricao)) {
                        $resultado['sem_email']++;

                        continue;
                    }

                    if (! $reenviar && in_array($aceite->notificacao_status, [
                        AceiteNotificacaoStatus::Enviada,
                        AceiteNotificacaoStatus::Agendada,
                    ], true)) {
                        $resultado['ja_notificados']++;

                        continue;
                    }

                    if ($dryRun) {
                        $resultado['enfileirados']++;

                        continue;
                    }

                    try {
                        if ($this->enfileirarNotificacaoInicial($aceite, $reenviar)) {
                            $resultado['enfileirados']++;
                        } else {
                            $resultado['ja_notificados']++;
                        }
                    } catch (Throwable $exception) {
                        $resultado['falhas']++;
                        Log::warning('Falha ao enfileirar convite de aceite.', [
                            'inscricao_id' => $inscricao->id,
                            'erro' => $exception->getMessage(),
                        ]);
                    }
                }
            });

        return $resultado;
    }

    /**
     * Dispara o convite automático quando a inscrição fica pronta e ainda não foi notificada.
     */
    public function notificarSeElegivel(Inscricao $inscricao): ?AceiteInscricao
    {
        if (! (bool) config('aceite.habilitado', false)) {
            return null;
        }

        if (! (bool) config('aceite.envio_automatico', true)) {
            return null;
        }

        $inscricao->refresh();
        $inscricao->loadMissing([
            'periodo',
            'aceiteInscricao.disciplinas',
            'disciplinaObrigatoria',
            'disciplinaOpcional1',
            'disciplinaOpcional2',
        ]);

        if (! $inscricao->podeReceberConviteAceite()) {
            return null;
        }

        $periodo = $inscricao->periodo;

        if (
            $periodo === null
            || $periodo->data_inicio_aceite === null
            || $periodo->data_fim_aceite === null
            || $periodo->data_fim_aceite->isPast()
        ) {
            return null;
        }

        $aceite = $inscricao->aceiteInscricao;

        if ($aceite === null) {
            $aceite = $this->criarConvite($inscricao, false);
        }

        if ($aceite->status !== AceiteInscricaoStatus::Pendente) {
            return $aceite;
        }

        if ($aceite->notificacao_status === AceiteNotificacaoStatus::Enviada) {
            return $aceite;
        }

        if (! $periodo->aceitesAbertos()) {
            return $aceite;
        }

        $this->enfileirarNotificacaoInicial($aceite);

        return $aceite->fresh(['inscricao', 'disciplinas']) ?? $aceite;
    }

    /**
     * Mantém as decisões coerentes quando aprovações de Secretaria ou professor mudam.
     */
    public function sincronizarDecisoesComAprovacoes(Inscricao $inscricao): void
    {
        $inscricao->refresh();
        $inscricao->loadMissing([
            'periodo',
            'aceiteInscricao.disciplinas',
            'disciplinaObrigatoria',
            'disciplinaOpcional1',
            'disciplinaOpcional2',
        ]);

        $aceite = $inscricao->aceiteInscricao;

        if ($aceite !== null) {
            $slotsOfertados = array_column($inscricao->disciplinasElegiveisParaAceite(), 'slot');

            foreach ($aceite->disciplinas as $decisao) {
                if (
                    ! in_array($decisao->slot, $slotsOfertados, true)
                    && $decisao->decisao !== AceiteDisciplinaDecisao::Revogada
                ) {
                    $decisao->decisao = AceiteDisciplinaDecisao::Revogada;
                    $decisao->save();
                }
            }
        }

        $this->notificarSeElegivel($inscricao);
    }

    /**
     * Salva ou atualiza a resposta do candidato, permitindo edições até o prazo.
     *
     * @param  list<string>  $slots
     */
    public function responder(
        AceiteInscricao $aceite,
        array $slots,
        ?string $ip = null,
        ?string $userAgent = null,
    ): AceiteInscricao {
        $slots = array_values(array_unique(array_map('strval', $slots)));

        if (count($slots) > AceiteInscricao::MAX_DISCIPLINAS_ACEITAS) {
            throw new InvalidArgumentException(
                'Você pode aceitar no máximo '.AceiteInscricao::MAX_DISCIPLINAS_ACEITAS.' disciplinas.'
            );
        }

        $aceite = DB::transaction(function () use ($aceite, $slots, $ip, $userAgent): AceiteInscricao {
            /** @var AceiteInscricao $bloqueado */
            $bloqueado = AceiteInscricao::query()
                ->whereKey($aceite->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $bloqueado->podeResponder()) {
                throw new RuntimeException('O prazo para responder ao aceite não está mais disponível.');
            }

            $inscricao = $bloqueado->inscricao()
                ->with(['disciplinaObrigatoria', 'disciplinaOpcional1', 'disciplinaOpcional2'])
                ->firstOrFail();

            $ofertadas = $inscricao->disciplinasElegiveisParaAceite();
            $slotsOfertados = array_column($ofertadas, 'slot');
            $invalidos = array_diff($slots, $slotsOfertados);

            if ($invalidos !== []) {
                throw new InvalidArgumentException('Uma das disciplinas selecionadas não está disponível para aceite.');
            }

            foreach ($ofertadas as $item) {
                AceiteDisciplina::query()->updateOrCreate(
                    [
                        'aceite_inscricao_id' => $bloqueado->id,
                        'slot' => $item['slot'],
                    ],
                    [
                        'disciplina_ofertada_id' => $item['disciplina']->id,
                        'decisao' => in_array($item['slot'], $slots, true)
                            ? AceiteDisciplinaDecisao::Aceita
                            : AceiteDisciplinaDecisao::Recusada,
                    ]
                );
            }

            foreach ($bloqueado->disciplinas()->get() as $decisao) {
                if (! in_array($decisao->slot, $slotsOfertados, true)) {
                    $decisao->decisao = AceiteDisciplinaDecisao::Revogada;
                    $decisao->save();
                }
            }

            $bloqueado->fill([
                'status' => AceiteInscricaoStatus::Respondido,
                'respondido_em' => now(),
                'ip_origem' => $ip,
                'user_agent' => $userAgent,
            ])->save();

            return $bloqueado;
        });

        return $aceite->fresh(['inscricao', 'disciplinas']) ?? $aceite;
    }

    /**
     * Reenvia o e-mail inicial, estendendo o prazo quando o convite já expirou.
     */
    public function reenviar(AceiteInscricao $aceite, bool $forcar = false): bool
    {
        $aceite->refresh();
        $aceite->loadMissing('inscricao');

        if ($aceite->status !== AceiteInscricaoStatus::Pendente) {
            throw new RuntimeException('Somente convites pendentes podem ser reenviados. Reabra o aceite antes de reenviar.');
        }

        $cooldown = max(0, $this->configInt('aceite.reenvio_cooldown_horas', 24));

        if (
            ! $forcar
            && $cooldown > 0
            && $aceite->notificacao_enviada_em !== null
            && $aceite->notificacao_enviada_em->greaterThan(now()->subHours($cooldown))
        ) {
            throw new RuntimeException('Aguarde o intervalo mínimo antes de reenviar este convite.');
        }

        return $this->enfileirarNotificacaoInicial($aceite, true);
    }

    /**
     * Reabre um aceite para correção excepcional após o prazo ou após uma resposta.
     */
    public function reabrir(AceiteInscricao $aceite, CarbonInterface $novoPrazo, ?string $motivo = null): AceiteInscricao
    {
        $aceite->refresh();
        $prazo = $this->normalizarPrazo($novoPrazo);

        DB::transaction(function () use ($aceite, $prazo, $motivo): void {
            $aceite->disciplinas()->delete();

            $aceite->fill([
                'status' => AceiteInscricaoStatus::Pendente,
                'prazo_aceite_em' => $prazo,
                'respondido_em' => null,
                'cancelado_em' => null,
                'motivo_cancelamento' => $motivo,
                'notificacao_status' => AceiteNotificacaoStatus::NaoEnviada,
                'notificacao_agendada_em' => null,
                'notificacao_enviada_em' => null,
                'notificacao_falhou_em' => null,
                'notificacao_erro' => null,
                'notificacao_tentativas' => 0,
                'lembrete_status' => AceiteNotificacaoStatus::NaoEnviada,
                'lembrete_agendado_em' => null,
                'lembrete_enviado_em' => null,
                'lembrete_falhou_em' => null,
                'lembrete_erro' => null,
            ])->save();
        });

        $aceite = $aceite->fresh(['inscricao', 'disciplinas']) ?? $aceite;
        $this->enfileirarNotificacaoInicial($aceite, true);

        return $aceite->fresh(['inscricao', 'disciplinas']) ?? $aceite;
    }

    /**
     * Reenvia o e-mail inicial para todos os convites pendentes do período.
     *
     * @return array{avaliados: int, reenviados: int, ignorados: int, sem_email: int, falhas: int}
     */
    public function reenviarEmLote(Periodo $periodo, bool $forcar = false): array
    {
        $resultado = [
            'avaliados' => 0,
            'reenviados' => 0,
            'ignorados' => 0,
            'sem_email' => 0,
            'falhas' => 0,
        ];

        AceiteInscricao::query()
            ->where('periodo_id', $periodo->id)
            ->where('status', AceiteInscricaoStatus::Pendente->value)
            ->with('inscricao')
            ->orderBy('id')
            ->chunkById(100, function (Collection $aceites) use (&$resultado, $forcar): void {
                foreach ($aceites as $aceite) {
                    $resultado['avaliados']++;

                    if (! $this->temEmail($aceite->inscricao)) {
                        $resultado['sem_email']++;

                        continue;
                    }

                    try {
                        $enviado = $this->reenviar($aceite, $forcar);
                    } catch (RuntimeException) {
                        $resultado['ignorados']++;

                        continue;
                    } catch (Throwable) {
                        $resultado['falhas']++;

                        continue;
                    }

                    if ($enviado) {
                        $resultado['reenviados']++;
                    } else {
                        $resultado['ignorados']++;
                    }
                }
            });

        return $resultado;
    }

    /**
     * Atualiza a data final de aceite do período e sincroniza os aceites existentes.
     *
     * @return array{prazo: ?Carbon, reabertos: int, atualizados: int}
     */
    public function atualizarPrazoAceiteDoPeriodo(
        Periodo $periodo,
        ?CarbonInterface $novoPrazo,
        bool $reabrirExpirados = true,
        ?string $motivo = null,
    ): array {
        $periodo->refresh();
        $prazo = $novoPrazo !== null ? $this->normalizarPrazo($novoPrazo) : null;

        if ($prazo === null) {
            $periodo->data_fim_aceite = null;
            $periodo->save();

            return ['prazo' => null, 'reabertos' => 0, 'atualizados' => 0];
        }

        $deveReabrirExpirados = $reabrirExpirados && $prazo->isFuture();
        $reabertosIds = [];

        $resultado = DB::transaction(function () use ($periodo, $prazo, $deveReabrirExpirados, $motivo, &$reabertosIds): array {
            $periodo->data_fim_aceite = $prazo;
            $periodo->save();

            $reabertos = 0;
            $atualizados = 0;

            AceiteInscricao::query()
                ->where('periodo_id', $periodo->id)
                ->where('status', '!=', AceiteInscricaoStatus::Cancelado->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->each(function (AceiteInscricao $aceite) use (
                    $prazo,
                    $deveReabrirExpirados,
                    $motivo,
                    &$reabertos,
                    &$atualizados,
                    &$reabertosIds,
                ): void {
                    $eraExpirado = $aceite->status === AceiteInscricaoStatus::Expirado;

                    $dados = [
                        'prazo_aceite_em' => $prazo,
                        'lembrete_status' => AceiteNotificacaoStatus::NaoEnviada,
                        'lembrete_agendado_em' => null,
                        'lembrete_enviado_em' => null,
                        'lembrete_falhou_em' => null,
                        'lembrete_erro' => null,
                    ];

                    if ($eraExpirado && $deveReabrirExpirados) {
                        $aceite->disciplinas()->delete();

                        $dados += [
                            'status' => AceiteInscricaoStatus::Pendente,
                            'respondido_em' => null,
                            'cancelado_em' => null,
                            'motivo_cancelamento' => $motivo,
                            'notificacao_status' => AceiteNotificacaoStatus::NaoEnviada,
                            'notificacao_agendada_em' => null,
                            'notificacao_enviada_em' => null,
                            'notificacao_falhou_em' => null,
                            'notificacao_erro' => null,
                            'notificacao_tentativas' => 0,
                        ];

                        $reabertos++;
                        $reabertosIds[] = $aceite->id;
                    }

                    $aceite->fill($dados)->save();
                    $atualizados++;
                });

            return [
                'prazo' => $prazo,
                'reabertos' => $reabertos,
                'atualizados' => $atualizados,
            ];
        });

        foreach ($reabertosIds as $aceiteId) {
            $aceite = AceiteInscricao::query()->find($aceiteId);

            if ($aceite instanceof AceiteInscricao) {
                $this->enfileirarNotificacaoInicial($aceite, true);
            }
        }

        return $resultado;
    }

    /**
     * Reabre em lote os aceites de um período, atualizando a data final do período.
     *
     * @return array{prazo: ?Carbon, reabertos: int, atualizados: int}
     */
    public function reabrirEmLote(Periodo $periodo, CarbonInterface $novoPrazo, ?string $motivo = null): array
    {
        return $this->atualizarPrazoAceiteDoPeriodo($periodo, $novoPrazo, true, $motivo);
    }

    public function cancelar(AceiteInscricao $aceite, ?string $motivo = null): AceiteInscricao
    {
        $aceite->refresh();
        $aceite->fill([
            'status' => AceiteInscricaoStatus::Cancelado,
            'cancelado_em' => now(),
            'motivo_cancelamento' => $motivo,
        ])->save();

        return $aceite->fresh(['inscricao', 'disciplinas']) ?? $aceite;
    }

    public function expirarVencidos(): int
    {
        return AceiteInscricao::query()
            ->where('status', AceiteInscricaoStatus::Pendente)
            ->whereNotNull('prazo_aceite_em')
            ->where('prazo_aceite_em', '<', now())
            ->update(['status' => AceiteInscricaoStatus::Expirado->value]);
    }

    /**
     * Envia o lembrete do último dia para quem ainda tem pendências reais.
     *
     * @return array{avaliados: int, agendados: int, ignorados: int, sem_email: int, sem_notificacao_inicial: int}
     */
    public function enviarLembretes(Periodo $periodo, bool $dryRun = false): array
    {
        $resultado = [
            'avaliados' => 0,
            'agendados' => 0,
            'ignorados' => 0,
            'sem_email' => 0,
            'sem_notificacao_inicial' => 0,
        ];

        AceiteInscricao::query()
            ->where('periodo_id', $periodo->id)
            ->whereIn('status', [AceiteInscricaoStatus::Pendente, AceiteInscricaoStatus::Respondido])
            ->whereDate('prazo_aceite_em', now()->toDateString())
            ->whereNull('lembrete_enviado_em')
            ->where('lembrete_status', '!=', AceiteNotificacaoStatus::Agendada)
            ->with([
                'inscricao.periodo',
                'inscricao.disciplinaObrigatoria',
                'inscricao.disciplinaOpcional1',
                'inscricao.disciplinaOpcional2',
                'disciplinas',
            ])
            ->lazyById()
            ->each(function (AceiteInscricao $aceite) use (&$resultado, $dryRun): void {
                $resultado['avaliados']++;

                if ($aceite->notificacao_status !== AceiteNotificacaoStatus::Enviada) {
                    $resultado['sem_notificacao_inicial']++;

                    return;
                }

                if ($aceite->notificacao_enviada_em?->isToday()) {
                    $resultado['ignorados']++;

                    return;
                }

                if (! $aceite->precisaLembrete()) {
                    $resultado['ignorados']++;

                    return;
                }

                if (! $this->temEmail($aceite->inscricao)) {
                    $resultado['sem_email']++;

                    return;
                }

                if ($dryRun) {
                    $resultado['agendados']++;

                    return;
                }

                $aceite->fill([
                    'lembrete_status' => AceiteNotificacaoStatus::Agendada,
                    'lembrete_agendado_em' => now(),
                    'lembrete_erro' => null,
                ])->save();

                EnviarLembreteAceiteJob::dispatch($aceite->id)->afterCommit();
                $resultado['agendados']++;
            });

        return $resultado;
    }

    private function enfileirarNotificacaoInicial(AceiteInscricao $aceite, bool $forcar = false): bool
    {
        $aceite->refresh();
        $aceite->loadMissing('inscricao.periodo');

        if ($aceite->status !== AceiteInscricaoStatus::Pendente) {
            return false;
        }

        $inicioAceite = $aceite->inscricao?->periodo?->data_inicio_aceite;

        if (
            $inicioAceite === null
            || now()->lessThan($inicioAceite)
            || $aceite->prazo_aceite_em === null
            || now()->greaterThan($aceite->prazo_aceite_em)
        ) {
            return false;
        }

        if (! $this->temEmail($aceite->inscricao)) {
            $aceite->notificacao_status = AceiteNotificacaoStatus::NaoEnviada;
            $aceite->save();

            return false;
        }

        if (
            ! $forcar
            && in_array($aceite->notificacao_status, [
                AceiteNotificacaoStatus::Enviada,
                AceiteNotificacaoStatus::Agendada,
            ], true)
        ) {
            return false;
        }

        $aceite->fill([
            'notificacao_status' => AceiteNotificacaoStatus::Agendada,
            'notificacao_agendada_em' => now(),
            'notificacao_erro' => null,
        ])->save();

        EnviarConviteAceiteJob::dispatch($aceite->id)->afterCommit();

        return true;
    }

    private function prazoAceiteDoPeriodo(?Periodo $periodo): Carbon
    {
        if (
            $periodo === null
            || $periodo->data_inicio_aceite === null
            || $periodo->data_fim_aceite === null
        ) {
            throw new RuntimeException('Defina as datas de início e fim de aceite do período antes de criar convites.');
        }

        if ($periodo->data_fim_aceite->isPast()) {
            throw new RuntimeException('A data final de aceite do período já expirou.');
        }

        return Carbon::instance($periodo->data_fim_aceite);
    }

    private function normalizarPrazo(CarbonInterface $prazo): Carbon
    {
        return Carbon::instance($prazo)
            ->setTimezone(Periodo::BRASILIA_TIMEZONE)
            ->endOfDay();
    }

    private function configInt(string $chave, int $padrao): int
    {
        $valor = config($chave, $padrao);

        return is_numeric($valor) ? (int) $valor : $padrao;
    }

    private function temEmail(?Inscricao $inscricao): bool
    {
        return $inscricao !== null && filled($inscricao->email);
    }
}
