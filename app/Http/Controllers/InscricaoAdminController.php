<?php

namespace App\Http\Controllers;

use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\InscricaoStatus;
use App\Enums\ResumoAprovacaoInscricao;
use App\Enums\ResumoPagamentoInscricao;
use App\Http\Controllers\Concerns\DownloadsInscricaoPdf;
use App\Http\Controllers\Concerns\RedirecionaParaShowInscricao;
use App\Http\Requests\AprovarDisciplinaSecretariaRequest;
use App\Http\Requests\AprovarInscricoesEmBlocoSecretariaRequest;
use App\Http\Requests\ReprovarInscricaoSecretariaRequest;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Services\AceiteInscricaoService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @phpstan-type FiltrosListagemAdmin array{
 *     search: string,
 *     periodoId: int,
 *     todosPeriodos: bool,
 *     aguardandoSelecaoPeriodo: bool,
 *     disciplinas: Collection<int, DisciplinaOfertada>,
 *     disciplinaId: int,
 *     filtroAprovacao: string,
 *     filtroPagamento: string,
 *     limparFiltros: bool,
 * }
 * @phpstan-type FiltrosResolvidos array{
 *     search: string,
 *     periodoId: int,
 *     periodoInformado: bool,
 *     todosPeriodos: bool,
 *     aguardandoSelecaoPeriodo: bool,
 *     disciplinaId: int,
 *     filtroAprovacao: string,
 *     filtroPagamento: string,
 * }
 */
class InscricaoAdminController extends Controller
{
    use DownloadsInscricaoPdf;
    use RedirecionaParaShowInscricao;

    public function index(Request $request): View
    {
        $filtros = $this->resolverFiltros($request);

        $periodoAtivo = Periodo::emAndamento();

        $limparFiltros = $filtros['search'] !== ''
            || $filtros['disciplinaId'] > 0
            || $filtros['filtroAprovacao'] !== ''
            || $filtros['filtroPagamento'] !== ''
            || ($filtros['periodoInformado'] && $filtros['periodoId'] !== ($periodoAtivo->id ?? 0));

        // Disciplinas do período selecionado: o filtro de disciplina depende do período.
        $disciplinas = DisciplinaOfertada::query()
            ->with('periodo')
            ->when($filtros['periodoId'] > 0, fn (Builder $q) => $q->where('periodo_id', $filtros['periodoId']))
            ->orderByDesc('periodo_id')
            ->orderBy('departamento')
            ->orderBy('codigo')
            ->get();

        $inscricoes = $this->consultarListagem($filtros)
            ->with(['periodo', 'disciplinaObrigatoria', 'disciplinaOpcional1', 'disciplinaOpcional2', 'solicitacaoIsencao'])
            ->paginate(20)
            ->withQueryString();
        Inscricao::atribuirFlagDuplicataPorEmail($inscricoes);

        $periodos = Periodo::query()
            ->orderByDesc('ano')
            ->orderByDesc('semestre')
            ->get();

        $periodoSelecionado = $filtros['periodoId'] > 0
            ? $periodos->firstWhere('id', $filtros['periodoId'])
            : null;

        return view('inscricao.admin.index', compact(
            'inscricoes',
            'periodos',
            'disciplinas',
            'limparFiltros',
        ) + [
            'search' => $filtros['search'],
            'periodoId' => $filtros['periodoId'],
            'todosPeriodos' => $filtros['todosPeriodos'],
            'aguardandoSelecaoPeriodo' => $filtros['aguardandoSelecaoPeriodo'],
            'disciplinaId' => $filtros['disciplinaId'],
            'filtroAprovacao' => $filtros['filtroAprovacao'],
            'filtroPagamento' => $filtros['filtroPagamento'],
            'analiseAberta' => $periodoSelecionado?->analiseSecretariaAberta() ?? false,
        ]);
    }

    /**
     * Resolve os parâmetros de filtro da listagem (aliases legados incluídos),
     * normalizando período e disciplina como o select exibiria.
     *
     * @return FiltrosResolvidos
     */
    private function resolverFiltros(Request $request): array
    {
        $search = trim($request->string('q')->toString());
        $disciplinaId = $request->integer('disciplina_id');
        $filtroAprovacao = $request->string('aprovacao')->toString();

        // Valores canônicos: em_aberto, nao_pago, aguardando_isencao, quitado,
        // pago, isento, pago_ou_isento, nao_aplicavel. Aliases legados: "pendente"
        // (histórico de nao_pago) e "demais" (quitado + nao_aplicavel).
        $filtroPagamento = match ($request->string('pagamento')->toString()) {
            'pendente', 'nao_pago' => 'nao_pago',
            'em_aberto' => 'em_aberto',
            'aguardando_isencao' => 'aguardando_isencao',
            'quitado' => 'quitado',
            'pago' => 'pago',
            'isento' => 'isento',
            'pago_ou_isento' => 'pago_ou_isento',
            'nao_aplicavel' => 'nao_aplicavel',
            'demais' => 'demais',
            default => '',
        };

        $periodoAtivo = Periodo::emAndamento();
        $periodoId = $request->integer('periodo_id');
        $periodoInformado = $request->has('periodo_id');
        $todosPeriodos = $periodoInformado && $periodoId <= 0;

        if (! $periodoInformado) {
            $periodoId = $periodoAtivo->id ?? 0;
        }

        $aguardandoSelecaoPeriodo = ! $periodoInformado && $periodoAtivo === null;

        // Disciplina fora do período selecionado é ignorada, como no reset do select.
        if ($disciplinaId > 0 && ! DisciplinaOfertada::query()
            ->when($periodoId > 0, fn (Builder $q) => $q->where('periodo_id', $periodoId))
            ->whereKey($disciplinaId)
            ->exists()) {
            $disciplinaId = 0;
        }

        return [
            'search' => $search,
            'periodoId' => $periodoId,
            'periodoInformado' => $periodoInformado,
            'todosPeriodos' => $todosPeriodos,
            'aguardandoSelecaoPeriodo' => $aguardandoSelecaoPeriodo,
            'disciplinaId' => $disciplinaId,
            'filtroAprovacao' => $filtroAprovacao,
            'filtroPagamento' => $filtroPagamento,
        ];
    }

    /**
     * Monta a consulta da listagem (sem paginação) na ordenação canônica
     * (concluido_em DESC, id DESC), reaproveitada pela navegação Anterior/Próxima.
     *
     * @param  FiltrosResolvidos  $filtros
     * @return Builder<Inscricao>
     */
    private function consultarListagem(array $filtros): Builder
    {
        $query = Inscricao::query()
            ->where('etapa_concluida', '>=', 3)
            ->orderByDesc('concluido_em')
            ->orderByDesc('id');

        if ($filtros['search'] !== '') {
            $query->where('nome_completo', 'like', '%'.$filtros['search'].'%');
        }

        if ($filtros['aguardandoSelecaoPeriodo']) {
            $query->whereRaw('1 = 0');
        } elseif ($filtros['periodoId'] > 0) {
            $query->where('periodo_id', $filtros['periodoId']);
        }

        if ($filtros['disciplinaId'] > 0) {
            $query->where(function (Builder $q) use ($filtros): void {
                $q->where('disciplina_obrigatoria_id', $filtros['disciplinaId'])
                    ->orWhere('disciplina_opcional_1_id', $filtros['disciplinaId'])
                    ->orWhere('disciplina_opcional_2_id', $filtros['disciplinaId']);
            });
        }

        match ($filtros['filtroAprovacao']) {
            'secretaria_pendente' => $query->filtrarResumoSecretaria(ResumoAprovacaoInscricao::Pendente),
            'secretaria_aprovada' => $query->filtrarResumoSecretaria(ResumoAprovacaoInscricao::Aprovada),
            'secretaria_reprovada' => $query->filtrarResumoSecretaria(ResumoAprovacaoInscricao::Reprovada),
            'professor_pendente' => $query->filtrarResumoProfessor(ResumoAprovacaoInscricao::Pendente),
            'professor_aprovada' => $query->filtrarResumoProfessor(ResumoAprovacaoInscricao::Aprovada),
            'professor_reprovada' => $query->filtrarResumoProfessor(ResumoAprovacaoInscricao::Reprovada),
            default => null,
        };

        match ($filtros['filtroPagamento']) {
            'em_aberto' => $query->comPagamentoEmAberto(),
            'nao_pago' => $query->filtrarResumoPagamento(ResumoPagamentoInscricao::NaoPago),
            'aguardando_isencao' => $query->filtrarResumoPagamento(ResumoPagamentoInscricao::AguardandoIsencao),
            'quitado' => $query->comPagamentoConcluido(),
            'pago' => $query->filtrarResumoPagamento(ResumoPagamentoInscricao::Pago),
            'isento' => $query->filtrarResumoPagamento(ResumoPagamentoInscricao::Isento),
            'pago_ou_isento' => $query->filtrarResumoPagamento(ResumoPagamentoInscricao::PagoOuIsento),
            'nao_aplicavel' => $query->semPagamentoAplicavel(),
            'demais' => $query->comPagamentoPagoOuNaoAplicavel(),
            default => null,
        };

        return $query;
    }

    /**
     * Vizinhas da inscrição na ordenação da listagem (concluido_em DESC, id DESC),
     * restritas aos filtros ativos. "anterior" é a linha acima (mais recente) e
     * "proxima" a linha abaixo (mais antiga); null nas pontas do conjunto.
     *
     * @return array{anterior: string|null, proxima: string|null}
     */
    private function vizinhasDaInscricao(Inscricao $inscricao, Request $request): array
    {
        $em = $inscricao->concluido_em;

        if ($em === null) {
            return ['anterior' => null, 'proxima' => null];
        }

        $filtros = $this->resolverFiltros($request);
        $contexto = $this->contextoListagem($request);

        $anterior = $this->consultarListagem($filtros)
            ->where(function (Builder $q) use ($em, $inscricao): void {
                $q->where('concluido_em', '>', $em)
                    ->orWhere(function (Builder $igual) use ($em, $inscricao): void {
                        $igual->where('concluido_em', $em)->where('id', '>', $inscricao->id);
                    });
            })
            // reorder(): descarta a ordenação DESC da listagem antes de
            // procurar a linha imediatamente acima (a mais próxima mais nova).
            ->reorder()
            ->orderBy('concluido_em')
            ->orderBy('id')
            ->first(['id']);

        $proxima = $this->consultarListagem($filtros)
            ->where(function (Builder $q) use ($em, $inscricao): void {
                $q->where('concluido_em', '<', $em)
                    ->orWhere(function (Builder $igual) use ($em, $inscricao): void {
                        $igual->where('concluido_em', $em)->where('id', '<', $inscricao->id);
                    });
            })
            ->reorder()
            ->orderByDesc('concluido_em')
            ->orderByDesc('id')
            ->first(['id']);

        return [
            'anterior' => $anterior === null
                ? null
                : route('inscricoes.show', array_merge(['inscricao' => $anterior->id], $contexto)),
            'proxima' => $proxima === null
                ? null
                : route('inscricoes.show', array_merge(['inscricao' => $proxima->id], $contexto)),
        ];
    }

    public function show(Inscricao $inscricao, Request $request): View
    {
        $inscricao->load([
            'periodo',
            'disciplinaObrigatoria',
            'disciplinaOpcional1',
            'disciplinaOpcional2',
            'solicitacaoIsencao.documentos',
            'solicitacaoIsencao.decididaPor',
            'aceiteInscricao.disciplinas',
        ]);
        Inscricao::atribuirFlagDuplicataPorEmail([$inscricao]);

        $vizinhas = $this->vizinhasDaInscricao($inscricao, $request);

        return view('inscricao.admin.show', compact('inscricao', 'vizinhas'));
    }

    public function relatorio(Request $request): StreamedResponse
    {
        $periodoId = max(0, $request->integer('periodo_id'));
        $search = trim($request->string('q')->toString());
        $status = $this->normalizarStatusRelatorio($request);

        $inscricoes = Inscricao::query()
            ->with([
                'periodo',
                'disciplinaObrigatoria',
                'disciplinaOpcional1',
                'disciplinaOpcional2',
                'solicitacaoIsencao',
            ])
            ->where('etapa_concluida', '>=', 3)
            ->when($periodoId > 0, fn (Builder $q) => $q->where('periodo_id', $periodoId))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('nome_completo', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->when($status === 'aprovados', fn (Builder $q) => $q->comDisciplinaAprovadaPeloProfessor())
            ->when($status === 'todos', fn (Builder $q) => $q)
            ->when($status === 'em_analise', fn (Builder $q) => $q->where('status', InscricaoStatus::Inscrito->value))
            ->when($status === 'aprovado_secretaria', fn (Builder $q) => $q->where('status', InscricaoStatus::AprovadoSecretaria->value))
            ->when($status === 'reprovado_secretaria', fn (Builder $q) => $q->where('status', InscricaoStatus::ReprovadoSecretaria->value))
            ->when($status === 'aprovado_professor', fn (Builder $q) => $q->where('status', InscricaoStatus::AprovadoProfessor->value))
            ->when($status === 'reprovado_professor', fn (Builder $q) => $q->where('status', InscricaoStatus::ReprovadoProfessor->value))
            ->when($status === 'inscrito', fn (Builder $q) => $q->where('status', InscricaoStatus::Inscrito->value))
            ->when($status === 'secretaria_pendente', fn (Builder $q) => $q->filtrarResumoSecretaria(ResumoAprovacaoInscricao::Pendente))
            ->when($status === 'secretaria_aprovada', fn (Builder $q) => $q->filtrarResumoSecretaria(ResumoAprovacaoInscricao::Aprovada))
            ->when($status === 'secretaria_reprovada', fn (Builder $q) => $q->filtrarResumoSecretaria(ResumoAprovacaoInscricao::Reprovada))
            ->when($status === 'professor_pendente', fn (Builder $q) => $q->filtrarResumoProfessor(ResumoAprovacaoInscricao::Pendente))
            ->when($status === 'professor_aprovada', fn (Builder $q) => $q->filtrarResumoProfessor(ResumoAprovacaoInscricao::Aprovada))
            ->when($status === 'professor_reprovada', fn (Builder $q) => $q->filtrarResumoProfessor(ResumoAprovacaoInscricao::Reprovada))
            ->orderBy('nome_completo')
            ->orderBy('id')
            ->get();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($status === 'aprovados' ? 'Aprovados' : 'Inscrições');

        $headers = [
            // Mais relevantes para colocar no sistema USP (primeiro)
            'ID inscrição',
            'Período',
            'Nome completo',
            'E-mail',
            'Aluno USP',
            'Nº USP',
            // Documentos / dados pessoais chave
            'CPF',
            'RG / RNE / RNM',
            'Passaporte',
            'Telefone / Celular',
            // Disciplinas aprovadas em ambas as etapas (explícito e claro)
            'Disciplina obrigatória aprovada (secretaria+professor)',
            'Opcional 1 aprovada (secretaria+professor)',
            'Opcional 2 aprovada (secretaria+professor)',
            'Disciplinas aprovadas (resumido)',
            // Situações / resumo
            'Pagamento (resumo)',
            'Tem solicitação de isenção?',
            'Status solicitação de isenção',
            // Demais informações
            'Data de nascimento',
            'Nacionalidade',
            'País de nascimento',
            'Estado de nascimento',
            'Município / Província',
            'Concluída em',
            'Gênero',
            'Nome da mãe',
            'Endereço completo',
            'CEP',
            'Unidade USP',
            'Tipo de cadastro (etapa 2)',
            'Pós-graduação externa à USP',
            'Nome do programa externo',
            'Formado na graduação USP',
            'Curso na USP anteriormente',
            'Estrangeiro',
            'Órgão expedidor',
            'Estado de expedição',
            'Data de expedição',
            'Visto Estudante ou Mercosul (texto)',
            'Perfil do candidato',
            'Status da inscrição',
        ];

        $sheet->fromArray($headers, null, 'A1');

        $row = 2;
        foreach ($inscricoes as $inscricao) {
            $aprovadasPorAmbos = [];
            foreach (Inscricao::SLOTS_DISCIPLINA as $slot) {
                $disciplina = $this->disciplinaAprovadaPorAmbosNoSlot($inscricao, $slot);

                if ($disciplina !== null) {
                    $aprovadasPorAmbos[] = [
                        'slot' => $slot,
                        'disciplina' => $disciplina,
                    ];
                }
            }

            if ($status === 'aprovados' && $aprovadasPorAmbos === []) {
                continue;
            }

            $dados = is_array($inscricao->dados_etapa_2) ? $inscricao->dados_etapa_2 : [];

            $getDados = function (string $chave) use ($dados): string {
                if (! array_key_exists($chave, $dados)) {
                    return '';
                }

                $valor = $dados[$chave];

                if (is_bool($valor)) {
                    return $valor ? 'Sim' : 'Não';
                }

                if ($valor === null) {
                    return '';
                }

                if (is_array($valor)) {
                    $json = json_encode($valor, JSON_UNESCAPED_UNICODE);

                    return $json === false ? '' : $json;
                }

                if (is_scalar($valor)) {
                    $str = trim((string) $valor);
                    if ($str === 'sim') {
                        return 'Sim';
                    }
                    if ($str === 'nao') {
                        return 'Não';
                    }

                    return $str;
                }

                return '';
            };

            $periodoLabel = '';
            if ($inscricao->relationLoaded('periodo') && $inscricao->periodo) {
                $periodoLabel = $inscricao->periodo->nomeExibicao();
            } elseif ($inscricao->periodo_id && $inscricao->periodo) {
                $periodoLabel = $inscricao->periodo->nomeExibicao();
            }

            $solicitacaoIsencao = $inscricao->solicitacaoIsencao;
            $temIsencao = $solicitacaoIsencao !== null;
            $statusIsencao = $solicitacaoIsencao?->status?->label() ?? '';

            $mapAprovadasPorSlot = [
                'obrigatoria' => null,
                'opcional_1' => null,
                'opcional_2' => null,
            ];
            foreach ($aprovadasPorAmbos as $item) {
                $mapAprovadasPorSlot[$item['slot']] = $item['disciplina'];
            }

            $formatDisciplinaAprovada = fn (?DisciplinaOfertada $disciplina): string => $disciplina === null
                ? ''
                : $disciplina->codigo_completo.' '.$disciplina->nome;

            $slotLabels = [
                'obrigatoria' => 'obrigatória',
                'opcional_1' => 'opcional 1',
                'opcional_2' => 'opcional 2',
            ];
            $resumido = [];
            foreach ($aprovadasPorAmbos as $item) {
                $disciplina = $item['disciplina'];
                $slotLabel = $slotLabels[$item['slot']];
                $resumido[] = $disciplina->codigo_completo.' '.$disciplina->nome.' ('.$slotLabel.')';
            }

            $resumoPagamento = $inscricao->resumoPagamento();

            $linha = [
                $inscricao->id,
                $periodoLabel,
                $inscricao->nome_completo ?? '',
                $inscricao->email ?? '',
                $inscricao->aluno_usp ? 'Sim' : 'Não',
                $inscricao->numero_usp ?? '',
                $getDados('cpf'),
                $getDados('rg_rne_rnm'),
                $getDados('passaporte'),
                $getDados('telefone'),
                $formatDisciplinaAprovada($mapAprovadasPorSlot['obrigatoria']),
                $formatDisciplinaAprovada($mapAprovadasPorSlot['opcional_1']),
                $formatDisciplinaAprovada($mapAprovadasPorSlot['opcional_2']),
                implode('; ', $resumido),
                $resumoPagamento->label(),
                $temIsencao ? 'Sim' : 'Não',
                $statusIsencao,
                $getDados('data_nascimento'),
                $getDados('nacionalidade'),
                $getDados('pais_nascimento'),
                $getDados('estado_nascimento'),
                $getDados('municipio_provincia'),
                $inscricao->concluido_em?->format('d/m/Y H:i') ?? '',
                $getDados('genero'),
                $getDados('nome_mae'),
                $getDados('endereco_completo'),
                $getDados('cep'),
                $getDados('unidade'),
                $getDados('tipo'),
                $getDados('pos_graduacao_externo'),
                $getDados('nome_programa_externo'),
                $getDados('formado_graduacao_usp'),
                $getDados('curso_usp_anterior'),
                $getDados('estrangeiro'),
                $getDados('orgao_expedidor'),
                $getDados('estado_expedicao'),
                $getDados('data_expedicao'),
                $getDados('visto_estudante_mercosul'),
                $inscricao->perfilEfetivo()->label(),
                $inscricao->statusLabel(),
            ];

            $sheet->fromArray($linha, null, 'A'.$row);
            $row++;
        }

        $lastColumnIndex = count($headers);
        $lastColumn = Coordinate::stringFromColumnIndex($lastColumnIndex);
        for ($columnIndex = 1; $columnIndex <= $lastColumnIndex; $columnIndex++) {
            $column = Coordinate::stringFromColumnIndex($columnIndex);
            $sheet->getColumnDimension($column)->setAutoSize(true);
            $sheet->getColumnDimension($column)->setWidth($sheet->getColumnDimension($column)->getWidth() + 2);
        }
        $sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true);
        $sheet->getStyle('A1:'.$lastColumn.'1')->getAlignment()->setWrapText(true);
        $sheet->getDefaultRowDimension()->setRowHeight(-1);

        $prefixoArquivo = $status === 'aprovados' ? 'relatorio-aprovados' : 'relatorio-inscricoes';
        $filename = $prefixoArquivo.'-'.now()->format('Y-m-d-His').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function download(Inscricao $inscricao, string $campo): StreamedResponse
    {
        return $this->streamInscricaoPdf($inscricao, $campo);
    }

    public function visualizar(Inscricao $inscricao, string $campo): StreamedResponse
    {
        return $this->visualizarInscricaoPdf($inscricao, $campo);
    }

    public function aprovarEmBlocoSecretaria(
        AprovarInscricoesEmBlocoSecretariaRequest $request,
        AceiteInscricaoService $aceiteService,
    ): RedirectResponse {
        /** @var list<int> $ids */
        $ids = $request->validated('inscricoes');

        $inscricoes = Inscricao::query()
            ->with('periodo')
            ->whereIn('id', $ids)
            ->where('etapa_concluida', '>=', 3)
            ->get();

        if ($inscricoes->contains(fn (Inscricao $inscricao): bool => ! ($inscricao->periodo?->analiseSecretariaAberta() ?? false))) {
            return redirect()->route('inscricoes.index', $request->only([
                'q',
                'periodo_id',
                'disciplina_id',
                'aprovacao',
                'pagamento',
                'page',
            ]))->withErrors([
                'aprovacao' => 'A aprovação só pode ser feita durante o período de análise da Secretaria.',
            ]);
        }

        $inscricoesAtualizadas = 0;
        $disciplinasAprovadas = 0;
        $semAlteracao = 0;
        $disciplinasBloqueadasPorPagamento = 0;

        foreach ($inscricoes as $inscricao) {
            $aprovadas = $inscricao->aprovarTodasDisciplinasPelaSecretaria();
            $aceiteService->sincronizarDecisoesComAprovacoes($inscricao);

            foreach ($inscricao->disciplinasParaAprovacaoSecretaria() as $item) {
                if (
                    $inscricao->aprovacaoSecretariaParaSlot($item['slot']) !== AprovacaoSecretariaDisciplina::Aprovado
                    && $inscricao->pagamentoEmAbertoNoSlot($item['slot'])
                ) {
                    $disciplinasBloqueadasPorPagamento++;
                }
            }

            if ($aprovadas > 0) {
                $inscricoesAtualizadas++;
                $disciplinasAprovadas += $aprovadas;
            } else {
                $semAlteracao++;
            }
        }

        $redirect = redirect()->route('inscricoes.index', $request->only([
            'q',
            'periodo_id',
            'disciplina_id',
            'aprovacao',
            'pagamento',
            'page',
        ]));

        if ($inscricoesAtualizadas === 0) {
            $mensagemErro = $disciplinasBloqueadasPorPagamento > 0
                ? 'Nenhuma disciplina foi aprovada: as disciplinas pendentes estão com pagamento ou isenção em aberto.'
                : 'Nenhuma disciplina pendente foi aprovada nas inscrições selecionadas.';

            return $redirect->withErrors([
                'aprovacao' => $mensagemErro,
            ]);
        }

        $mensagem = $inscricoesAtualizadas === 1
            ? '1 inscrição teve disciplinas aprovadas pela secretaria'
            : "{$inscricoesAtualizadas} inscrições tiveram disciplinas aprovadas pela secretaria";

        $mensagem .= " ({$disciplinasAprovadas} disciplina(s) no total).";

        if ($semAlteracao > 0) {
            $mensagem .= " {$semAlteracao} inscrição(ões) selecionada(s) não tinham disciplinas liberadas para aprovação.";
        }

        if ($disciplinasBloqueadasPorPagamento > 0) {
            $mensagem .= " {$disciplinasBloqueadasPorPagamento} disciplina(s) mantida(s) pendente(s) por pagamento ou isenção em aberto.";
        }

        $idsNaoEncontrados = count($ids) - $inscricoes->count();
        if ($idsNaoEncontrados > 0) {
            $mensagem .= " {$idsNaoEncontrados} seleção(ões) ignorada(s) (inscrição inexistente ou não concluída).";
        }

        return $redirect->with('success', $mensagem);
    }

    public function aprovarDisciplinaSecretaria(
        AprovarDisciplinaSecretariaRequest $request,
        Inscricao $inscricao,
        AceiteInscricaoService $aceiteService,
    ): RedirectResponse {
        if ($erroAnalise = $this->redirecionarSeAnaliseFechada($inscricao, $request)) {
            return $erroAnalise;
        }

        if ($inscricao->etapa_concluida < 3) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors(['aprovacao' => 'A inscrição ainda não foi concluída pelo candidato.']);
        }

        $slot = $request->string('disciplina')->toString();
        $grupo = $request->string('grupo')->toString();

        if ($grupo !== '') {
            if ($inscricao->disciplinasParaAprovacaoSecretariaNoGrupo($grupo) === []) {
                return redirect()
                    ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                    ->withErrors(['aprovacao' => 'Não há disciplinas neste bloco.']);
            }

            if ($inscricao->temPagamentoEmAbertoNoGrupo($grupo)) {
                return redirect()
                    ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                    ->withErrors(['aprovacao' => 'Não é possível aprovar este bloco enquanto houver pagamento ou isenção pendente.']);
            }

            $aprovadas = $inscricao->aprovarDisciplinasPelaSecretariaNoGrupo($grupo);
            $aceiteService->sincronizarDecisoesComAprovacoes($inscricao);

            if ($aprovadas === 0) {
                return redirect()
                    ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                    ->with('info', 'Todas as disciplinas deste bloco já estão aprovadas pela secretaria.');
            }

            $descricaoGrupo = $grupo === Inscricao::GRUPO_DISCIPLINAS_COM_TAXA ? 'com taxa' : 'sem taxa';

            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->with('success', "{$aprovadas} disciplina(s) {$descricaoGrupo} aprovada(s) pela secretaria.");
        }

        if ($slot === '') {
            if ($inscricao->temPagamentoEmAbertoNoGrupo(Inscricao::GRUPO_DISCIPLINAS_COM_TAXA)) {
                return redirect()
                    ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                    ->withErrors(['aprovacao' => 'Não é possível aprovar a inscrição enquanto houver pagamento ou isenção pendente.']);
            }

            if ($inscricao->resumoAprovacaoSecretaria() === ResumoAprovacaoInscricao::Aprovada) {
                return redirect()
                    ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                    ->with('info', 'Esta inscrição já está aprovada pela secretaria.');
            }

            $inscricao->aprovarPelaSecretaria();
            $aceiteService->sincronizarDecisoesComAprovacoes($inscricao);

            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->with('success', 'Inscrição aprovada pela secretaria.');
        }

        $disciplinaId = match ($slot) {
            'obrigatoria' => $inscricao->disciplina_obrigatoria_id,
            'opcional_1' => $inscricao->disciplina_opcional_1_id,
            'opcional_2' => $inscricao->disciplina_opcional_2_id,
            default => null,
        };

        if ($disciplinaId === null) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors(['aprovacao' => 'Esta disciplina não está vinculada à inscrição.']);
        }

        if ($inscricao->pagamentoEmAbertoNoSlot($slot)) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors(['aprovacao' => 'Não é possível aprovar esta disciplina enquanto seu pagamento ou isenção estiver pendente.']);
        }

        if ($inscricao->aprovacaoSecretariaParaSlot($slot) === AprovacaoSecretariaDisciplina::Aprovado) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->with('info', 'Esta disciplina já está aprovada pela secretaria.');
        }

        $inscricao->marcarDisciplinaAprovadaPelaSecretaria($slot);
        $aceiteService->sincronizarDecisoesComAprovacoes($inscricao);

        $inscricao->load([
            'disciplinaObrigatoria',
            'disciplinaOpcional1',
            'disciplinaOpcional2',
        ]);

        $codigo = match ($slot) {
            'obrigatoria' => $inscricao->disciplinaObrigatoria?->codigo_completo,
            'opcional_1' => $inscricao->disciplinaOpcional1?->codigo_completo,
            'opcional_2' => $inscricao->disciplinaOpcional2?->codigo_completo,
            default => null,
        };

        return redirect()
            ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
            ->with('success', "Disciplina {$codigo} aprovada pela secretaria.");
    }

    public function reprovarDisciplinaSecretaria(
        ReprovarInscricaoSecretariaRequest $request,
        Inscricao $inscricao,
        AceiteInscricaoService $aceiteService,
    ): RedirectResponse {
        if ($erroAnalise = $this->redirecionarSeAnaliseFechada($inscricao, $request)) {
            return $erroAnalise;
        }

        if ($inscricao->etapa_concluida < 3) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors(['aprovacao' => 'A inscrição ainda não foi concluída pelo candidato.']);
        }

        $slot = $request->string('disciplina')->toString();
        $justificativa = $request->string('justificativa')->toString();

        if ($slot === '') {
            $jaReprovada = $inscricao->resumoAprovacaoSecretaria() === ResumoAprovacaoInscricao::Reprovada;

            $inscricao->reprovarPelaSecretaria($justificativa);
            $aceiteService->sincronizarDecisoesComAprovacoes($inscricao);

            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->with('success', $jaReprovada
                    ? 'Reprovação atualizada pela secretaria.'
                    : 'Inscrição reprovada pela secretaria.');
        }

        $disciplinaId = match ($slot) {
            'obrigatoria' => $inscricao->disciplina_obrigatoria_id,
            'opcional_1' => $inscricao->disciplina_opcional_1_id,
            'opcional_2' => $inscricao->disciplina_opcional_2_id,
            default => null,
        };

        if ($disciplinaId === null) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors(['aprovacao' => 'Esta disciplina não está vinculada à inscrição.']);
        }

        if ($inscricao->aprovacaoSecretariaParaSlot($slot) === AprovacaoSecretariaDisciplina::Reprovado) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->with('info', 'Esta disciplina já está reprovada pela secretaria.');
        }

        $inscricao->marcarDisciplinaReprovadaPelaSecretaria($slot, $justificativa);
        $aceiteService->sincronizarDecisoesComAprovacoes($inscricao);

        $inscricao->load([
            'disciplinaObrigatoria',
            'disciplinaOpcional1',
            'disciplinaOpcional2',
        ]);

        $codigo = match ($slot) {
            'obrigatoria' => $inscricao->disciplinaObrigatoria?->codigo_completo,
            'opcional_1' => $inscricao->disciplinaOpcional1?->codigo_completo,
            'opcional_2' => $inscricao->disciplinaOpcional2?->codigo_completo,
            default => null,
        };

        return redirect()
            ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
            ->with('success', "Disciplina {$codigo} reprovada pela secretaria.");
    }

    private function redirecionarSeAnaliseFechada(Inscricao $inscricao, Request $request): ?RedirectResponse
    {
        if ($inscricao->periodo?->analiseSecretariaAberta()) {
            return null;
        }

        return redirect()
            ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
            ->withErrors(['aprovacao' => 'A aprovação só pode ser feita durante o período de análise da Secretaria.']);
    }

    private function normalizarStatusRelatorio(Request $request): string
    {
        $status = $request->string('status')->toString();
        if ($status === '' && $request->filled('aprovacao')) {
            $status = $request->string('aprovacao')->toString();
        }

        return match ($status) {
            '', 'aprovados', 'aprovado' => 'aprovados',
            'todos' => 'todos',
            'em_analise', 'inscrito' => $status === 'inscrito' ? 'inscrito' : 'em_analise',
            'aprovado_secretaria', 'secretaria_aprovada' => $status === 'secretaria_aprovada' ? 'secretaria_aprovada' : 'aprovado_secretaria',
            'reprovado_secretaria', 'secretaria_reprovada' => $status === 'secretaria_reprovada' ? 'secretaria_reprovada' : 'reprovado_secretaria',
            'aprovado_professor', 'professor_aprovada' => $status === 'professor_aprovada' ? 'professor_aprovada' : 'aprovado_professor',
            'reprovado_professor', 'professor_reprovada' => $status === 'professor_reprovada' ? 'professor_reprovada' : 'reprovado_professor',
            'secretaria_pendente', 'professor_pendente' => $status,
            default => 'aprovados',
        };
    }

    private function disciplinaAprovadaPorAmbosNoSlot(
        Inscricao $inscricao,
        string $slot,
    ): ?DisciplinaOfertada {
        if (
            $inscricao->aprovacaoSecretariaParaSlot($slot) !== AprovacaoSecretariaDisciplina::Aprovado
            || $inscricao->aprovacaoProfessorParaSlot($slot) !== AprovacaoProfessorDisciplina::Aprovado
        ) {
            return null;
        }

        return $inscricao->disciplinaNoSlot($slot);
    }
}
