<?php

namespace App\Http\Controllers;

use App\Enums\AceiteInscricaoStatus;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\ResumoAprovacaoInscricao;
use App\Models\AceiteInscricao;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use App\Services\FilaOperacionalService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * @phpstan-type MetricaDashboard array{rotulo: string, valor: int|string, detalhe: ?string, destaque: bool}
 * @phpstan-type AtalhoDashboard array{rotulo: string, url: string, principal: bool}
 * @phpstan-type SecaoDashboard array{titulo: string, descricao: string, periodo: ?string, periodo_status: ?string, aviso: ?string, metricas: list<MetricaDashboard>, atalhos: list<AtalhoDashboard>}
 */
class DashboardController extends Controller
{
    public function __construct(private readonly FilaOperacionalService $filaService) {}

    public function index(Request $request): View
    {
        $usuario = $request->user();

        if (! $usuario instanceof User) {
            abort(403);
        }

        $secoes = [];

        if ($usuario->isAdmin()) {
            $secoes[] = $this->secaoAdmin();
        }

        if ($usuario->canAccessSecretaria()) {
            $secoes[] = $this->secaoSecretaria($this->periodoEmFoco());
        }

        if ($usuario->canAccessProfessor()) {
            $secoes[] = $this->secaoProfessor($usuario, Periodo::ativoParaAnaliseProfessor());
        }

        return view('dashboard', [
            'usuario' => $usuario,
            'secoes' => $secoes,
        ]);
    }

    /**
     * @return SecaoDashboard
     */
    private function secaoAdmin(): array
    {
        $resumoFila = $this->filaService->resumo();

        return [
            'titulo' => 'Administração',
            'descricao' => 'Indicadores operacionais e atalhos do painel administrativo.',
            'periodo' => null,
            'periodo_status' => null,
            'aviso' => null,
            'metricas' => [
                [
                    'rotulo' => 'Usuários',
                    'valor' => User::query()->count(),
                    'detalhe' => 'contas cadastradas',
                    'destaque' => false,
                ],
                [
                    'rotulo' => 'Períodos',
                    'valor' => Periodo::query()->count(),
                    'detalhe' => 'cadastrados',
                    'destaque' => false,
                ],
                [
                    'rotulo' => 'Jobs falhados',
                    'valor' => $resumoFila['falhas'],
                    'detalhe' => 'aguardando intervenção',
                    'destaque' => $resumoFila['falhas'] > 0,
                ],
                [
                    'rotulo' => 'Jobs pendentes',
                    'valor' => $resumoFila['pendentes'],
                    'detalhe' => 'na fila de processamento',
                    'destaque' => false,
                ],
            ],
            'atalhos' => [
                [
                    'rotulo' => 'Abrir painel administrativo',
                    'url' => url('/admin'),
                    'principal' => true,
                ],
                [
                    'rotulo' => 'Ver jobs falhados',
                    'url' => url('/admin/failed-jobs'),
                    'principal' => false,
                ],
                [
                    'rotulo' => 'Ver logs do sistema',
                    'url' => url('/admin/logs-sistema'),
                    'principal' => false,
                ],
            ],
        ];
    }

    /**
     * @return SecaoDashboard
     */
    private function secaoSecretaria(?Periodo $periodo): array
    {
        $periodoId = $periodo?->id;
        $inscricoes = 0;
        $pendentesSecretaria = 0;
        $aguardandoProfessor = 0;
        $pagamentosEmAberto = 0;
        $aceitesPendentes = 0;

        if ($periodoId !== null) {
            $base = $this->inscricoesDoPeriodo($periodoId);

            $inscricoes = (clone $base)->count();
            $pendentesSecretaria = (clone $base)
                ->filtrarResumoSecretaria(ResumoAprovacaoInscricao::Pendente)
                ->count();
            $aguardandoProfessor = (clone $base)->comAnaliseProfessorPendente()->count();
            $pagamentosEmAberto = (clone $base)->comPagamentoEmAberto()->count();

            if ((bool) config('aceite.habilitado', false)) {
                $aceitesPendentes = AceiteInscricao::query()
                    ->where('periodo_id', $periodoId)
                    ->where('status', AceiteInscricaoStatus::Pendente->value)
                    ->count();
            }
        }

        $parametrosPeriodo = $periodoId !== null ? ['periodo_id' => $periodoId] : [];

        $metricas = [
            [
                'rotulo' => 'Inscrições no período',
                'valor' => $inscricoes,
                'detalhe' => 'concluídas',
                'destaque' => false,
            ],
            [
                'rotulo' => 'Pendentes na Secretaria',
                'valor' => $pendentesSecretaria,
                'detalhe' => 'aguardando análise',
                'destaque' => $pendentesSecretaria > 0,
            ],
            [
                'rotulo' => 'Aguardando professor',
                'valor' => $aguardandoProfessor,
                'detalhe' => 'análise pendente',
                'destaque' => false,
            ],
            [
                'rotulo' => 'Pagamentos em aberto',
                'valor' => $pagamentosEmAberto,
                'detalhe' => 'pagamento/isenção',
                'destaque' => $pagamentosEmAberto > 0,
            ],
        ];

        if ((bool) config('aceite.habilitado', false)) {
            $metricas[] = [
                'rotulo' => 'Aceites pendentes',
                'valor' => $aceitesPendentes,
                'detalhe' => 'convites aguardando resposta',
                'destaque' => $aceitesPendentes > 0,
            ];
        }

        $atalhos = [
            [
                'rotulo' => 'Central da Secretaria',
                'url' => route('secretaria'),
                'principal' => true,
            ],
            [
                'rotulo' => 'Ver inscrições',
                'url' => route('inscricoes.index', $parametrosPeriodo),
                'principal' => false,
            ],
            [
                'rotulo' => 'Ver pagamentos',
                'url' => route('secretaria.pagamentos.index', $parametrosPeriodo),
                'principal' => false,
            ],
            [
                'rotulo' => 'Ver períodos',
                'url' => route('periodo.index'),
                'principal' => false,
            ],
            [
                'rotulo' => 'Ver disciplinas ofertadas',
                'url' => route('disciplina-ofertada.index'),
                'principal' => false,
            ],
        ];

        if ((bool) config('aceite.habilitado', false)) {
            $atalhos[] = [
                'rotulo' => 'Ver aceites',
                'url' => route('secretaria.aceites.index', $parametrosPeriodo),
                'principal' => false,
            ];
        }

        return [
            'titulo' => 'Secretaria',
            'descricao' => 'Acompanhe inscrições, pagamentos, períodos e disciplinas ofertadas.',
            'periodo' => $periodo?->nomeExibicao(),
            'periodo_status' => $periodo?->statusAtual()->label(),
            'aviso' => $periodo === null ? 'Nenhum período cadastrado ou em andamento.' : null,
            'metricas' => $metricas,
            'atalhos' => $atalhos,
        ];
    }

    /**
     * @return SecaoDashboard
     */
    private function secaoProfessor(User $usuario, ?Periodo $periodo): array
    {
        $periodoId = $periodo?->id;
        $inscricoesAvaliaveis = 0;
        $avaliacoesPendentes = 0;
        $disciplinas = 0;

        if ($periodoId !== null) {
            $inscricoesAvaliaveis = Inscricao::query()
                ->where('etapa_concluida', '>=', 3)
                ->where('periodo_id', $periodoId)
                ->avaliavelPeloProfessor($usuario)
                ->count();

            $avaliacoesPendentes = $this->contarAvaliacoesPendentesProfessor($usuario, $periodoId);

            $disciplinas = DisciplinaOfertada::query()
                ->where('periodo_id', $periodoId)
                ->when(! $usuario->isAdmin(), fn (Builder $q) => $q->responsavelPor($usuario))
                ->count();
        }

        return [
            'titulo' => 'Professor',
            'descricao' => 'Acompanhe as inscrições e avaliações do período de análise dos professores.',
            'periodo' => $periodo?->nomeExibicao(),
            'periodo_status' => $periodo?->statusAtual()->label(),
            'aviso' => $periodo === null
                ? 'Nenhum período de análise dos professores está ativo no momento.'
                : null,
            'metricas' => [
                [
                    'rotulo' => 'Inscrições para avaliar',
                    'valor' => $inscricoesAvaliaveis,
                    'detalhe' => 'no período ativo',
                    'destaque' => false,
                ],
                [
                    'rotulo' => 'Avaliações pendentes',
                    'valor' => $avaliacoesPendentes,
                    'detalhe' => 'aguardando decisão',
                    'destaque' => $avaliacoesPendentes > 0,
                ],
                [
                    'rotulo' => $usuario->isAdmin() ? 'Disciplinas ofertadas' : 'Minhas disciplinas',
                    'valor' => $disciplinas,
                    'detalhe' => 'no período ativo',
                    'destaque' => false,
                ],
            ],
            'atalhos' => [
                [
                    'rotulo' => 'Central do Professor',
                    'url' => route('professor'),
                    'principal' => true,
                ],
                [
                    'rotulo' => 'Ver inscrições para avaliação',
                    'url' => route('professor.inscricoes.index'),
                    'principal' => false,
                ],
            ],
        ];
    }

    private function periodoEmFoco(): ?Periodo
    {
        return Periodo::emAndamento()
            ?? Periodo::query()
                ->orderByDesc('ano')
                ->orderByDesc('semestre')
                ->orderByDesc('id')
                ->first();
    }

    /**
     * @return Builder<Inscricao>
     */
    private function inscricoesDoPeriodo(int $periodoId): Builder
    {
        return Inscricao::query()
            ->where('periodo_id', $periodoId)
            ->where('etapa_concluida', '>=', 3);
    }

    private function contarAvaliacoesPendentesProfessor(User $usuario, int $periodoId): int
    {
        $base = Inscricao::query()
            ->where('etapa_concluida', '>=', 3)
            ->where('periodo_id', $periodoId);

        if ($usuario->isAdmin()) {
            return $base
                ->filtrarResumoProfessor(ResumoAprovacaoInscricao::Pendente)
                ->count();
        }

        $disciplinasDoProfessor = DisciplinaOfertada::query()
            ->responsavelPor($usuario)
            ->select('id');

        $slots = [
            ['disciplina_obrigatoria_id', 'aprovacao_obrigatoria_secretaria', 'aprovacao_obrigatoria_professor'],
            ['disciplina_opcional_1_id', 'aprovacao_opcional_1_secretaria', 'aprovacao_opcional_1_professor'],
            ['disciplina_opcional_2_id', 'aprovacao_opcional_2_secretaria', 'aprovacao_opcional_2_professor'],
        ];

        return $base->where(function (Builder $query) use ($slots, $disciplinasDoProfessor): void {
            foreach ($slots as [$campoDisciplina, $campoSecretaria, $campoProfessor]) {
                $query->orWhere(function (Builder $slot) use ($campoDisciplina, $campoSecretaria, $campoProfessor, $disciplinasDoProfessor): void {
                    $slot->whereNotNull($campoDisciplina)
                        ->whereIn($campoDisciplina, $disciplinasDoProfessor)
                        ->where($campoSecretaria, AprovacaoSecretariaDisciplina::Aprovado->value)
                        ->whereNull($campoProfessor);
                });
            }
        })->count();
    }
}
