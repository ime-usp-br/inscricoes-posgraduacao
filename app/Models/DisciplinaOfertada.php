<?php

namespace App\Models;

use App\Enums\OrigemAtribuicaoDocente;
use App\Enums\SituacaoAtribuicaoDocente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisciplinaOfertada extends Model
{
    /** @use HasFactory<\Database\Factories\DisciplinaOfertadaFactory> */
    use HasFactory;

    protected $table = 'disciplinas_ofertadas';

    protected $fillable = [
        'periodo_id',
        'departamento',
        'codigo',
        'nome',
        'professor_nome',
        'professor_email',
        'professor_codpes',
        'professor_atribuicao_origem',
        'ministrantes_replicado',
        'docentes_sincronizados_em',
    ];

    protected $casts = [
        'professor_codpes' => 'integer',
        'professor_atribuicao_origem' => OrigemAtribuicaoDocente::class,
        'ministrantes_replicado' => 'array',
        'docentes_sincronizados_em' => 'datetime',
    ];

    protected $appends = [
        'codigo_completo',
    ];

    public function getCodigoCompletoAttribute(): string
    {
        return strtoupper($this->departamento).str_pad((string) $this->codigo, 4, '0', STR_PAD_LEFT);
    }

    public static function normalizarEmail(?string $email): ?string
    {
        $normalizado = strtolower(trim((string) $email));

        return $normalizado === '' ? null : $normalizado;
    }

    /**
     * Define o professor responsável pelo codpes quando disponível nos dois vínculos,
     * mantendo o e-mail normalizado como fallback para cadastros anteriores.
     */
    public function professorResponsavelPor(User $user): bool
    {
        if ($this->professor_codpes !== null && $user->codpes !== null) {
            return (int) $this->professor_codpes === (int) $user->codpes;
        }

        $esperado = self::normalizarEmail($this->professor_email);

        return $esperado !== null && $esperado === self::normalizarEmail($user->email);
    }

    /**
     * Aceita o vínculo por codpes ou por e-mail normalizado, preservando o acesso legado.
     *
     * @param  Builder<DisciplinaOfertada>  $query
     * @return Builder<DisciplinaOfertada>
     */
    public function scopeResponsavelPor(Builder $query, User $user): Builder
    {
        $email = self::normalizarEmail($user->email);
        $codpes = $user->codpes === null ? null : (int) $user->codpes;

        return $query->where(function (Builder $query) use ($codpes, $email): void {
            $query->whereRaw('1 = 0');

            if ($codpes !== null) {
                $query->orWhere('professor_codpes', $codpes);
            }

            if ($email !== null) {
                $query->orWhereRaw('LOWER(TRIM(professor_email)) = ?', [$email]);
            }
        });
    }

    public function situacaoAtribuicaoDocente(): SituacaoAtribuicaoDocente
    {
        if ($this->professor_codpes !== null && self::normalizarEmail($this->professor_email) === null) {
            return SituacaoAtribuicaoDocente::EmailPendente;
        }

        if ($this->professor_atribuicao_origem === OrigemAtribuicaoDocente::Manual) {
            return SituacaoAtribuicaoDocente::Manual;
        }

        if ($this->professor_atribuicao_origem === OrigemAtribuicaoDocente::Replicado) {
            return SituacaoAtribuicaoDocente::Replicado;
        }

        if ($this->professor_email !== null) {
            return SituacaoAtribuicaoDocente::Manual;
        }

        $ministrantes = $this->ministrantes_replicado;

        if ($ministrantes === null) {
            return SituacaoAtribuicaoDocente::NaoSincronizado;
        }

        if (count($ministrantes) > 1) {
            return SituacaoAtribuicaoDocente::MultiplosMinistrantes;
        }

        if ($ministrantes === []) {
            return SituacaoAtribuicaoDocente::SemMinistrantes;
        }

        return SituacaoAtribuicaoDocente::EmailPendente;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function candidatosReplicado(): array
    {
        $ministrantes = $this->ministrantes_replicado;

        if (! is_array($ministrantes)) {
            return [];
        }

        /** @var list<array<string, mixed>> $candidatos */
        $candidatos = array_values(array_filter(
            $ministrantes,
            fn (mixed $candidato): bool => is_array($candidato)
                && is_numeric($candidato['codpes'] ?? null)
                && is_string($candidato['nome'] ?? null),
        ));

        return $candidatos;
    }

    /**
     * @phpstan-return BelongsTo<Periodo, $this>
     */
    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class);
    }
}
