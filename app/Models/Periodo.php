<?php

namespace App\Models;

use App\Enums\PeriodoStatus;
use App\Enums\PeriodoTipo;
use Carbon\Carbon;
use Carbon\Month;
use Carbon\WeekDay;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Periodo extends Model implements Auditable
{
    /** @use HasFactory<\Database\Factories\PeriodoFactory> */
    use AuditableTrait, HasFactory;

    public const BRASILIA_TIMEZONE = 'America/Sao_Paulo';

    protected $fillable = [
        'ano',
        'semestre',
        'tipo',
        'nome',
        'data_inicio_inscricao',
        'data_fim_inscricao',
        'data_inicio_analise_secretaria',
        'data_fim_analise_secretaria',
        'data_inicio_analise_professor',
        'data_fim_analise_professor',
        'data_inicio_aceite',
        'data_fim_aceite',
    ];

    protected $casts = [
        'tipo' => PeriodoTipo::class,
        'data_inicio_inscricao' => 'datetime',
        'data_fim_inscricao' => 'datetime',
        'data_inicio_analise_secretaria' => 'datetime',
        'data_fim_analise_secretaria' => 'datetime',
        'data_inicio_analise_professor' => 'datetime',
        'data_fim_analise_professor' => 'datetime',
        'data_inicio_aceite' => 'datetime',
        'data_fim_aceite' => 'datetime',
    ];

    public function getStatusAttribute(mixed $value): PeriodoStatus
    {
        return $this->statusAtual();
    }

    public function statusAtual(?Carbon $momento = null): PeriodoStatus
    {
        if ($this->aceitesAbertos($momento)) {
            return PeriodoStatus::Aceite;
        }

        if ($this->analiseSecretariaAberta($momento) || $this->analiseProfessorAberta($momento)) {
            return PeriodoStatus::Analise;
        }

        if ($this->inscricoesAbertas($momento)) {
            return PeriodoStatus::Inscricoes;
        }

        return PeriodoStatus::Fechado;
    }

    public function nomeExibicao(): string
    {
        $base = $this->ano.'/'.$this->semestre;
        $tipo = $this->tipo ?? PeriodoTipo::Regular;

        if ($tipo === PeriodoTipo::Regular && blank($this->nome)) {
            return $base;
        }

        $descricao = filled($this->nome) ? $this->nome : $tipo->label();

        return $base.' — '.$descricao;
    }

    public function setDataInicioInscricaoAttribute(DateTimeInterface|Month|WeekDay|string|int|float|null $value): void
    {
        $this->attributes['data_inicio_inscricao'] = $this->normalizarLimiteInscricao($value, false);
    }

    public function setDataFimInscricaoAttribute(DateTimeInterface|Month|WeekDay|string|int|float|null $value): void
    {
        $this->attributes['data_fim_inscricao'] = $this->normalizarLimiteInscricao($value, true);
    }

    public function setDataInicioAnaliseSecretariaAttribute(DateTimeInterface|Month|WeekDay|string|int|float|null $value): void
    {
        $this->attributes['data_inicio_analise_secretaria'] = $this->normalizarLimiteInscricao($value, false);
    }

    public function setDataFimAnaliseSecretariaAttribute(DateTimeInterface|Month|WeekDay|string|int|float|null $value): void
    {
        $this->attributes['data_fim_analise_secretaria'] = $this->normalizarLimiteInscricao($value, true);
    }

    public function setDataInicioAnaliseProfessorAttribute(DateTimeInterface|Month|WeekDay|string|int|float|null $value): void
    {
        $this->attributes['data_inicio_analise_professor'] = $this->normalizarLimiteInscricao($value, false);
    }

    public function setDataFimAnaliseProfessorAttribute(DateTimeInterface|Month|WeekDay|string|int|float|null $value): void
    {
        $this->attributes['data_fim_analise_professor'] = $this->normalizarLimiteInscricao($value, true);
    }

    public function setDataInicioAceiteAttribute(DateTimeInterface|Month|WeekDay|string|int|float|null $value): void
    {
        $this->attributes['data_inicio_aceite'] = $this->normalizarLimiteInscricao($value, false);
    }

    public function setDataFimAceiteAttribute(DateTimeInterface|Month|WeekDay|string|int|float|null $value): void
    {
        $this->attributes['data_fim_aceite'] = $this->normalizarLimiteInscricao($value, true);
    }

    /**
     * @phpstan-return HasMany<DisciplinaOfertada, $this>
     */
    public function disciplinasOfertadas(): HasMany
    {
        return $this->hasMany(DisciplinaOfertada::class);
    }

    public function inscricoesAbertas(?Carbon $momento = null): bool
    {
        return $this->janelaAberta(
            $this->data_inicio_inscricao,
            $this->data_fim_inscricao,
            $momento,
        );
    }

    public function analiseSecretariaAberta(?Carbon $momento = null): bool
    {
        return $this->janelaAberta(
            $this->data_inicio_analise_secretaria,
            $this->data_fim_analise_secretaria,
            $momento,
        );
    }

    public function analiseProfessorAberta(?Carbon $momento = null): bool
    {
        return $this->janelaAberta(
            $this->data_inicio_analise_professor,
            $this->data_fim_analise_professor,
            $momento,
        );
    }

    public function aceitesAbertos(?Carbon $momento = null): bool
    {
        return $this->janelaAberta(
            $this->data_inicio_aceite,
            $this->data_fim_aceite,
            $momento,
        );
    }

    /**
     * @param  Builder<Periodo>  $query
     * @return Builder<Periodo>
     */
    public function scopeAbertos(Builder $query, ?Carbon $momento = null): Builder
    {
        return $this->scopeComJanelaAberta($query, 'data_inicio_inscricao', 'data_fim_inscricao', $momento);
    }

    /**
     * @param  Builder<Periodo>  $query
     * @return Builder<Periodo>
     */
    public function scopeAnaliseSecretariaAberta(Builder $query, ?Carbon $momento = null): Builder
    {
        return $this->scopeComJanelaAberta(
            $query,
            'data_inicio_analise_secretaria',
            'data_fim_analise_secretaria',
            $momento,
        );
    }

    /**
     * @param  Builder<Periodo>  $query
     * @return Builder<Periodo>
     */
    public function scopeAnaliseProfessorAberta(Builder $query, ?Carbon $momento = null): Builder
    {
        return $this->scopeComJanelaAberta(
            $query,
            'data_inicio_analise_professor',
            'data_fim_analise_professor',
            $momento,
        );
    }

    /**
     * @param  Builder<Periodo>  $query
     * @return Builder<Periodo>
     */
    public function scopeAceitesAbertos(Builder $query, ?Carbon $momento = null): Builder
    {
        return $this->scopeComJanelaAberta($query, 'data_inicio_aceite', 'data_fim_aceite', $momento);
    }

    /**
     * @param  Builder<Periodo>  $query
     * @return Builder<Periodo>
     */
    public function scopeEmAndamento(Builder $query, ?Carbon $momento = null): Builder
    {
        $agora = $this->agoraBrasilia($momento);

        return $query->where(function (Builder $query) use ($agora): void {
            foreach ([
                ['data_inicio_inscricao', 'data_fim_inscricao'],
                ['data_inicio_analise_secretaria', 'data_fim_analise_secretaria'],
                ['data_inicio_analise_professor', 'data_fim_analise_professor'],
                ['data_inicio_aceite', 'data_fim_aceite'],
            ] as [$inicio, $fim]) {
                $query->orWhere(function (Builder $janela) use ($inicio, $fim, $agora): void {
                    $janela->where($inicio, '<=', $agora)->where($fim, '>=', $agora);
                });
            }
        });
    }

    public static function ativoParaInscricoes(): ?self
    {
        return static::query()
            ->abertos()
            ->orderByDesc('ano')
            ->orderByDesc('semestre')
            ->orderByDesc('data_inicio_inscricao')
            ->orderByDesc('id')
            ->first();
    }

    public static function ativoParaAnaliseSecretaria(): ?self
    {
        return static::query()
            ->analiseSecretariaAberta()
            ->orderByDesc('ano')
            ->orderByDesc('semestre')
            ->orderByDesc('data_inicio_analise_secretaria')
            ->orderByDesc('id')
            ->first();
    }

    public static function ativoParaAnaliseProfessor(): ?self
    {
        return static::query()
            ->analiseProfessorAberta()
            ->orderByDesc('ano')
            ->orderByDesc('semestre')
            ->orderByDesc('data_inicio_analise_professor')
            ->orderByDesc('id')
            ->first();
    }

    public static function ativoParaAceites(): ?self
    {
        return static::query()
            ->aceitesAbertos()
            ->orderByDesc('ano')
            ->orderByDesc('semestre')
            ->orderByDesc('data_inicio_aceite')
            ->orderByDesc('id')
            ->first();
    }

    public static function emAndamento(): ?self
    {
        return static::query()
            ->emAndamento()
            ->orderByDesc('ano')
            ->orderByDesc('semestre')
            ->orderByDesc('data_inicio_inscricao')
            ->orderByDesc('id')
            ->first();
    }

    private function janelaAberta(?Carbon $inicio, ?Carbon $fim, ?Carbon $momento = null): bool
    {
        if ($inicio === null || $fim === null) {
            return false;
        }

        $agora = $this->agoraBrasilia($momento);

        return $inicio->copy()->setTimezone(self::BRASILIA_TIMEZONE)->lte($agora)
            && $fim->copy()->setTimezone(self::BRASILIA_TIMEZONE)->gte($agora);
    }

    private function agoraBrasilia(?Carbon $momento = null): Carbon
    {
        return ($momento ?? now(self::BRASILIA_TIMEZONE))
            ->copy()
            ->setTimezone(self::BRASILIA_TIMEZONE);
    }

    /**
     * @param  Builder<Periodo>  $query
     * @return Builder<Periodo>
     */
    private function scopeComJanelaAberta(
        Builder $query,
        string $inicio,
        string $fim,
        ?Carbon $momento = null,
    ): Builder {
        $agora = $this->agoraBrasilia($momento);

        return $query
            ->where($inicio, '<=', $agora)
            ->where($fim, '>=', $agora);
    }

    private function normalizarLimiteInscricao(DateTimeInterface|Month|WeekDay|string|int|float|null $value, bool $fimDoDia): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $data = $value instanceof Carbon
            ? $value->copy()->setTimezone(self::BRASILIA_TIMEZONE)
            : Carbon::parse($value, self::BRASILIA_TIMEZONE);

        $data = $fimDoDia ? $data->endOfDay() : $data->startOfDay();

        return $data->toDateTimeString();
    }
}
