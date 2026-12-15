<?php

namespace App\Models;

use App\Enums\PeriodoTipo;
use Carbon\Carbon;
use Carbon\Month;
use Carbon\WeekDay;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Periodo extends Model
{
    /** @use HasFactory<\Database\Factories\PeriodoFactory> */
    use HasFactory;

    public const BRASILIA_TIMEZONE = 'America/Sao_Paulo';

    protected $fillable = [
        'ano',
        'semestre',
        'tipo',
        'nome',
        'data_inicio_inscricao',
        'data_fim_inscricao',
        'data_fim_aceite',
    ];

    protected $casts = [
        'tipo' => PeriodoTipo::class,
        'data_inicio_inscricao' => 'datetime',
        'data_fim_inscricao' => 'datetime',
        'data_fim_aceite' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Periodo $periodo): void {
            if ($periodo->data_fim_aceite === null && $periodo->data_inicio_inscricao !== null) {
                $periodo->data_fim_aceite = $periodo->data_inicio_inscricao
                    ->copy()
                    ->setTimezone(self::BRASILIA_TIMEZONE)
                    ->addMonthNoOverflow()
                    ->endOfDay();
            }
        });
    }

    public function getStatusAttribute(mixed $value): string
    {
        return $this->inscricoesAbertas() ? 'aberto' : 'fechado';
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
        if ($this->data_inicio_inscricao === null || $this->data_fim_inscricao === null) {
            return false;
        }

        $agora = ($momento ?? now(self::BRASILIA_TIMEZONE))->copy()->setTimezone(self::BRASILIA_TIMEZONE);
        $inicio = $this->data_inicio_inscricao->copy()->setTimezone(self::BRASILIA_TIMEZONE);
        $fim = $this->data_fim_inscricao->copy()->setTimezone(self::BRASILIA_TIMEZONE);

        return $inicio->lte($agora) && $fim->gte($agora);
    }

    /**
     * @param  Builder<Periodo>  $query
     * @return Builder<Periodo>
     */
    public function scopeAbertos(Builder $query, ?Carbon $momento = null): Builder
    {
        $agora = ($momento ?? now(self::BRASILIA_TIMEZONE))->copy()->setTimezone(self::BRASILIA_TIMEZONE);

        return $query
            ->where('data_inicio_inscricao', '<=', $agora)
            ->where('data_fim_inscricao', '>=', $agora);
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
