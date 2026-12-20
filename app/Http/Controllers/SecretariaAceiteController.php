<?php

namespace App\Http\Controllers;

use App\Enums\AceiteDisciplinaDecisao;
use App\Enums\AceiteInscricaoStatus;
use App\Enums\AceiteNotificacaoStatus;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Models\AceiteDisciplina;
use App\Models\AceiteInscricao;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Services\AceiteInscricaoService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SecretariaAceiteController extends Controller
{
    public function index(Request $request): View
    {
        $this->garantirFluxoHabilitado();

        [$periodoId, $todosPeriodos] = $this->resolverPeriodo($request);

        $inscricoes = $this->consultarInscricoes($request, $periodoId, $todosPeriodos)
            ->paginate(25)
            ->withQueryString();

        $periodos = Periodo::query()
            ->orderByDesc('ano')
            ->orderByDesc('semestre')
            ->get();

        $periodoSelecionado = ! $todosPeriodos && $periodoId > 0
            ? $periodos->firstWhere('id', $periodoId) ?? Periodo::query()->find($periodoId)
            : null;

        $disciplinas = DisciplinaOfertada::query()
            ->when(! $todosPeriodos && $periodoId > 0, fn (Builder $q) => $q->where('periodo_id', $periodoId))
            ->orderByDesc('periodo_id')
            ->orderBy('departamento')
            ->orderBy('codigo')
            ->get();

        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $notificacaoStatus = $request->string('notificacao_status')->toString();
        $disciplinaId = $request->integer('disciplina_id');

        $limparFiltros = $search !== '' || $status !== '' || $notificacaoStatus !== '' || $disciplinaId > 0;

        return view('secretaria.aceites.index', [
            'inscricoes' => $inscricoes,
            'periodos' => $periodos,
            'periodoSelecionado' => $periodoSelecionado,
            'disciplinas' => $disciplinas,
            'periodoId' => $periodoId,
            'todosPeriodos' => $todosPeriodos,
            'search' => $search,
            'status' => $status,
            'notificacaoStatus' => $notificacaoStatus,
            'disciplinaId' => $disciplinaId,
            'limparFiltros' => $limparFiltros,
            'resumo' => $this->calcularResumo($periodoId, $todosPeriodos),
            'resumoDisciplinas' => $this->calcularResumoDisciplinas($periodoId, $todosPeriodos),
            'resumoConvitesPendentes' => $this->calcularResumoConvitesPendentes($periodoId, $todosPeriodos),
            'pendenciasConvite' => $this->listarPendenciasConvite($periodoId, $todosPeriodos),
            'ultimaSincronizacao' => Cache::get(AceiteInscricaoService::chaveUltimaSincronizacao($periodoId, $todosPeriodos)),
        ]);
    }

    public function reprocessar(Request $request, AceiteInscricaoService $service): RedirectResponse
    {
        $this->garantirFluxoHabilitado();

        $request->validate([
            'periodo_id' => ['required', 'integer', 'exists:periodos,id'],
        ]);

        $periodo = Periodo::query()->findOrFail($request->integer('periodo_id'));

        try {
            $resultado = $service->sincronizar($periodo);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['aceite' => $exception->getMessage()]);
        }

        AceiteInscricaoService::registrarUltimaSincronizacao(
            $periodo,
            'manual',
            $resultado,
            Auth::user()?->name,
        );

        return redirect()
            ->route('secretaria.aceites.index', ['periodo_id' => $periodo->id])
            ->with('success', $this->mensagemSincronizacao($resultado))
            ->with('sync_result', $resultado);
    }

    public function reenviar(AceiteInscricao $aceite, AceiteInscricaoService $service): RedirectResponse
    {
        $this->garantirFluxoHabilitado();

        try {
            $service->reenviar($aceite);
        } catch (\Throwable $exception) {
            return back()->withErrors(['aceite' => $exception->getMessage()]);
        }

        return back()->with('success', 'Convite de aceite reenviado.');
    }

    public function reabrir(Request $request, AceiteInscricao $aceite, AceiteInscricaoService $service): RedirectResponse
    {
        $this->garantirFluxoHabilitado();

        $request->validateWithBag('reabrir-aceite-'.$aceite->id, [
            'novo_prazo' => ['required', 'date', 'after_or_equal:today'],
            'motivo' => ['nullable', 'string', 'max:2000'],
        ]);

        $motivo = $request->input('motivo');

        $service->reabrir(
            $aceite,
            Carbon::parse($request->string('novo_prazo')->toString()),
            is_string($motivo) ? $motivo : null
        );

        return back()->with('success', 'Aceite reaberto para nova resposta.');
    }

    public function reenviarEmLote(Request $request, AceiteInscricaoService $service): RedirectResponse
    {
        $this->garantirFluxoHabilitado();

        $request->validate([
            'periodo_id' => ['required', 'integer', 'exists:periodos,id'],
        ]);

        $periodo = Periodo::query()->findOrFail($request->integer('periodo_id'));
        $resultado = $service->reenviarEmLote($periodo);

        return redirect()
            ->route('secretaria.aceites.index', ['periodo_id' => $periodo->id])
            ->with('success', sprintf(
                'Reenvio em lote concluído: %d convite(s) reenviado(s); %d ignorado(s); %d sem e-mail; %d falha(s).',
                $resultado['reenviados'],
                $resultado['ignorados'],
                $resultado['sem_email'],
                $resultado['falhas'],
            ));
    }

    public function reabrirEmLote(Request $request, AceiteInscricaoService $service): RedirectResponse
    {
        $this->garantirFluxoHabilitado();

        $request->validateWithBag('reabrir-aceite-lote', [
            'periodo_id' => ['required', 'integer', 'exists:periodos,id'],
            'novo_prazo' => ['required', 'date', 'after_or_equal:today'],
            'motivo' => ['nullable', 'string', 'max:2000'],
        ]);

        $periodo = Periodo::query()->findOrFail($request->integer('periodo_id'));
        $motivo = $request->input('motivo');
        $resultado = $service->reabrirEmLote(
            $periodo,
            Carbon::parse($request->string('novo_prazo')->toString()),
            is_string($motivo) ? $motivo : null,
        );

        return redirect()
            ->route('secretaria.aceites.index', ['periodo_id' => $periodo->id])
            ->with('success', sprintf(
                'Data final de aceite atualizada para %s. %d aceite(s) reaberto(s) em lote; %d aceite(s) tiveram o prazo atualizado.',
                $resultado['prazo']?->format('d/m/Y H:i') ?? '—',
                $resultado['reabertos'],
                $resultado['atualizados'],
            ));
    }

    public function cancelar(Request $request, AceiteInscricao $aceite, AceiteInscricaoService $service): RedirectResponse
    {
        $this->garantirFluxoHabilitado();

        $request->validateWithBag('cancelar-aceite-'.$aceite->id, [
            'motivo' => ['nullable', 'string', 'max:2000'],
        ]);

        $motivo = $request->input('motivo');

        $service->cancelar($aceite, is_string($motivo) ? $motivo : null);

        return back()->with('success', 'Convite de aceite cancelado.');
    }

    public function relatorio(Request $request): StreamedResponse
    {
        $this->garantirFluxoHabilitado();

        [$periodoId, $todosPeriodos] = $this->resolverPeriodo($request);

        $inscricoes = $this->consultarInscricoesRelatorio($request, $periodoId, $todosPeriodos)->get();

        $aba = $request->string('aba')->toString();
        $incluirAceites = ! in_array($aba, ['situacao', 'situacao_geral'], true);
        $incluirSituacao = $aba !== 'aceites';

        $spreadsheet = new Spreadsheet;
        $sheetAceites = $incluirAceites ? $spreadsheet->getActiveSheet() : null;

        if ($sheetAceites !== null) {
            $sheetAceites->setTitle('Aceites');
        }

        $headersAceites = [
            'ID inscrição',
            'Período',
            'Nome completo',
            'E-mail',
            'Aluno USP',
            'Nº USP',
            'CPF',
            'RG / RNE / RNM',
            'Passaporte',
            'Telefone',
            'Unidade USP',
            'Tipo de cadastro',
            'Disciplinas aceitas',
            'Última resposta',
            'Status do aceite',
            'Observação',
        ];

        if ($sheetAceites !== null) {
            $sheetAceites->fromArray($headersAceites, null, 'A1');
        }

        $sheetSituacao = null;

        if ($incluirSituacao) {
            $sheetSituacao = $incluirAceites ? $spreadsheet->createSheet() : $spreadsheet->getActiveSheet();
            $sheetSituacao->setTitle('Situação geral');
        }

        $headersSituacao = [
            'ID inscrição',
            'Nome completo',
            'E-mail',
            'Período',
            'Status do aceite',
            'Notificação inicial',
            'Enviada em',
            'Lembrete',
            'Lembrete em',
            'Prazo',
            'Última resposta',
            'Disciplinas aprovadas',
            'Disciplinas aceitas',
            'Disciplinas recusadas',
            'Disciplinas revogadas',
            'Pendência de análise do professor',
        ];

        if ($sheetSituacao !== null) {
            $sheetSituacao->fromArray($headersSituacao, null, 'A1');
        }

        $linhaAceites = 2;
        $linhaSituacao = 2;

        foreach ($inscricoes as $inscricao) {
            $aceite = $inscricao->aceiteInscricao;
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

                return is_scalar($valor) ? trim((string) $valor) : '';
            };

            $periodoLabel = $inscricao->periodo !== null
                ? $inscricao->periodo->nomeExibicao()
                : '';

            $resolucoes = $inscricao->disciplinasComResolucaoFinal();
            $ofertadas = collect($inscricao->disciplinasElegiveisParaAceite())->keyBy('slot');

            /** @var \Illuminate\Support\Collection<string, AceiteDisciplina> $decisoes */
            $decisoes = $aceite !== null
                ? $aceite->disciplinas->keyBy('slot')
                : collect();

            $aceitas = [];

            if ($aceite !== null) {
                foreach ($ofertadas as $slot => $item) {
                    if ($decisoes->get($slot)?->decisao === AceiteDisciplinaDecisao::Aceita) {
                        $aceitas[] = ['slot' => $slot, 'item' => $item];
                    }
                }
            }

            $disciplinasAceitasTexto = collect($aceitas)
                ->map(fn (array $aceita): string => sprintf(
                    '%s %s (%s)',
                    $aceita['item']['disciplina']->codigo_completo,
                    $aceita['item']['disciplina']->nome,
                    $this->slotLabel($aceita['slot']),
                ))
                ->implode('; ');

            if ($aceite !== null && $sheetAceites !== null) {
                $sheetAceites->fromArray([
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
                    $getDados('unidade'),
                    $inscricao->perfilEfetivo()->label(),
                    $disciplinasAceitasTexto,
                    $aceite->respondido_em?->format('d/m/Y H:i') ?? '',
                    $aceite->status->label(),
                    $aceite->motivo_cancelamento ?? '',
                ], null, 'A'.$linhaAceites);

                $linhaAceites++;
            }

            $aprovadas = collect($resolucoes)
                ->filter(fn (array $item): bool => $item['resultado'] === 'aprovada')
                ->map(fn (array $item): string => $item['disciplina']->codigo_completo)
                ->implode('; ');

            $aceitasTexto = collect($aceitas)
                ->map(fn (array $item): string => $item['item']['disciplina']->codigo_completo)
                ->implode('; ');

            $recusadas = [];
            $revogadas = [];

            foreach ($decisoes as $decisao) {
                if ($decisao->decisao === AceiteDisciplinaDecisao::Recusada) {
                    $recusadas[] = (string) $decisao->slot;
                }

                if ($decisao->decisao === AceiteDisciplinaDecisao::Revogada) {
                    $revogadas[] = (string) $decisao->slot;
                }
            }

            $recusadasTexto = implode('; ', $recusadas);
            $revogadasTexto = implode('; ', $revogadas);

            $pendenciasProfessor = collect($resolucoes)
                ->filter(fn (array $item): bool => $item['aprovacao_secretaria'] === AprovacaoSecretariaDisciplina::Aprovado
                    && $item['aprovacao_professor'] === null)
                ->map(fn (array $item): string => sprintf(
                    '%s %s (%s)',
                    $item['disciplina']->codigo_completo,
                    $item['disciplina']->nome,
                    $this->slotLabel($item['slot']),
                ))
                ->implode('; ');

            $temAnaliseEmAndamento = collect($resolucoes)
                ->contains(fn (array $item): bool => $item['resultado'] === 'em_analise');

            $statusAceite = $aceite !== null
                ? $aceite->status->label()
                : match (true) {
                    $pendenciasProfessor !== '' => 'Aguardando análise do professor',
                    $temAnaliseEmAndamento => 'Em análise',
                    $ofertadas->isEmpty() => 'Sem disciplina aprovada',
                    default => 'Convite não criado',
                };

            if ($sheetSituacao !== null) {
                $sheetSituacao->fromArray([
                    $inscricao->id,
                    $inscricao->nome_completo ?? '',
                    $inscricao->email ?? '',
                    $periodoLabel,
                    $statusAceite,
                    $aceite?->notificacao_status->label() ?? '',
                    $aceite?->notificacao_enviada_em?->format('d/m/Y H:i') ?? '',
                    $aceite?->lembrete_status->label() ?? '',
                    $aceite?->lembrete_enviado_em?->format('d/m/Y H:i') ?? '',
                    $aceite?->prazo_aceite_em?->format('d/m/Y H:i') ?? '',
                    $aceite?->respondido_em?->format('d/m/Y H:i') ?? '',
                    $aprovadas,
                    $aceitasTexto,
                    $recusadasTexto,
                    $revogadasTexto,
                    $pendenciasProfessor,
                ], null, 'A'.$linhaSituacao);

                $linhaSituacao++;
            }
        }

        if ($sheetAceites !== null) {
            $this->formatarAba($sheetAceites, count($headersAceites));
        }

        if ($sheetSituacao !== null) {
            $this->formatarAba($sheetSituacao, count($headersSituacao));
        }

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'relatorio-aceites-'.now()->format('Y-m-d-His').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return Builder<Inscricao>
     */
    private function consultarInscricoesRelatorio(Request $request, int $periodoId, bool $todosPeriodos): Builder
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $notificacaoStatus = $request->string('notificacao_status')->toString();
        $disciplinaId = $request->integer('disciplina_id');

        $query = Inscricao::query()
            ->where('etapa_concluida', '>=', 3)
            ->when(! $todosPeriodos && $periodoId > 0, fn (Builder $q) => $q->where('periodo_id', $periodoId))
            ->with([
                'periodo',
                'aceiteInscricao.disciplinas',
                'disciplinaObrigatoria',
                'disciplinaOpcional1',
                'disciplinaOpcional2',
            ]);

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('nome_completo', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        if ($status === 'nao_notificado') {
            $query->whereDoesntHave('aceiteInscricao');
        } elseif ($status === 'respondido_com_pendencias') {
            $query->whereIn(
                $query->qualifyColumn('id'),
                AceiteInscricao::query()
                    ->where('status', AceiteInscricaoStatus::Respondido->value)
                    ->comPendenciasDeAceite()
                    ->select('inscricao_id'),
            );
        } elseif (in_array($status, ['pendente', 'respondido', 'expirado', 'cancelado'], true)) {
            $query->whereHas('aceiteInscricao', fn (Builder $q) => $q->where('status', $status));
        }

        if (in_array($notificacaoStatus, ['nao_enviada', 'agendada', 'enviada', 'falhou'], true)) {
            $query->whereHas('aceiteInscricao', fn (Builder $q) => $q->where('notificacao_status', $notificacaoStatus));
        }

        if ($disciplinaId > 0) {
            $query->where(function (Builder $q) use ($disciplinaId): void {
                $q->where('disciplina_obrigatoria_id', $disciplinaId)
                    ->orWhere('disciplina_opcional_1_id', $disciplinaId)
                    ->orWhere('disciplina_opcional_2_id', $disciplinaId);
            });
        }

        return $query->orderBy('id');
    }

    /**
     * @return Builder<Inscricao>
     */
    private function consultarInscricoes(Request $request, int $periodoId, bool $todosPeriodos): Builder
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $notificacaoStatus = $request->string('notificacao_status')->toString();
        $disciplinaId = $request->integer('disciplina_id');

        $query = Inscricao::query()
            ->where('etapa_concluida', '>=', 3)
            ->with([
                'periodo',
                'aceiteInscricao.disciplinas',
                'disciplinaObrigatoria',
                'disciplinaOpcional1',
                'disciplinaOpcional2',
            ]);

        if (! $todosPeriodos && $periodoId > 0) {
            $query->where('periodo_id', $periodoId);
        }

        $query->where(function (Builder $q): void {
            $q->whereHas('aceiteInscricao')
                ->orWhere(fn (Builder $sub) => $sub->elegivelParaConviteAceite());
        });

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('nome_completo', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        if ($status === 'nao_notificado') {
            $query->whereDoesntHave('aceiteInscricao');
        } elseif ($status === 'respondido_com_pendencias') {
            $query->whereIn(
                $query->qualifyColumn('id'),
                AceiteInscricao::query()
                    ->where('status', AceiteInscricaoStatus::Respondido->value)
                    ->comPendenciasDeAceite()
                    ->select('inscricao_id'),
            );
        } elseif (in_array($status, ['pendente', 'respondido', 'expirado', 'cancelado'], true)) {
            $query->whereHas('aceiteInscricao', fn (Builder $q) => $q->where('status', $status));
        }

        if (in_array($notificacaoStatus, ['nao_enviada', 'agendada', 'enviada', 'falhou'], true)) {
            $query->whereHas('aceiteInscricao', fn (Builder $q) => $q->where('notificacao_status', $notificacaoStatus));
        }

        if ($disciplinaId > 0) {
            $query->where(function (Builder $q) use ($disciplinaId): void {
                $q->where('disciplina_obrigatoria_id', $disciplinaId)
                    ->orWhere('disciplina_opcional_1_id', $disciplinaId)
                    ->orWhere('disciplina_opcional_2_id', $disciplinaId);
            });
        }

        return $query
            ->orderByDesc('concluido_em')
            ->orderByDesc('id');
    }

    /**
     * @return array<int, array{
     *     inscricao: Inscricao,
     *     disciplinas: array<int, array{codigo: string, nome: string, slot: string}>
     * }>
     */
    private function listarPendenciasConvite(int $periodoId, bool $todosPeriodos): array
    {
        $inscricoes = Inscricao::query()
            ->comAnaliseProfessorPendente()
            ->when(! $todosPeriodos && $periodoId > 0, fn (Builder $q) => $q->where('periodo_id', $periodoId))
            ->with(['periodo', 'disciplinaObrigatoria', 'disciplinaOpcional1', 'disciplinaOpcional2'])
            ->orderBy('nome_completo')
            ->orderBy('id')
            ->get();

        return $inscricoes->map(function (Inscricao $inscricao): array {
            $disciplinas = collect($inscricao->disciplinasComResolucaoFinal())
                ->filter(fn (array $item): bool => $item['aprovacao_secretaria'] === AprovacaoSecretariaDisciplina::Aprovado
                    && $item['aprovacao_professor'] === null)
                ->map(fn (array $item): array => [
                    'codigo' => $item['disciplina']->codigo_completo,
                    'nome' => $item['disciplina']->nome,
                    'slot' => $this->slotLabel($item['slot']),
                ])
                ->values()
                ->all();

            return [
                'inscricao' => $inscricao,
                'disciplinas' => $disciplinas,
            ];
        })->values()->all();
    }

    /**
     * @return array<string, int>
     */
    private function calcularResumo(int $periodoId, bool $todosPeriodos): array
    {
        $inscricoes = Inscricao::query()
            ->where('etapa_concluida', '>=', 3)
            ->when(! $todosPeriodos && $periodoId > 0, fn (Builder $q) => $q->where('periodo_id', $periodoId));

        $elegiveis = (clone $inscricoes)->elegivelParaConviteAceite()->count();
        $analiseIncompleta = (clone $inscricoes)->comAnaliseProfessorPendente()->count();

        $aceitesQuery = AceiteInscricao::query()
            ->when(! $todosPeriodos && $periodoId > 0, fn (Builder $q) => $q->where('periodo_id', $periodoId));

        $totalAceites = (clone $aceitesQuery)->count();
        $notificados = (clone $aceitesQuery)
            ->where('notificacao_status', AceiteNotificacaoStatus::Enviada->value)
            ->count();
        $respondidos = (clone $aceitesQuery)
            ->where('status', AceiteInscricaoStatus::Respondido->value)
            ->count();
        $pendentes = (clone $aceitesQuery)
            ->where('status', AceiteInscricaoStatus::Pendente->value)
            ->count();
        $expirados = (clone $aceitesQuery)
            ->where('status', AceiteInscricaoStatus::Expirado->value)
            ->count();
        $falhas = (clone $aceitesQuery)
            ->where('notificacao_status', AceiteNotificacaoStatus::Falhou->value)
            ->count();
        $semEmail = (clone $aceitesQuery)
            ->whereHas('inscricao', function (Builder $q): void {
                $q->whereNull('email')->orWhere('email', '');
            })
            ->count();

        $aceites = (clone $aceitesQuery)
            ->with([
                'inscricao.periodo',
                'inscricao.disciplinaObrigatoria',
                'inscricao.disciplinaOpcional1',
                'inscricao.disciplinaOpcional2',
                'disciplinas',
            ])
            ->get();

        $comPendencias = $aceites
            ->filter(fn (AceiteInscricao $aceite): bool => $aceite->status === AceiteInscricaoStatus::Respondido
                && $aceite->possuiPendenciasDeAceite())
            ->count();

        $aceitaram = $aceites
            ->filter(fn (AceiteInscricao $aceite): bool => $aceite->status === AceiteInscricaoStatus::Respondido
                && $aceite->aceitouAlguma())
            ->count();

        $semNenhuma = $aceites
            ->filter(fn (AceiteInscricao $aceite): bool => $aceite->status === AceiteInscricaoStatus::Respondido
                && ! $aceite->aceitouAlguma())
            ->count();

        return [
            'elegiveis' => $elegiveis,
            'analise_incompleta' => $analiseIncompleta,
            'total_aceites' => $totalAceites,
            'notificados' => $notificados,
            'respondidos' => $respondidos,
            'com_pendencias' => $comPendencias,
            'aceitaram' => $aceitaram,
            'sem_nenhuma' => $semNenhuma,
            'pendentes' => $pendentes,
            'expirados' => $expirados,
            'falhas' => $falhas,
            'sem_email' => $semEmail,
        ];
    }

    /**
     * @return array{
     *     pendentes: int,
     *     em_cooldown: int,
     *     disponiveis: int,
     *     cooldown_horas: int,
     *     proximo_reenvio_em: ?Carbon,
     *     tempo_restante: ?string
     * }
     */
    private function calcularResumoConvitesPendentes(int $periodoId, bool $todosPeriodos): array
    {
        $pendentesQuery = AceiteInscricao::query()
            ->where('status', AceiteInscricaoStatus::Pendente->value)
            ->when(! $todosPeriodos && $periodoId > 0, fn (Builder $q) => $q->where('periodo_id', $periodoId));

        $pendentes = (clone $pendentesQuery)->count();
        $cooldownConfig = config('aceite.reenvio_cooldown_horas', 24);
        $cooldownHoras = is_numeric($cooldownConfig) ? max(0, (int) $cooldownConfig) : 24;

        if ($pendentes === 0 || $cooldownHoras === 0) {
            return [
                'pendentes' => $pendentes,
                'em_cooldown' => 0,
                'disponiveis' => $pendentes,
                'cooldown_horas' => $cooldownHoras,
                'proximo_reenvio_em' => null,
                'tempo_restante' => null,
            ];
        }

        $limiteCooldown = now()->subHours($cooldownHoras);
        $emCooldownQuery = (clone $pendentesQuery)
            ->whereNotNull('notificacao_enviada_em')
            ->where('notificacao_enviada_em', '>', $limiteCooldown);

        $emCooldown = (clone $emCooldownQuery)->count();
        $primeiroEnviadoEm = (clone $emCooldownQuery)->min('notificacao_enviada_em');
        $proximoReenvioEm = is_string($primeiroEnviadoEm)
            ? Carbon::parse($primeiroEnviadoEm, Periodo::BRASILIA_TIMEZONE)->addHours($cooldownHoras)
            : null;

        $tempoRestante = null;

        if ($proximoReenvioEm !== null) {
            $segundosRestantes = max(0, $proximoReenvioEm->getTimestamp() - now()->getTimestamp());
            $horasRestantes = intdiv($segundosRestantes, 3600);
            $minutosRestantes = intdiv($segundosRestantes % 3600, 60);
            $tempoRestante = $horasRestantes > 0
                ? sprintf('%dh %02dmin', $horasRestantes, $minutosRestantes)
                : sprintf('%dmin', $minutosRestantes);
        }

        return [
            'pendentes' => $pendentes,
            'em_cooldown' => $emCooldown,
            'disponiveis' => max(0, $pendentes - $emCooldown),
            'cooldown_horas' => $cooldownHoras,
            'proximo_reenvio_em' => $proximoReenvioEm,
            'tempo_restante' => $tempoRestante,
        ];
    }

    /**
     * @return list<array{
     *     disciplina_id: int,
     *     codigo: string,
     *     nome: string,
     *     departamento: string,
     *     aprovados: int,
     *     aceitos: int,
     *     recusados: int,
     *     revogados: int,
     *     pendentes: int
     * }>
     */
    private function calcularResumoDisciplinas(int $periodoId, bool $todosPeriodos): array
    {
        $inscricoes = Inscricao::query()
            ->where('etapa_concluida', '>=', 3)
            ->when(! $todosPeriodos && $periodoId > 0, fn (Builder $q) => $q->where('periodo_id', $periodoId))
            ->elegivelParaConviteAceite()
            ->with([
                'aceiteInscricao.disciplinas',
                'disciplinaObrigatoria',
                'disciplinaOpcional1',
                'disciplinaOpcional2',
            ])
            ->get();

        $resumo = [];

        foreach ($inscricoes as $inscricao) {
            $decisoes = $inscricao->aceiteInscricao?->disciplinas->keyBy('slot') ?? collect();

            foreach ($inscricao->disciplinasElegiveisParaAceite() as $item) {
                $disciplina = $item['disciplina'];
                $chave = $disciplina->id;

                $resumo[$chave] ??= [
                    'disciplina_id' => $disciplina->id,
                    'codigo' => $disciplina->codigo_completo,
                    'nome' => $disciplina->nome,
                    'departamento' => $disciplina->departamento,
                    'aprovados' => 0,
                    'aceitos' => 0,
                    'recusados' => 0,
                    'revogados' => 0,
                    'pendentes' => 0,
                ];

                $resumo[$chave]['aprovados']++;

                $decisaoItem = $decisoes->get($item['slot']);
                $decisao = $decisaoItem instanceof AceiteDisciplina ? $decisaoItem->decisao : null;

                match ($decisao) {
                    AceiteDisciplinaDecisao::Aceita => $resumo[$chave]['aceitos']++,
                    AceiteDisciplinaDecisao::Recusada => $resumo[$chave]['recusados']++,
                    AceiteDisciplinaDecisao::Revogada => $resumo[$chave]['revogados']++,
                    default => $resumo[$chave]['pendentes']++,
                };
            }
        }

        usort($resumo, fn (array $a, array $b): int => strcmp($a['codigo'], $b['codigo']));

        return $resumo;
    }

    /**
     * @return array{0: int, 1: bool}
     */
    private function resolverPeriodo(Request $request): array
    {
        $periodoInformado = $request->has('periodo_id');
        $periodoId = $request->integer('periodo_id');
        $todosPeriodos = $periodoInformado && $periodoId <= 0;

        if (! $periodoInformado) {
            $periodoAtivo = Periodo::ativoParaAceites() ?? Periodo::emAndamento();
            $ultimoPeriodo = Periodo::query()->orderByDesc('ano')->orderByDesc('semestre')->first();

            $periodoId = 0;

            if ($periodoAtivo !== null) {
                $periodoId = $periodoAtivo->id;
            } elseif ($ultimoPeriodo !== null) {
                $periodoId = $ultimoPeriodo->id;
            }
        }

        return [$periodoId, $todosPeriodos];
    }

    /**
     * @param  array<string, int>  $resultado
     */
    private function mensagemSincronizacao(array $resultado): string
    {
        return sprintf(
            'Reprocessamento de envios concluído: %d elegíveis, %d convites criados, %d e-mails enfileirados, %d já notificados, %d respondidos, %d sem e-mail, %d falhas.',
            $resultado['elegiveis'],
            $resultado['criados'],
            $resultado['enfileirados'],
            $resultado['ja_notificados'],
            $resultado['respondidos'],
            $resultado['sem_email'],
            $resultado['falhas'],
        );
    }

    private function slotLabel(string $slot): string
    {
        return match ($slot) {
            'obrigatoria' => 'Obrigatória',
            'opcional_1' => 'Opcional 1',
            'opcional_2' => 'Opcional 2',
            default => $slot,
        };
    }

    private function formatarAba(Worksheet $sheet, int $totalColunas): void
    {
        $ultimaColuna = Coordinate::stringFromColumnIndex($totalColunas);

        for ($coluna = 1; $coluna <= $totalColunas; $coluna++) {
            $letra = Coordinate::stringFromColumnIndex($coluna);
            $sheet->getColumnDimension($letra)->setAutoSize(true);
            $sheet->getColumnDimension($letra)->setWidth($sheet->getColumnDimension($letra)->getWidth() + 2);
        }

        $sheet->getStyle('A1:'.$ultimaColuna.'1')->getFont()->setBold(true);
        $sheet->getStyle('A1:'.$ultimaColuna.'1')->getAlignment()->setWrapText(true);
        $sheet->getDefaultRowDimension()->setRowHeight(-1);
    }

    private function garantirFluxoHabilitado(): void
    {
        abort_unless((bool) config('aceite.habilitado', false), 404);
    }
}
