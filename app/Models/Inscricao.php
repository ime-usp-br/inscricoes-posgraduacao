<?php

namespace App\Models;

use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\InscricaoStatus;
use App\Enums\PagamentoDisciplinaStatus;
use App\Enums\PerfilCandidato;
use App\Enums\ResumoAprovacaoInscricao;
use App\Enums\ResumoPagamentoInscricao;
use App\Enums\SolicitacaoIsencaoStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Notifications\Notifiable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use RuntimeException;

class Inscricao extends Model implements Auditable
{
    /** @var list<string> */
    public const DEPARTAMENTOS_COM_PAGAMENTO = ['MAC', 'MAE'];

    public const GRUPO_DISCIPLINAS_SEM_TAXA = 'sem_taxa';

    public const GRUPO_DISCIPLINAS_COM_TAXA = 'com_taxa';

    /** @var list<string> */
    public const SLOTS_DISCIPLINA = ['obrigatoria', 'opcional_1', 'opcional_2'];

    /** @use HasFactory<\Database\Factories\InscricaoFactory> */
    use AuditableTrait, HasFactory, Notifiable;

    /**
     * Atributos excluídos da auditoria para evitar duplicação de dados
     * pessoais sensíveis e payloads técnicos volumosos.
     *
     * @var list<string>
     */
    protected $auditExclude = [
        'dados_etapa_2',
        'pix_qr_code',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Inscricao $inscricao): void {
            Storage::disk('local')->deleteDirectory('inscricoes/'.$inscricao->id);
        });
    }

    protected $fillable = [
        'periodo_id',
        'nome_completo',
        'email',
        'aluno_usp',
        'perfil',
        'numero_usp',
        'dados_etapa_2',
        'etapa_concluida',
        'concluido_em',
        'disciplina_obrigatoria_id',
        'justificativa_disciplina_obrigatoria',
        'disciplina_opcional_1_id',
        'justificativa_disciplina_opcional_1',
        'disciplina_opcional_2_id',
        'justificativa_disciplina_opcional_2',
        'status',
        'aprovacao_obrigatoria_secretaria',
        'aprovacao_opcional_1_secretaria',
        'aprovacao_opcional_2_secretaria',
        'aprovacao_obrigatoria_professor',
        'aprovacao_opcional_1_professor',
        'aprovacao_opcional_2_professor',
        'justificativa_reprovacao_secretaria',
        'pagamentos_disciplinas',
        'pix_idfpix',
        'pix_status',
        'pix_valor',
        'pix_quantidade_disciplinas',
        'pix_qr_code',
        'pix_gerado_em',
        'pix_pago_em',
    ];

    protected $casts = [
        'aluno_usp' => 'boolean',
        'perfil' => PerfilCandidato::class,
        'dados_etapa_2' => 'array',
        'pagamentos_disciplinas' => 'array',
        'pix_valor' => 'decimal:2',
        'pix_gerado_em' => 'datetime',
        'pix_pago_em' => 'datetime',
        'concluido_em' => 'datetime',
        'status' => InscricaoStatus::class,
        'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::class,
        'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::class,
        'aprovacao_opcional_2_secretaria' => AprovacaoSecretariaDisciplina::class,
        'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::class,
        'aprovacao_opcional_1_professor' => AprovacaoProfessorDisciplina::class,
        'aprovacao_opcional_2_professor' => AprovacaoProfessorDisciplina::class,
    ];

    /**
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeComDisciplinaAprovadaPelaSecretaria(Builder $query): Builder
    {
        $slots = [
            ['disciplina_obrigatoria_id', 'aprovacao_obrigatoria_secretaria'],
            ['disciplina_opcional_1_id', 'aprovacao_opcional_1_secretaria'],
            ['disciplina_opcional_2_id', 'aprovacao_opcional_2_secretaria'],
        ];

        return $query->where(function (Builder $q) use ($slots): void {
            foreach ($slots as [$campoDisciplina, $campoAprovacao]) {
                $q->orWhere(function (Builder $slot) use ($campoDisciplina, $campoAprovacao): void {
                    $slot->whereNotNull($campoDisciplina)
                        ->where($campoAprovacao, AprovacaoSecretariaDisciplina::Aprovado);
                });
            }
        });
    }

    /**
     * Ao menos uma disciplina elegível e aprovada pelo professor.
     *
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeComDisciplinaAprovadaPeloProfessor(Builder $query): Builder
    {
        $slots = [
            ['disciplina_obrigatoria_id', 'aprovacao_obrigatoria_secretaria', 'aprovacao_obrigatoria_professor'],
            ['disciplina_opcional_1_id', 'aprovacao_opcional_1_secretaria', 'aprovacao_opcional_1_professor'],
            ['disciplina_opcional_2_id', 'aprovacao_opcional_2_secretaria', 'aprovacao_opcional_2_professor'],
        ];

        return $query->where(function (Builder $q) use ($slots): void {
            foreach ($slots as [$campoDisciplina, $campoSecretaria, $campoProfessor]) {
                $q->orWhere(function (Builder $slot) use ($campoDisciplina, $campoSecretaria, $campoProfessor): void {
                    $slot->whereNotNull($campoDisciplina)
                        ->where($campoSecretaria, AprovacaoSecretariaDisciplina::Aprovado)
                        ->where($campoProfessor, AprovacaoProfessorDisciplina::Aprovado);
                });
            }
        });
    }

    /**
     * @return list<array{slot: string, disciplina: DisciplinaOfertada, aprovacao: string, justificativa: ?string}>
     */
    public function disciplinasParaAprovacaoSecretaria(): array
    {
        $slots = [
            'obrigatoria' => [
                'disciplina' => $this->disciplinaObrigatoria,
                'aprovacao' => 'aprovacao_obrigatoria_secretaria',
                'justificativa' => $this->justificativa_disciplina_obrigatoria,
            ],
            'opcional_1' => [
                'disciplina' => $this->disciplinaOpcional1,
                'aprovacao' => 'aprovacao_opcional_1_secretaria',
                'justificativa' => $this->justificativa_disciplina_opcional_1,
            ],
            'opcional_2' => [
                'disciplina' => $this->disciplinaOpcional2,
                'aprovacao' => 'aprovacao_opcional_2_secretaria',
                'justificativa' => $this->justificativa_disciplina_opcional_2,
            ],
        ];

        $result = [];
        foreach ($slots as $slot => $config) {
            if ($config['disciplina'] === null) {
                continue;
            }

            $result[] = [
                'slot' => $slot,
                'disciplina' => $config['disciplina'],
                'aprovacao' => $config['aprovacao'],
                'justificativa' => $config['justificativa'],
            ];
        }

        return $result;
    }

    /**
     * @return list<array{slot: string, disciplina: DisciplinaOfertada, aprovacao: string, justificativa: ?string}>
     */
    public function disciplinasParaAprovacaoSecretariaNoGrupo(string $grupo): array
    {
        if (! in_array($grupo, [self::GRUPO_DISCIPLINAS_SEM_TAXA, self::GRUPO_DISCIPLINAS_COM_TAXA], true)) {
            return [];
        }

        $comTaxa = $grupo === self::GRUPO_DISCIPLINAS_COM_TAXA;

        return array_values(array_filter(
            $this->disciplinasParaAprovacaoSecretaria(),
            fn (array $item): bool => $this->requerPagamentoNoSlot($item['slot']) === $comTaxa
        ));
    }

    public function aprovacaoSecretariaParaSlot(string $slot): ?AprovacaoSecretariaDisciplina
    {
        return match ($slot) {
            'obrigatoria' => $this->aprovacao_obrigatoria_secretaria,
            'opcional_1' => $this->aprovacao_opcional_1_secretaria,
            'opcional_2' => $this->aprovacao_opcional_2_secretaria,
            default => null,
        };
    }

    public function marcarDisciplinaAprovadaPelaSecretaria(string $slot): void
    {
        $this->marcarDisciplinaSecretaria($slot, AprovacaoSecretariaDisciplina::Aprovado);
    }

    public function marcarDisciplinaReprovadaPelaSecretaria(string $slot, ?string $justificativa = null): void
    {
        $this->marcarDisciplinaSecretaria($slot, AprovacaoSecretariaDisciplina::Reprovado, $justificativa);
    }

    public function podeAprovarEmBlocoSecretaria(): bool
    {
        if ($this->etapa_concluida < 3) {
            return false;
        }

        foreach ($this->disciplinasParaAprovacaoSecretaria() as $item) {
            if (
                $this->aprovacaoSecretariaParaSlot($item['slot']) !== AprovacaoSecretariaDisciplina::Aprovado
                && ! $this->pagamentoEmAbertoNoSlot($item['slot'])
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Aprova todas as disciplinas liberadas que ainda não estão aprovadas pela secretaria.
     * Disciplinas com pagamento ou isenção em aberto permanecem inalteradas.
     */
    public function aprovarTodasDisciplinasPelaSecretaria(): int
    {
        return $this->aprovarDisciplinasLiberadasPelaSecretaria(
            $this->disciplinasParaAprovacaoSecretaria()
        );
    }

    /**
     * Aprova um bloco inteiro somente quando todas as suas disciplinas estão liberadas.
     */
    public function aprovarDisciplinasPelaSecretariaNoGrupo(string $grupo): int
    {
        $disciplinas = $this->disciplinasParaAprovacaoSecretariaNoGrupo($grupo);

        if ($disciplinas === [] || $this->temPagamentoEmAbertoNoGrupo($grupo)) {
            return 0;
        }

        return $this->aprovarDisciplinasLiberadasPelaSecretaria($disciplinas);
    }

    /**
     * @param  list<array{slot: string, disciplina: DisciplinaOfertada, aprovacao: string, justificativa: ?string}>  $disciplinas
     */
    private function aprovarDisciplinasLiberadasPelaSecretaria(array $disciplinas): int
    {
        $aprovadas = 0;

        foreach ($disciplinas as $item) {
            $field = match ($item['slot']) {
                'obrigatoria' => 'aprovacao_obrigatoria_secretaria',
                'opcional_1' => 'aprovacao_opcional_1_secretaria',
                'opcional_2' => 'aprovacao_opcional_2_secretaria',
                default => null,
            };

            if (
                $field === null
                || $this->{$field} === AprovacaoSecretariaDisciplina::Aprovado
                || $this->pagamentoEmAbertoNoSlot($item['slot'])
            ) {
                continue;
            }

            $this->{$field} = AprovacaoSecretariaDisciplina::Aprovado;
            $aprovadas++;
        }

        if ($aprovadas > 0) {
            $this->justificativa_reprovacao_secretaria = null;
            $this->sincronizarStatusSecretaria();
            $this->save();
        }

        return $aprovadas;
    }

    /**
     * Aprova a inscrição do aluno como um todo: todas as disciplinas marcadas
     * como aprovadas pela secretaria.
     */
    public function aprovarPelaSecretaria(): void
    {
        $this->garantirPagamentoQuitadoParaAprovacao();

        foreach ($this->disciplinasParaAprovacaoSecretaria() as $item) {
            match ($item['slot']) {
                'obrigatoria' => ($this->aprovacao_obrigatoria_secretaria = AprovacaoSecretariaDisciplina::Aprovado),
                'opcional_1' => ($this->aprovacao_opcional_1_secretaria = AprovacaoSecretariaDisciplina::Aprovado),
                'opcional_2' => ($this->aprovacao_opcional_2_secretaria = AprovacaoSecretariaDisciplina::Aprovado),
                default => null,
            };
        }

        $this->justificativa_reprovacao_secretaria = null;

        $this->sincronizarStatusSecretaria();
        $this->save();
    }

    /**
     * Reprova a inscrição do aluno como um todo: todas as disciplinas marcadas
     * como reprovadas pela secretaria.
     */
    public function reprovarPelaSecretaria(?string $justificativa = null): void
    {
        foreach ($this->disciplinasParaAprovacaoSecretaria() as $item) {
            match ($item['slot']) {
                'obrigatoria' => ($this->aprovacao_obrigatoria_secretaria = AprovacaoSecretariaDisciplina::Reprovado),
                'opcional_1' => ($this->aprovacao_opcional_1_secretaria = AprovacaoSecretariaDisciplina::Reprovado),
                'opcional_2' => ($this->aprovacao_opcional_2_secretaria = AprovacaoSecretariaDisciplina::Reprovado),
                default => null,
            };
        }

        $this->justificativa_reprovacao_secretaria = $this->normalizarJustificativaReprovacao($justificativa);

        $this->sincronizarStatusSecretaria();
        $this->save();
    }

    /**
     * Slots com taxa obrigatória, pagamento em aberto e ainda sem reprovação automática.
     *
     * @return list<string>
     */
    public function slotsComPagamentoEmAbertoParaReprovacao(): array
    {
        if (! $this->isCandidatoSujeitoAPagamento()) {
            return [];
        }

        $slots = [];

        foreach (self::SLOTS_DISCIPLINA as $slot) {
            $field = match ($slot) {
                'obrigatoria' => 'aprovacao_obrigatoria_secretaria',
                'opcional_1' => 'aprovacao_opcional_1_secretaria',
                'opcional_2' => 'aprovacao_opcional_2_secretaria',
            };

            if ($this->{$field} === AprovacaoSecretariaDisciplina::Reprovado) {
                continue;
            }

            if ($this->requerPagamentoNoSlot($slot) && $this->pagamentoEmAbertoNoSlot($slot)) {
                $slots[] = $slot;
            }
        }

        return $slots;
    }

    /**
     * Reprova somente as disciplinas com taxa que permanecem com pagamento em aberto.
     */
    public function reprovarDisciplinasComPagamentoEmAbertoPelaSecretaria(?string $justificativa = null): int
    {
        $slots = $this->slotsComPagamentoEmAbertoParaReprovacao();

        if ($slots === []) {
            return 0;
        }

        foreach ($slots as $slot) {
            match ($slot) {
                'obrigatoria' => ($this->aprovacao_obrigatoria_secretaria = AprovacaoSecretariaDisciplina::Reprovado),
                'opcional_1' => ($this->aprovacao_opcional_1_secretaria = AprovacaoSecretariaDisciplina::Reprovado),
                'opcional_2' => ($this->aprovacao_opcional_2_secretaria = AprovacaoSecretariaDisciplina::Reprovado),
                default => null,
            };
        }

        $this->justificativa_reprovacao_secretaria = $this->normalizarJustificativaReprovacao($justificativa);

        $this->sincronizarStatusSecretaria();
        $this->save();

        return count($slots);
    }

    private function normalizarJustificativaReprovacao(?string $justificativa): ?string
    {
        $texto = trim((string) $justificativa);

        return $texto === '' ? null : $texto;
    }

    private function marcarDisciplinaSecretaria(
        string $slot,
        AprovacaoSecretariaDisciplina $aprovacao,
        ?string $justificativa = null,
    ): void {
        $field = match ($slot) {
            'obrigatoria' => 'aprovacao_obrigatoria_secretaria',
            'opcional_1' => 'aprovacao_opcional_1_secretaria',
            'opcional_2' => 'aprovacao_opcional_2_secretaria',
            default => null,
        };

        if ($field === null) {
            return;
        }

        if ($aprovacao === AprovacaoSecretariaDisciplina::Aprovado) {
            $this->garantirPagamentoQuitadoParaAprovacaoNoSlot($slot);
        }

        $this->{$field} = $aprovacao;

        if ($aprovacao === AprovacaoSecretariaDisciplina::Aprovado) {
            $this->justificativa_reprovacao_secretaria = null;
        } elseif (filled($justificativa)) {
            $this->justificativa_reprovacao_secretaria = $this->normalizarJustificativaReprovacao($justificativa);
        }

        $this->sincronizarStatusSecretaria();
        $this->save();
    }

    public function resumoAprovacaoSecretaria(): ResumoAprovacaoInscricao
    {
        return $this->calcularResumoEtapa(
            $this->disciplinasParaAprovacaoSecretaria(),
            'aprovacao_obrigatoria_secretaria',
            'aprovacao_opcional_1_secretaria',
            'aprovacao_opcional_2_secretaria',
            AprovacaoSecretariaDisciplina::Aprovado,
            AprovacaoSecretariaDisciplina::Reprovado,
        );
    }

    public function resumoAprovacaoProfessor(): ResumoAprovacaoInscricao
    {
        $disciplinas = $this->disciplinasParaAprovacaoProfessor();

        if ($disciplinas === []) {
            return ResumoAprovacaoInscricao::NaoAplicavel;
        }

        return $this->calcularResumoEtapa(
            $disciplinas,
            'aprovacao_obrigatoria_professor',
            'aprovacao_opcional_1_professor',
            'aprovacao_opcional_2_professor',
            AprovacaoProfessorDisciplina::Aprovado,
            AprovacaoProfessorDisciplina::Reprovado,
        );
    }

    /**
     * @param  list<array{slot: string, disciplina: DisciplinaOfertada, aprovacao: string, justificativa: ?string}>  $disciplinas
     */
    private function calcularResumoEtapa(
        array $disciplinas,
        string $campoObrigatoria,
        string $campoOpcional1,
        string $campoOpcional2,
        AprovacaoSecretariaDisciplina|AprovacaoProfessorDisciplina $aprovado,
        AprovacaoSecretariaDisciplina|AprovacaoProfessorDisciplina $reprovado,
    ): ResumoAprovacaoInscricao {
        if ($disciplinas === []) {
            return ResumoAprovacaoInscricao::Pendente;
        }

        $camposPorSlot = [
            'obrigatoria' => $campoObrigatoria,
            'opcional_1' => $campoOpcional1,
            'opcional_2' => $campoOpcional2,
        ];

        $temAprovacao = collect($disciplinas)->contains(
            fn (array $item): bool => $this->{$camposPorSlot[$item['slot']]} === $aprovado
        );

        if ($temAprovacao) {
            return ResumoAprovacaoInscricao::Aprovada;
        }

        $todasAvaliadas = collect($disciplinas)->every(
            fn (array $item): bool => $this->{$camposPorSlot[$item['slot']]} !== null
        );

        $todasReprovadas = collect($disciplinas)->every(
            fn (array $item): bool => $this->{$camposPorSlot[$item['slot']]} === $reprovado
        );

        if ($todasAvaliadas && $todasReprovadas) {
            return ResumoAprovacaoInscricao::Reprovada;
        }

        return ResumoAprovacaoInscricao::Pendente;
    }

    public function sincronizarStatusSecretaria(): void
    {
        $disciplinas = $this->disciplinasParaAprovacaoSecretaria();

        if ($disciplinas === []) {
            $this->status = InscricaoStatus::Inscrito;

            return;
        }

        $this->status = match ($this->resumoAprovacaoSecretaria()) {
            ResumoAprovacaoInscricao::Aprovada => InscricaoStatus::AprovadoSecretaria,
            ResumoAprovacaoInscricao::Reprovada => InscricaoStatus::ReprovadoSecretaria,
            default => InscricaoStatus::Inscrito,
        };

        $this->sincronizarStatusProfessor();
    }

    /**
     * @return list<array{slot: string, disciplina: DisciplinaOfertada, aprovacao: string, justificativa: ?string}>
     */
    public function disciplinasParaAprovacaoProfessor(): array
    {
        return array_values(array_filter(
            $this->disciplinasParaAprovacaoSecretaria(),
            fn (array $item): bool => $this->{$item['aprovacao']} === AprovacaoSecretariaDisciplina::Aprovado
        ));
    }

    /**
     * Inscrições que o usuário pode avaliar como professor: ao menos um slot aprovado pela
     * secretaria cuja disciplina tem o usuário como responsável. Admin enxerga todas.
     *
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeAvaliavelPeloProfessor(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query->comDisciplinaAprovadaPelaSecretaria();
        }

        $disciplinasDoProfessor = DisciplinaOfertada::query()->responsavelPor($user)->select('id');

        $slots = [
            ['disciplina_obrigatoria_id', 'aprovacao_obrigatoria_secretaria'],
            ['disciplina_opcional_1_id', 'aprovacao_opcional_1_secretaria'],
            ['disciplina_opcional_2_id', 'aprovacao_opcional_2_secretaria'],
        ];

        return $query->where(function (Builder $q) use ($slots, $disciplinasDoProfessor): void {
            foreach ($slots as [$campoDisciplina, $campoAprovacao]) {
                $q->orWhere(function (Builder $slot) use ($campoDisciplina, $campoAprovacao, $disciplinasDoProfessor): void {
                    $slot->where($campoAprovacao, AprovacaoSecretariaDisciplina::Aprovado)
                        ->whereIn($campoDisciplina, $disciplinasDoProfessor);
                });
            }
        });
    }

    /**
     * Disciplinas liberadas para avaliação do professor e que o usuário pode avaliar.
     * Admin avalia todas.
     *
     * @return list<array{slot: string, disciplina: DisciplinaOfertada, aprovacao: string, justificativa: ?string}>
     */
    public function disciplinasParaAprovacaoProfessorDe(User $user): array
    {
        $disciplinas = $this->disciplinasParaAprovacaoProfessor();

        if ($user->isAdmin()) {
            return $disciplinas;
        }

        return array_values(array_filter(
            $disciplinas,
            fn (array $item): bool => $item['disciplina']->professorResponsavelPor($user)
        ));
    }

    /**
     * Disciplinas aprovadas pela secretaria e pelo professor.
     *
     * @return list<DisciplinaOfertada>
     */
    public function disciplinasAprovadasSecretariaEProfessor(): array
    {
        $aprovadas = [];

        foreach ($this->disciplinasParaAprovacaoSecretaria() as $item) {
            if (
                $this->aprovacaoSecretariaParaSlot($item['slot']) === AprovacaoSecretariaDisciplina::Aprovado
                && $this->aprovacaoProfessorParaSlot($item['slot']) === AprovacaoProfessorDisciplina::Aprovado
            ) {
                $aprovadas[] = $item['disciplina'];
            }
        }

        return $aprovadas;
    }

    /**
     * Todas as disciplinas aprovadas pela Secretaria já tiveram uma decisão do professor.
     */
    public function temResolucaoProfessorCompleta(): bool
    {
        foreach ($this->disciplinasParaAprovacaoSecretaria() as $item) {
            if ($this->aprovacaoSecretariaParaSlot($item['slot']) !== AprovacaoSecretariaDisciplina::Aprovado) {
                continue;
            }

            if ($this->aprovacaoProfessorParaSlot($item['slot']) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Resolução final de cada disciplina escolhida, sempre a partir do estado atual do banco.
     *
     * @return list<array{
     *     slot: string,
     *     disciplina: DisciplinaOfertada,
     *     aprovacao: string,
     *     justificativa: ?string,
     *     aprovacao_secretaria: ?AprovacaoSecretariaDisciplina,
     *     aprovacao_professor: ?AprovacaoProfessorDisciplina,
     *     resultado: string
     * }>
     */
    public function disciplinasComResolucaoFinal(): array
    {
        $resultado = [];

        foreach ($this->disciplinasParaAprovacaoSecretaria() as $item) {
            $aprovacaoSecretaria = $this->aprovacaoSecretariaParaSlot($item['slot']);
            $aprovacaoProfessor = $this->aprovacaoProfessorParaSlot($item['slot']);

            $item['aprovacao_secretaria'] = $aprovacaoSecretaria;
            $item['aprovacao_professor'] = $aprovacaoProfessor;
            $item['resultado'] = match (true) {
                $aprovacaoSecretaria === AprovacaoSecretariaDisciplina::Reprovado => 'reprovada_secretaria',
                $aprovacaoSecretaria !== AprovacaoSecretariaDisciplina::Aprovado => 'em_analise',
                $aprovacaoProfessor === AprovacaoProfessorDisciplina::Reprovado => 'reprovada_professor',
                $aprovacaoProfessor === AprovacaoProfessorDisciplina::Aprovado => 'aprovada',
                default => 'em_analise',
            };

            $resultado[] = $item;
        }

        return $resultado;
    }

    /**
     * Disciplinas aprovadas por Secretaria e professor que podem ser aceitas pelo candidato.
     *
     * @return list<array{
     *     slot: string,
     *     disciplina: DisciplinaOfertada,
     *     aprovacao: string,
     *     justificativa: ?string,
     *     aprovacao_secretaria: ?AprovacaoSecretariaDisciplina,
     *     aprovacao_professor: ?AprovacaoProfessorDisciplina,
     *     resultado: string
     * }>
     */
    public function disciplinasElegiveisParaAceite(): array
    {
        return array_values(array_filter(
            $this->disciplinasComResolucaoFinal(),
            fn (array $item): bool => $item['resultado'] === 'aprovada'
        ));
    }

    public function podeReceberConviteAceite(): bool
    {
        return $this->etapa_concluida >= 3
            && $this->temResolucaoProfessorCompleta()
            && $this->disciplinasElegiveisParaAceite() !== [];
    }

    /**
     * Inscrições prontas para receber um convite de aceite, sem carregar relações.
     *
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeElegivelParaConviteAceite(Builder $query): Builder
    {
        return $query->where('etapa_concluida', '>=', 3)
            ->comDisciplinaAprovadaPeloProfessor()
            ->where(function (Builder $q): void {
                foreach ($this->slotsComAprovacao() as [$campoDisciplina, $campoSecretaria, $campoProfessor]) {
                    $q->where(function (Builder $slot) use ($campoDisciplina, $campoSecretaria, $campoProfessor): void {
                        $slot->whereNull($campoDisciplina)
                            ->orWhereNull($campoSecretaria)
                            ->orWhere($campoSecretaria, '!=', AprovacaoSecretariaDisciplina::Aprovado)
                            ->orWhereNotNull($campoProfessor);
                    });
                }
            });
    }

    /**
     * Inscrições com ao menos uma disciplina aprovada pela Secretaria aguardando o professor.
     *
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeComAnaliseProfessorPendente(Builder $query): Builder
    {
        return $query->where('etapa_concluida', '>=', 3)
            ->where(function (Builder $q): void {
                foreach ($this->slotsComAprovacao() as [$campoDisciplina, $campoSecretaria, $campoProfessor]) {
                    $q->orWhere(function (Builder $slot) use ($campoDisciplina, $campoSecretaria, $campoProfessor): void {
                        $slot->whereNotNull($campoDisciplina)
                            ->where($campoSecretaria, AprovacaoSecretariaDisciplina::Aprovado)
                            ->whereNull($campoProfessor);
                    });
                }
            });
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function slotsComAprovacao(): array
    {
        return [
            ['disciplina_obrigatoria_id', 'aprovacao_obrigatoria_secretaria', 'aprovacao_obrigatoria_professor'],
            ['disciplina_opcional_1_id', 'aprovacao_opcional_1_secretaria', 'aprovacao_opcional_1_professor'],
            ['disciplina_opcional_2_id', 'aprovacao_opcional_2_secretaria', 'aprovacao_opcional_2_professor'],
        ];
    }

    public function aprovacaoProfessorParaSlot(string $slot): ?AprovacaoProfessorDisciplina
    {
        return match ($slot) {
            'obrigatoria' => $this->aprovacao_obrigatoria_professor,
            'opcional_1' => $this->aprovacao_opcional_1_professor,
            'opcional_2' => $this->aprovacao_opcional_2_professor,
            default => null,
        };
    }

    public function marcarDisciplinaAprovadaPeloProfessor(string $slot): void
    {
        $this->marcarDisciplinaProfessor($slot, AprovacaoProfessorDisciplina::Aprovado);
    }

    public function marcarDisciplinaReprovadaPeloProfessor(string $slot): void
    {
        $this->marcarDisciplinaProfessor($slot, AprovacaoProfessorDisciplina::Reprovado);
    }

    private function marcarDisciplinaProfessor(string $slot, AprovacaoProfessorDisciplina $aprovacao): void
    {
        if ($this->aprovacaoSecretariaParaSlot($slot) !== AprovacaoSecretariaDisciplina::Aprovado) {
            return;
        }

        $field = match ($slot) {
            'obrigatoria' => 'aprovacao_obrigatoria_professor',
            'opcional_1' => 'aprovacao_opcional_1_professor',
            'opcional_2' => 'aprovacao_opcional_2_professor',
            default => null,
        };

        if ($field === null) {
            return;
        }

        $this->{$field} = $aprovacao;
        $this->sincronizarStatusProfessor();
        $this->save();
    }

    public function sincronizarStatusProfessor(): void
    {
        $resumoProfessor = $this->resumoAprovacaoProfessor();

        if ($resumoProfessor === ResumoAprovacaoInscricao::NaoAplicavel) {
            return;
        }

        if ($resumoProfessor === ResumoAprovacaoInscricao::Aprovada) {
            $this->status = InscricaoStatus::AprovadoProfessor;

            return;
        }

        if ($resumoProfessor === ResumoAprovacaoInscricao::Reprovada) {
            $this->status = InscricaoStatus::ReprovadoProfessor;

            return;
        }

        $this->status = match ($this->resumoAprovacaoSecretaria()) {
            ResumoAprovacaoInscricao::Aprovada => InscricaoStatus::AprovadoSecretaria,
            ResumoAprovacaoInscricao::Reprovada => InscricaoStatus::ReprovadoSecretaria,
            default => InscricaoStatus::Inscrito,
        };
    }

    /**
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeFiltrarResumoSecretaria(Builder $query, ResumoAprovacaoInscricao $resumo): Builder
    {
        $slots = [
            ['disciplina_obrigatoria_id', 'aprovacao_obrigatoria_secretaria'],
            ['disciplina_opcional_1_id', 'aprovacao_opcional_1_secretaria'],
            ['disciplina_opcional_2_id', 'aprovacao_opcional_2_secretaria'],
        ];

        return match ($resumo) {
            ResumoAprovacaoInscricao::Aprovada => $query->comDisciplinaAprovadaPelaSecretaria(),
            ResumoAprovacaoInscricao::Reprovada => $query
                ->where(function (Builder $q): void {
                    $q->whereNotNull('disciplina_obrigatoria_id')
                        ->orWhereNotNull('disciplina_opcional_1_id')
                        ->orWhereNotNull('disciplina_opcional_2_id');
                })
                ->where(function (Builder $q) use ($slots): void {
                    foreach ($slots as [$campoDisciplina, $campoAprovacao]) {
                        $q->where(function (Builder $slot) use ($campoDisciplina, $campoAprovacao): void {
                            $slot->whereNull($campoDisciplina)
                                ->orWhere($campoAprovacao, AprovacaoSecretariaDisciplina::Reprovado);
                        });
                    }
                }),
            ResumoAprovacaoInscricao::Pendente => $query
                ->where(function (Builder $q) use ($slots): void {
                    foreach ($slots as [$campoDisciplina, $campoAprovacao]) {
                        $q->where(function (Builder $slot) use ($campoDisciplina, $campoAprovacao): void {
                            $slot->whereNull($campoDisciplina)
                                ->orWhereNull($campoAprovacao)
                                ->orWhere($campoAprovacao, '!=', AprovacaoSecretariaDisciplina::Aprovado);
                        });
                    }
                })
                ->where(function (Builder $q) use ($slots): void {
                    foreach ($slots as [$campoDisciplina, $campoAprovacao]) {
                        $q->orWhere(function (Builder $slot) use ($campoDisciplina, $campoAprovacao): void {
                            $slot->whereNotNull($campoDisciplina)
                                ->where(function (Builder $aprovacao) use ($campoAprovacao): void {
                                    $aprovacao->whereNull($campoAprovacao)
                                        ->orWhere($campoAprovacao, '!=', AprovacaoSecretariaDisciplina::Reprovado);
                                });
                        });
                    }
                }),
            default => $query,
        };
    }

    /**
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeFiltrarResumoProfessor(Builder $query, ResumoAprovacaoInscricao $resumo): Builder
    {
        $slots = [
            ['disciplina_obrigatoria_id', 'aprovacao_obrigatoria_secretaria', 'aprovacao_obrigatoria_professor'],
            ['disciplina_opcional_1_id', 'aprovacao_opcional_1_secretaria', 'aprovacao_opcional_1_professor'],
            ['disciplina_opcional_2_id', 'aprovacao_opcional_2_secretaria', 'aprovacao_opcional_2_professor'],
        ];

        return match ($resumo) {
            ResumoAprovacaoInscricao::Aprovada => $query->comDisciplinaAprovadaPeloProfessor(),
            ResumoAprovacaoInscricao::Reprovada => $query
                ->comDisciplinaAprovadaPelaSecretaria()
                ->where(function (Builder $q) use ($slots): void {
                    foreach ($slots as [$campoDisciplina, $campoSecretaria, $campoProfessor]) {
                        $q->where(function (Builder $slot) use ($campoDisciplina, $campoSecretaria, $campoProfessor): void {
                            $slot->whereNull($campoDisciplina)
                                ->orWhere(function (Builder $secretaria) use ($campoSecretaria): void {
                                    $secretaria->whereNull($campoSecretaria)
                                        ->orWhere($campoSecretaria, '!=', AprovacaoSecretariaDisciplina::Aprovado);
                                })
                                ->orWhere($campoProfessor, AprovacaoProfessorDisciplina::Reprovado);
                        });
                    }
                }),
            ResumoAprovacaoInscricao::Pendente => $query
                ->comDisciplinaAprovadaPelaSecretaria()
                ->where(function (Builder $q) use ($slots): void {
                    foreach ($slots as [$campoDisciplina, $campoSecretaria, $campoProfessor]) {
                        $q->where(function (Builder $slot) use ($campoDisciplina, $campoSecretaria, $campoProfessor): void {
                            $slot->whereNull($campoDisciplina)
                                ->orWhere(function (Builder $secretaria) use ($campoSecretaria): void {
                                    $secretaria->whereNull($campoSecretaria)
                                        ->orWhere($campoSecretaria, '!=', AprovacaoSecretariaDisciplina::Aprovado);
                                })
                                ->orWhere(function (Builder $professor) use ($campoProfessor): void {
                                    $professor->whereNull($campoProfessor)
                                        ->orWhere($campoProfessor, '!=', AprovacaoProfessorDisciplina::Aprovado);
                                });
                        });
                    }
                })
                ->where(function (Builder $q) use ($slots): void {
                    foreach ($slots as [$campoDisciplina, $campoSecretaria, $campoProfessor]) {
                        $q->orWhere(function (Builder $slot) use ($campoDisciplina, $campoSecretaria, $campoProfessor): void {
                            $slot->whereNotNull($campoDisciplina)
                                ->where($campoSecretaria, AprovacaoSecretariaDisciplina::Aprovado)
                                ->where(function (Builder $professor) use ($campoProfessor): void {
                                    $professor->whereNull($campoProfessor)
                                        ->orWhere($campoProfessor, '!=', AprovacaoProfessorDisciplina::Reprovado);
                                });
                        });
                    }
                }),
            default => $query,
        };
    }

    public function statusLabel(): string
    {
        $status = $this->getAttribute('status');

        return $status instanceof InscricaoStatus
            ? $status->label()
            : InscricaoStatus::Inscrito->label();
    }

    public function justificativaParaSlot(string $slot): ?string
    {
        return match ($slot) {
            'obrigatoria' => $this->justificativa_disciplina_obrigatoria,
            'opcional_1' => $this->justificativa_disciplina_opcional_1,
            'opcional_2' => $this->justificativa_disciplina_opcional_2,
            default => null,
        };
    }

    /**
     * @phpstan-return BelongsTo<Periodo, $this>
     */
    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class);
    }

    /**
     * @phpstan-return HasOne<SolicitacaoIsencao, $this>
     */
    public function solicitacaoIsencao(): HasOne
    {
        return $this->hasOne(SolicitacaoIsencao::class);
    }

    /**
     * @phpstan-return HasOne<AceiteInscricao, $this>
     */
    public function aceiteInscricao(): HasOne
    {
        return $this->hasOne(AceiteInscricao::class);
    }

    public function routeNotificationForMail(object $notification): ?string
    {
        return $this->email;
    }

    /**
     * @phpstan-return BelongsTo<DisciplinaOfertada, $this>
     */
    public function disciplinaObrigatoria(): BelongsTo
    {
        return $this->belongsTo(DisciplinaOfertada::class, 'disciplina_obrigatoria_id');
    }

    /**
     * @phpstan-return BelongsTo<DisciplinaOfertada, $this>
     */
    public function disciplinaOpcional1(): BelongsTo
    {
        return $this->belongsTo(DisciplinaOfertada::class, 'disciplina_opcional_1_id');
    }

    /**
     * @phpstan-return BelongsTo<DisciplinaOfertada, $this>
     */
    public function disciplinaOpcional2(): BelongsTo
    {
        return $this->belongsTo(DisciplinaOfertada::class, 'disciplina_opcional_2_id');
    }

    public function perfilEfetivo(): PerfilCandidato
    {
        if ($this->perfil instanceof PerfilCandidato) {
            return $this->perfil;
        }

        if ($this->aluno_usp === true) {
            return PerfilCandidato::AlunoUspRegular;
        }

        $dados = is_array($this->dados_etapa_2) ? $this->dados_etapa_2 : [];

        if ($this->formadoGraduacaoUspLegado($dados) === true) {
            return PerfilCandidato::ExAlunoUspRegular;
        }

        return PerfilCandidato::PublicoExterno;
    }

    public function isCandidatoSujeitoAPagamento(): bool
    {
        if ($this->perfil instanceof PerfilCandidato) {
            return $this->perfil->pagaTaxa();
        }

        if ($this->aluno_usp === true) {
            return false;
        }

        $dados = is_array($this->dados_etapa_2) ? $this->dados_etapa_2 : [];

        return $this->formadoGraduacaoUspLegado($dados) === false;
    }

    /**
     * @param  array<mixed, mixed>  $dados
     */
    private function formadoGraduacaoUspLegado(array $dados): ?bool
    {
        $valor = $dados['formado_graduacao_usp'] ?? null;

        if (is_bool($valor)) {
            return $valor;
        }

        if ($valor === 1 || $valor === '1') {
            return true;
        }

        if ($valor === 0 || $valor === '0') {
            return false;
        }

        if (! is_string($valor)) {
            return null;
        }

        return match (strtolower(trim($valor))) {
            'sim' => true,
            'nao' => false,
            default => null,
        };
    }

    public static function departamentoRequerPagamento(?DisciplinaOfertada $disciplina): bool
    {
        if ($disciplina === null) {
            return false;
        }

        return in_array(strtoupper($disciplina->departamento), self::DEPARTAMENTOS_COM_PAGAMENTO, true);
    }

    public function statusPagamentoNoSlot(string $slot): ?PagamentoDisciplinaStatus
    {
        if (! is_array($this->pagamentos_disciplinas)) {
            return null;
        }

        $status = $this->pagamentos_disciplinas[$slot] ?? null;

        return is_string($status) ? PagamentoDisciplinaStatus::tryFrom($status) : null;
    }

    public function requerPagamentoNoSlot(string $slot): bool
    {
        return $this->isCandidatoSujeitoAPagamento()
            && self::departamentoRequerPagamento($this->disciplinaNoSlot($slot));
    }

    public function pagamentoEmAbertoNoSlot(string $slot): bool
    {
        if (! $this->requerPagamentoNoSlot($slot)) {
            return false;
        }

        return in_array(
            $this->statusPagamentoNoSlot($slot) ?? PagamentoDisciplinaStatus::Pendente,
            [PagamentoDisciplinaStatus::Pendente, PagamentoDisciplinaStatus::AguardandoIsencao],
            true
        );
    }

    public function temPagamentoEmAbertoNoGrupo(string $grupo): bool
    {
        foreach ($this->disciplinasParaAprovacaoSecretariaNoGrupo($grupo) as $item) {
            if ($this->pagamentoEmAbertoNoSlot($item['slot'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Disciplinas com taxa que ainda podem receber uma solicitação de isenção.
     *
     * @return list<array{slot: string, disciplina: DisciplinaOfertada, status: PagamentoDisciplinaStatus}>
     */
    public function disciplinasElegiveisParaIsencao(): array
    {
        if (! $this->isCandidatoSujeitoAPagamento()) {
            return [];
        }

        $resultado = [];

        foreach (self::SLOTS_DISCIPLINA as $slot) {
            $disciplina = $this->disciplinaNoSlot($slot);

            if ($disciplina === null || ! self::departamentoRequerPagamento($disciplina)) {
                continue;
            }

            $status = $this->statusPagamentoNoSlot($slot) ?? PagamentoDisciplinaStatus::Pendente;

            if ($status !== PagamentoDisciplinaStatus::Pendente) {
                continue;
            }

            $resultado[] = [
                'slot' => $slot,
                'disciplina' => $disciplina,
                'status' => $status,
            ];
        }

        return $resultado;
    }

    public function podeSerReiniciada(): bool
    {
        if ($this->etapa_concluida >= 3 || $this->concluido_em !== null) {
            return false;
        }

        if ($this->status !== InscricaoStatus::Inscrito) {
            return false;
        }

        if (filled($this->pagamentos_disciplinas) || filled($this->pix_idfpix)) {
            return false;
        }

        foreach ([
            'aprovacao_obrigatoria_secretaria',
            'aprovacao_opcional_1_secretaria',
            'aprovacao_opcional_2_secretaria',
            'aprovacao_obrigatoria_professor',
            'aprovacao_opcional_1_professor',
            'aprovacao_opcional_2_professor',
        ] as $campo) {
            if ($this->{$campo} !== null) {
                return false;
            }
        }

        return ! $this->solicitacaoIsencao()->exists()
            && ! $this->aceiteInscricao()->exists();
    }

    public function podeSolicitarIsencao(): bool
    {
        if (! config('isencao.habilitado', false)) {
            return false;
        }

        if ($this->etapa_concluida < 3) {
            return false;
        }

        if ($this->pix_pago_em !== null) {
            return false;
        }

        if (! $this->periodo?->inscricoesAbertas()) {
            return false;
        }

        $solicitacao = $this->solicitacaoIsencao;

        if (
            $solicitacao !== null
            && $solicitacao->status !== SolicitacaoIsencaoStatus::Cancelada
        ) {
            return false;
        }

        return $this->disciplinasElegiveisParaIsencao() !== [];
    }

    public function temIsencaoPendente(): bool
    {
        return $this->solicitacaoIsencao?->status === SolicitacaoIsencaoStatus::Pendente;
    }

    public function temSolicitacaoIsencaoDecidida(): bool
    {
        return in_array(
            $this->solicitacaoIsencao?->status,
            [SolicitacaoIsencaoStatus::Aprovada, SolicitacaoIsencaoStatus::Reprovada],
            true
        );
    }

    public function possuiPixGerado(): bool
    {
        return $this->pix_idfpix !== null;
    }

    public function temPixAtivo(): bool
    {
        if ($this->pix_idfpix === null) {
            return false;
        }

        return ! in_array($this->pix_status, ['Concluído', 'Pago', 'Expirado', 'Cancelado'], true);
    }

    public function foiAprovada(): bool
    {
        return in_array($this->status, [InscricaoStatus::AprovadoSecretaria, InscricaoStatus::AprovadoProfessor], true)
            || $this->resumoAprovacaoSecretaria() === ResumoAprovacaoInscricao::Aprovada;
    }

    public function prazoPagamento(): ?CarbonInterface
    {
        $prazo = $this->periodo?->data_fim_inscricao?->copy();

        $solicitacao = $this->solicitacaoIsencao;

        if (
            $solicitacao !== null
            && in_array(
                $solicitacao->status,
                [SolicitacaoIsencaoStatus::Aprovada, SolicitacaoIsencaoStatus::Reprovada],
                true
            )
        ) {
            $prazoDecisao = $solicitacao->prazo_pagamento_em?->copy();

            if ($prazoDecisao === null && $solicitacao->decidida_em !== null) {
                $dias = config('isencao.prazo_pagamento_dias', 5);
                $prazoDecisao = $solicitacao->decidida_em->copy()
                    ->addDays(is_numeric($dias) ? (int) $dias : 5)
                    ->endOfDay();
            }

            if ($prazoDecisao !== null && ($prazo === null || $prazoDecisao->greaterThan($prazo))) {
                $prazo = $prazoDecisao;
            }
        }

        if (
            $solicitacao?->prazo_pagamento_estendido_em !== null
            && ($prazo === null || $solicitacao->prazo_pagamento_estendido_em->greaterThan($prazo))
        ) {
            $prazo = $solicitacao->prazo_pagamento_estendido_em->copy();
        }

        return $prazo?->endOfDay();
    }

    public function prazoPagamentoExpirado(?CarbonInterface $momento = null): bool
    {
        $prazo = $this->prazoPagamento();

        return $prazo !== null && ($momento ?? now())->greaterThan($prazo);
    }

    private function garantirPagamentoQuitadoParaAprovacao(): void
    {
        if (! $this->temPagamentoEmAbertoNoGrupo(self::GRUPO_DISCIPLINAS_COM_TAXA)) {
            return;
        }

        throw new RuntimeException(
            'Não é possível aprovar a inscrição enquanto houver pagamento ou isenção pendente.'
        );
    }

    private function garantirPagamentoQuitadoParaAprovacaoNoSlot(string $slot): void
    {
        if (! $this->pagamentoEmAbertoNoSlot($slot)) {
            return;
        }

        throw new RuntimeException(
            'Não é possível aprovar esta disciplina enquanto seu pagamento ou isenção estiver pendente.'
        );
    }

    /**
     * @return array<string, DisciplinaOfertada|null>
     */
    public function disciplinasPorSlot(): array
    {
        return [
            'obrigatoria' => $this->disciplinaObrigatoria,
            'opcional_1' => $this->disciplinaOpcional1,
            'opcional_2' => $this->disciplinaOpcional2,
        ];
    }

    public function disciplinaNoSlot(string $slot): ?DisciplinaOfertada
    {
        return $this->disciplinasPorSlot()[$slot] ?? null;
    }

    public function sincronizarPagamentosDisciplinas(): void
    {
        if (! $this->isCandidatoSujeitoAPagamento()) {
            $this->pagamentos_disciplinas = null;

            return;
        }

        $pagamentos = [];
        $existentes = is_array($this->pagamentos_disciplinas) ? $this->pagamentos_disciplinas : [];
        $statusPreservados = [
            PagamentoDisciplinaStatus::Pago->value,
            PagamentoDisciplinaStatus::Isento->value,
            PagamentoDisciplinaStatus::AguardandoIsencao->value,
        ];

        foreach ($this->disciplinasPorSlot() as $slot => $disciplina) {
            if (! self::departamentoRequerPagamento($disciplina)) {
                continue;
            }

            $statusAtual = $existentes[$slot] ?? PagamentoDisciplinaStatus::Pendente->value;
            $pagamentos[$slot] = in_array($statusAtual, $statusPreservados, true)
                ? $statusAtual
                : PagamentoDisciplinaStatus::Pendente->value;
        }

        $this->pagamentos_disciplinas = $pagamentos === [] ? null : $pagamentos;
    }

    public function resumoPagamento(): ResumoPagamentoInscricao
    {
        if (! is_array($this->pagamentos_disciplinas) || $this->pagamentos_disciplinas === []) {
            return ResumoPagamentoInscricao::NaoAplicavel;
        }

        $status = array_values($this->pagamentos_disciplinas);

        if (in_array(PagamentoDisciplinaStatus::AguardandoIsencao->value, $status, true)) {
            return ResumoPagamentoInscricao::AguardandoIsencao;
        }

        if (in_array(PagamentoDisciplinaStatus::Pendente->value, $status, true)) {
            return ResumoPagamentoInscricao::NaoPago;
        }

        $todosIsentos = collect($status)->every(
            fn (string $item): bool => $item === PagamentoDisciplinaStatus::Isento->value
        );

        if ($todosIsentos) {
            return ResumoPagamentoInscricao::Isento;
        }

        $todosPagos = collect($status)->every(
            fn (string $item): bool => $item === PagamentoDisciplinaStatus::Pago->value
        );

        if ($todosPagos) {
            return ResumoPagamentoInscricao::Pago;
        }

        return ResumoPagamentoInscricao::PagoOuIsento;
    }

    /**
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeSemPagamentoAplicavel(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereIn('perfil', [
                PerfilCandidato::AlunoUspRegular->value,
                PerfilCandidato::ExAlunoUspRegular->value,
            ])
                ->orWhereNull('pagamentos_disciplinas')
                ->orWhere(function (Builder $vazio): void {
                    foreach (self::SLOTS_DISCIPLINA as $slot) {
                        $vazio->whereNull("pagamentos_disciplinas->{$slot}");
                    }
                });
        });
    }

    /**
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeComPagamentoPendente(Builder $query): Builder
    {
        return $this->exigirAlgumSlotDePagamento($query, [PagamentoDisciplinaStatus::Pendente->value]);
    }

    /**
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeComPagamentoAguardandoIsencao(Builder $query): Builder
    {
        return $this->exigirAlgumSlotDePagamento($query, [PagamentoDisciplinaStatus::AguardandoIsencao->value]);
    }

    /**
     * Pagamento ou isenção ainda em aberto em pelo menos um slot.
     *
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeComPagamentoEmAberto(Builder $query): Builder
    {
        return $this->exigirAlgumSlotDePagamento($query, [
            PagamentoDisciplinaStatus::Pendente->value,
            PagamentoDisciplinaStatus::AguardandoIsencao->value,
        ]);
    }

    /**
     * Todos os slots informados estão pagos ou isentos, com ao menos um slot presente.
     *
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeComPagamentoConcluido(Builder $query): Builder
    {
        $status = [PagamentoDisciplinaStatus::Pago->value, PagamentoDisciplinaStatus::Isento->value];

        return $this->exigirAlgumSlotDePagamento(
            $this->restringirPagamentosExistentesA($query, $status),
            $status
        );
    }

    /**
     * Quitados ou não aplicáveis, mantendo o alias legado "demais".
     *
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeComPagamentoPagoOuNaoAplicavel(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->semPagamentoAplicavel()
                ->orWhere(fn (Builder $sub): Builder => $sub->comPagamentoConcluido());
        });
    }

    /**
     * @param  Builder<Inscricao>  $query
     * @return Builder<Inscricao>
     */
    public function scopeFiltrarResumoPagamento(Builder $query, ResumoPagamentoInscricao $resumo): Builder
    {
        $pago = PagamentoDisciplinaStatus::Pago->value;
        $isento = PagamentoDisciplinaStatus::Isento->value;
        $pendente = PagamentoDisciplinaStatus::Pendente->value;

        return match ($resumo) {
            ResumoPagamentoInscricao::NaoAplicavel => $query->semPagamentoAplicavel(),
            ResumoPagamentoInscricao::AguardandoIsencao => $query->comPagamentoAguardandoIsencao(),
            ResumoPagamentoInscricao::NaoPago => $this->exigirAlgumSlotDePagamento(
                $this->restringirPagamentosExistentesA($query, [$pendente, $pago, $isento]),
                [$pendente]
            ),
            ResumoPagamentoInscricao::Isento => $this->exigirAlgumSlotDePagamento(
                $this->restringirPagamentosExistentesA($query, [$isento]),
                [$isento]
            ),
            ResumoPagamentoInscricao::Pago => $this->exigirAlgumSlotDePagamento(
                $this->restringirPagamentosExistentesA($query, [$pago]),
                [$pago]
            ),
            ResumoPagamentoInscricao::PagoOuIsento => $this->exigirAlgumSlotDePagamento(
                $this->exigirAlgumSlotDePagamento(
                    $this->restringirPagamentosExistentesA($query, [$pago, $isento]),
                    [$pago]
                ),
                [$isento]
            ),
        };
    }

    /**
     * @param  Builder<Inscricao>  $query
     * @param  list<string>  $status
     * @return Builder<Inscricao>
     */
    private function exigirAlgumSlotDePagamento(Builder $query, array $status): Builder
    {
        return $query->whereNotNull('pagamentos_disciplinas')
            ->where(function (Builder $q) use ($status): void {
                foreach (self::SLOTS_DISCIPLINA as $slot) {
                    foreach ($status as $valor) {
                        $q->orWhere("pagamentos_disciplinas->{$slot}", $valor);
                    }
                }
            });
    }

    /**
     * Limita os valores dos slots presentes sem exigir que todos existam no JSON.
     *
     * @param  Builder<Inscricao>  $query
     * @param  list<string>  $status
     * @return Builder<Inscricao>
     */
    private function restringirPagamentosExistentesA(Builder $query, array $status): Builder
    {
        return $query->whereNotNull('pagamentos_disciplinas')
            ->where(function (Builder $q) use ($status): void {
                foreach (self::SLOTS_DISCIPLINA as $slot) {
                    $q->where(function (Builder $slotQuery) use ($slot, $status): void {
                        $slotQuery->whereNull("pagamentos_disciplinas->{$slot}");

                        foreach ($status as $valor) {
                            $slotQuery->orWhere("pagamentos_disciplinas->{$slot}", $valor);
                        }
                    });
                }
            });
    }

    public function temPagamentoPendente(): bool
    {
        if (! is_array($this->pagamentos_disciplinas)) {
            return false;
        }

        return in_array(PagamentoDisciplinaStatus::Pendente->value, $this->pagamentos_disciplinas, true);
    }

    /**
     * Pagamento ou isenção ainda em aberto: bloqueia aprovação da inscrição.
     */
    public function temPagamentoEmAberto(): bool
    {
        if (! is_array($this->pagamentos_disciplinas)) {
            return false;
        }

        return in_array(PagamentoDisciplinaStatus::Pendente->value, $this->pagamentos_disciplinas, true)
            || in_array(PagamentoDisciplinaStatus::AguardandoIsencao->value, $this->pagamentos_disciplinas, true);
    }

    public function primeiroSlotComPagamentoPendente(): ?string
    {
        if (! is_array($this->pagamentos_disciplinas)) {
            return null;
        }

        foreach (self::SLOTS_DISCIPLINA as $slot) {
            if (($this->pagamentos_disciplinas[$slot] ?? null) === PagamentoDisciplinaStatus::Pendente->value) {
                return $slot;
            }
        }

        return null;
    }

    /**
     * @return list<array{slot: string, disciplina: DisciplinaOfertada}>
     */
    public function disciplinasComPagamentoPendente(): array
    {
        if (! is_array($this->pagamentos_disciplinas)) {
            return [];
        }

        $result = [];
        foreach (self::SLOTS_DISCIPLINA as $slot) {
            if (($this->pagamentos_disciplinas[$slot] ?? null) !== PagamentoDisciplinaStatus::Pendente->value) {
                continue;
            }

            $disciplina = $this->disciplinaNoSlot($slot);
            if ($disciplina === null) {
                continue;
            }

            $result[] = ['slot' => $slot, 'disciplina' => $disciplina];
        }

        return $result;
    }

    public function pagamentoPendenteNoSlot(string $slot): bool
    {
        return ($this->pagamentos_disciplinas[$slot] ?? null) === PagamentoDisciplinaStatus::Pendente->value;
    }

    public function cpfCandidato(): ?string
    {
        $cpf = $this->dados_etapa_2['cpf'] ?? null;
        if (! is_string($cpf) && ! is_int($cpf)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', (string) $cpf) ?? '';

        return strlen($digits) === 11 ? $digits : null;
    }

    public function emailNormalizado(): ?string
    {
        if (! filled($this->email)) {
            return null;
        }

        return strtolower(trim((string) $this->email));
    }

    public function ehDuplicataPorEmail(): bool
    {
        if (array_key_exists('eh_duplicata', $this->attributes)) {
            return (bool) $this->attributes['eh_duplicata'];
        }

        $email = $this->emailNormalizado();
        if ($email === null) {
            return false;
        }

        $idMaisRecente = static::query()
            ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
            ->max('id');

        if (! is_numeric($idMaisRecente)) {
            return false;
        }

        $total = static::query()
            ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
            ->count();

        return $total > 1 && (int) $idMaisRecente !== (int) $this->id;
    }

    /**
     * Marca inscrições mais antigas com o mesmo e-mail como duplicata (a mais recente por id não é duplicata).
     *
     * @param  iterable<int, self>|LengthAwarePaginator<int, self>  $inscricoes
     */
    public static function atribuirFlagDuplicataPorEmail(iterable $inscricoes): void
    {
        if ($inscricoes instanceof LengthAwarePaginator) {
            $colecao = $inscricoes->getCollection();
        } elseif ($inscricoes instanceof Collection) {
            $colecao = $inscricoes;
        } else {
            $colecao = collect($inscricoes);
        }

        /** @var Collection<int, self> $colecao */
        $colecao = $colecao
            ->filter(fn (mixed $item): bool => $item instanceof self)
            ->values();

        /** @var Collection<int, string> $emails */
        $emails = $colecao
            ->map(fn (self $inscricao): ?string => $inscricao->emailNormalizado())
            ->filter(fn (?string $email): bool => $email !== null)
            ->unique()
            ->values();

        if ($emails->isEmpty()) {
            foreach ($colecao as $inscricao) {
                $inscricao->setAttribute('eh_duplicata', false);
            }

            return;
        }

        $idMaisRecentePorEmail = static::query()
            ->selectRaw('LOWER(TRIM(email)) as email_norm, MAX(id) as latest_id')
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->whereIn(DB::raw('LOWER(TRIM(email))'), $emails->all())
            ->groupByRaw('LOWER(TRIM(email))')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('latest_id', 'email_norm');

        $idsMaisRecentes = [];
        foreach ($idMaisRecentePorEmail as $email => $id) {
            if (is_string($email) && is_numeric($id)) {
                $idsMaisRecentes[$email] = (int) $id;
            }
        }

        foreach ($colecao as $inscricao) {
            $email = $inscricao->emailNormalizado();
            $idMaisRecente = $email === null ? null : ($idsMaisRecentes[$email] ?? null);

            $inscricao->setAttribute(
                'eh_duplicata',
                $idMaisRecente !== null && $idMaisRecente !== (int) $inscricao->id
            );
        }
    }

    public function precisaGerarNovoPix(int $quantidadeAtual, float $valorAtual): bool
    {
        if ($this->pix_idfpix === null) {
            return true;
        }

        if ($this->temIsencaoPendente()) {
            return false;
        }

        if ($this->temSolicitacaoIsencaoDecidida() && $this->prazoPagamentoExpirado()) {
            return false;
        }

        if ($this->pix_status === 'Expirado') {
            return true;
        }

        if ((int) $this->pix_quantidade_disciplinas !== $quantidadeAtual) {
            return true;
        }

        if ($this->pix_valor !== null && round((float) $this->pix_valor, 2) !== round($valorAtual, 2)) {
            return true;
        }

        return false;
    }

    public function marcarTodasDisciplinasPagas(): void
    {
        if (! is_array($this->pagamentos_disciplinas)) {
            return;
        }

        $pagamentos = [];
        foreach (array_keys($this->pagamentos_disciplinas) as $slot) {
            $pagamentos[$slot] = PagamentoDisciplinaStatus::Pago->value;
        }

        $this->pagamentos_disciplinas = $pagamentos;
    }

    public function limparPix(): void
    {
        $this->pix_idfpix = null;
        $this->pix_status = null;
        $this->pix_valor = null;
        $this->pix_quantidade_disciplinas = null;
        $this->pix_qr_code = null;
        $this->pix_gerado_em = null;
        $this->pix_pago_em = null;
    }
}
