<?php

namespace App\Models;

use App\Enums\AceiteDisciplinaDecisao;
use App\Enums\AceiteInscricaoStatus;
use App\Enums\AceiteNotificacaoStatus;
use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Notifications\Notifiable;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class AceiteInscricao extends Model implements Auditable
{
    /** @use HasFactory<\Database\Factories\AceiteInscricaoFactory> */
    use AuditableTrait, HasFactory, Notifiable;

    public const MAX_DISCIPLINAS_ACEITAS = 2;

    protected $table = 'aceites_inscricoes';

    protected $fillable = [
        'inscricao_id',
        'periodo_id',
        'status',
        'prazo_aceite_em',
        'notificacao_status',
        'notificacao_agendada_em',
        'notificacao_enviada_em',
        'notificacao_falhou_em',
        'notificacao_erro',
        'notificacao_tentativas',
        'lembrete_status',
        'lembrete_agendado_em',
        'lembrete_enviado_em',
        'lembrete_falhou_em',
        'lembrete_erro',
        'lembrete_tentativas',
        'respondido_em',
        'ip_origem',
        'user_agent',
        'cancelado_em',
        'motivo_cancelamento',
    ];

    protected $casts = [
        'status' => AceiteInscricaoStatus::class,
        'notificacao_status' => AceiteNotificacaoStatus::class,
        'lembrete_status' => AceiteNotificacaoStatus::class,
        'prazo_aceite_em' => 'datetime',
        'notificacao_agendada_em' => 'datetime',
        'notificacao_enviada_em' => 'datetime',
        'notificacao_falhou_em' => 'datetime',
        'notificacao_tentativas' => 'integer',
        'lembrete_agendado_em' => 'datetime',
        'lembrete_enviado_em' => 'datetime',
        'lembrete_falhou_em' => 'datetime',
        'lembrete_tentativas' => 'integer',
        'respondido_em' => 'datetime',
        'cancelado_em' => 'datetime',
    ];

    /**
     * @phpstan-return BelongsTo<Inscricao, $this>
     */
    public function inscricao(): BelongsTo
    {
        return $this->belongsTo(Inscricao::class);
    }

    /**
     * @phpstan-return BelongsTo<Periodo, $this>
     */
    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class);
    }

    /**
     * @phpstan-return HasMany<AceiteDisciplina, $this>
     */
    public function disciplinas(): HasMany
    {
        return $this->hasMany(AceiteDisciplina::class);
    }

    public function routeNotificationForMail(object $notification): ?string
    {
        return $this->inscricao?->email;
    }

    public function aceiteIniciado(): bool
    {
        $inicio = $this->periodo?->data_inicio_aceite;

        return $inicio === null || now()->greaterThanOrEqualTo($inicio);
    }

    public function podeResponder(): bool
    {
        return in_array($this->status, [
            AceiteInscricaoStatus::Pendente,
            AceiteInscricaoStatus::Respondido,
        ], true)
            && $this->aceiteIniciado()
            && $this->prazo_aceite_em !== null
            && now()->lessThanOrEqualTo($this->prazo_aceite_em);
    }

    public function estaExpirado(): bool
    {
        return $this->status === AceiteInscricaoStatus::Expirado
            || ($this->prazo_aceite_em !== null && now()->greaterThan($this->prazo_aceite_em));
    }

    public function decisaoNoSlot(string $slot): ?AceiteDisciplinaDecisao
    {
        return $this->disciplinas
            ->firstWhere('slot', $slot)
            ?->decisao;
    }

    public function aceitouAlguma(): bool
    {
        return $this->quantidadeAceita() > 0;
    }

    public function quantidadeAceita(): int
    {
        return $this->disciplinas
            ->filter(fn (AceiteDisciplina $disciplina): bool => $disciplina->decisao === AceiteDisciplinaDecisao::Aceita)
            ->count();
    }

    /**
     * Disciplinas ofertadas que ainda não possuem decisão salva ou cuja decisão foi revogada.
     *
     * @return list<array{slot: string, disciplina: DisciplinaOfertada, aprovacao: string, justificativa: ?string}>
     */
    public function disciplinasPendentesDeDecisao(): array
    {
        $inscricao = $this->inscricao;

        if ($inscricao === null) {
            return [];
        }

        $decisoes = $this->disciplinas->keyBy('slot');

        return array_values(array_filter(
            $inscricao->disciplinasElegiveisParaAceite(),
            function (array $item) use ($decisoes): bool {
                $decisao = $decisoes->get($item['slot']);

                return $decisao === null || $decisao->decisao === AceiteDisciplinaDecisao::Revogada;
            }
        ));
    }

    public function possuiAceiteRevogado(): bool
    {
        return $this->disciplinas
            ->contains(fn (AceiteDisciplina $disciplina): bool => $disciplina->decisao === AceiteDisciplinaDecisao::Revogada);
    }

    public function possuiPendenciasDeAceite(): bool
    {
        return $this->status === AceiteInscricaoStatus::Pendente
            || $this->disciplinasPendentesDeDecisao() !== []
            || $this->possuiAceiteRevogado();
    }

    public function precisaLembrete(): bool
    {
        if (in_array($this->status, [AceiteInscricaoStatus::Expirado, AceiteInscricaoStatus::Cancelado], true)) {
            return false;
        }

        return $this->possuiPendenciasDeAceite();
    }

    /**
     * @return array{ofertadas: int, aceitas: int, recusadas: int, pendentes: int, revogadas: int}
     */
    public function resumo(): array
    {
        $inscricao = $this->inscricao;
        $ofertadas = $inscricao?->disciplinasElegiveisParaAceite() ?? [];
        $decisoes = $this->disciplinas->keyBy('slot');

        $aceitas = 0;
        $recusadas = 0;
        $pendentes = 0;

        foreach ($ofertadas as $item) {
            $decisao = $decisoes->get($item['slot'])?->decisao;

            match ($decisao) {
                AceiteDisciplinaDecisao::Aceita => $aceitas++,
                AceiteDisciplinaDecisao::Recusada => $recusadas++,
                default => $pendentes++,
            };
        }

        $revogadas = $this->disciplinas
            ->filter(fn (AceiteDisciplina $disciplina): bool => $disciplina->decisao === AceiteDisciplinaDecisao::Revogada)
            ->count();

        return [
            'ofertadas' => count($ofertadas),
            'aceitas' => $aceitas,
            'recusadas' => $recusadas,
            'pendentes' => $pendentes,
            'revogadas' => $revogadas,
        ];
    }

    /**
     * @param  Builder<AceiteInscricao>  $query
     * @return Builder<AceiteInscricao>
     */
    public function scopeDoPeriodo(Builder $query, int $periodoId): Builder
    {
        return $query->where('periodo_id', $periodoId);
    }

    /**
     * @param  Builder<AceiteInscricao>  $query
     * @return Builder<AceiteInscricao>
     */
    public function scopePendentes(Builder $query): Builder
    {
        return $query->where('status', AceiteInscricaoStatus::Pendente);
    }

    /**
     * @param  Builder<AceiteInscricao>  $query
     * @return Builder<AceiteInscricao>
     */
    public function scopeRespondidos(Builder $query): Builder
    {
        return $query->where('status', AceiteInscricaoStatus::Respondido);
    }

    /**
     * @param  Builder<AceiteInscricao>  $query
     * @return Builder<AceiteInscricao>
     */
    public function scopeExpirados(Builder $query): Builder
    {
        return $query->where('status', AceiteInscricaoStatus::Expirado);
    }

    /**
     * Aceites pendentes, com decisão revogada ou com disciplina aprovada sem decisão salva.
     *
     * @param  Builder<AceiteInscricao>  $query
     * @return Builder<AceiteInscricao>
     */
    public function scopeComPendenciasDeAceite(Builder $query): Builder
    {
        $slots = [
            ['disciplina_obrigatoria_id', 'aprovacao_obrigatoria_secretaria', 'aprovacao_obrigatoria_professor', 'obrigatoria'],
            ['disciplina_opcional_1_id', 'aprovacao_opcional_1_secretaria', 'aprovacao_opcional_1_professor', 'opcional_1'],
            ['disciplina_opcional_2_id', 'aprovacao_opcional_2_secretaria', 'aprovacao_opcional_2_professor', 'opcional_2'],
        ];

        return $query->where(function (Builder $q) use ($slots): void {
            $q->where('status', AceiteInscricaoStatus::Pendente->value)
                ->orWhereHas('disciplinas', fn (Builder $decisoes) => $decisoes->where('decisao', AceiteDisciplinaDecisao::Revogada->value))
                ->orWhere(function (Builder $semDecisao) use ($slots): void {
                    $semDecisao->whereHas('inscricao', function (Builder $inscricao) use ($slots): void {
                        $inscricao->where(function (Builder $slotsQuery) use ($slots): void {
                            foreach ($slots as [$campoDisciplina, $campoSecretaria, $campoProfessor, $slot]) {
                                $slotsQuery->orWhere(function (Builder $slotQuery) use ($campoDisciplina, $campoSecretaria, $campoProfessor, $slot): void {
                                    $slotQuery->whereNotNull($campoDisciplina)
                                        ->where($campoSecretaria, AprovacaoSecretariaDisciplina::Aprovado->value)
                                        ->where($campoProfessor, AprovacaoProfessorDisciplina::Aprovado->value)
                                        ->whereNotExists(function (QueryBuilder $sub) use ($slot): void {
                                            $sub->selectRaw('1')
                                                ->from('aceite_disciplinas')
                                                ->whereColumn('aceite_disciplinas.aceite_inscricao_id', 'aceites_inscricoes.id')
                                                ->where('aceite_disciplinas.slot', $slot);
                                        });
                                });
                            }
                        });
                    });
                });
        });
    }
}
