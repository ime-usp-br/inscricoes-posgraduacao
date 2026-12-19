<?php

namespace App\Http\Controllers;

use App\Enums\InscricaoStatus;
use App\Enums\PagamentoDisciplinaStatus;
use App\Enums\ResumoPagamentoInscricao;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Services\InscricaoPagamentoService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SecretariaPagamentoController extends Controller
{
    public function index(Request $request): View
    {
        [$periodoId, $todosPeriodos] = $this->resolverPeriodo($request);

        $search = trim($request->string('q')->toString());
        $status = $this->normalizarStatus($request->string('status')->toString());
        $limparFiltros = $search !== '' || $status !== '';

        $periodos = Periodo::query()
            ->orderByDesc('ano')
            ->orderByDesc('semestre')
            ->orderByDesc('id')
            ->get();

        $periodoSelecionado = ! $todosPeriodos && $periodoId > 0
            ? $periodos->firstWhere('id', $periodoId)
            : null;

        $inscricoes = $this->consultarInscricoes($search, $status, $periodoId, $todosPeriodos)
            ->orderByDesc('concluido_em')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('secretaria.pagamentos.index', [
            'inscricoes' => $inscricoes,
            'periodos' => $periodos,
            'periodoSelecionado' => $periodoSelecionado,
            'periodoId' => $periodoId,
            'todosPeriodos' => $todosPeriodos,
            'search' => $search,
            'status' => $status,
            'limparFiltros' => $limparFiltros,
            'resumo' => $this->calcularResumo($periodoId, $todosPeriodos),
        ]);
    }

    public function consultar(
        Request $request,
        Inscricao $inscricao,
        InscricaoPagamentoService $pagamentoService,
    ): RedirectResponse {
        if (blank($inscricao->pix_idfpix)) {
            return $this->redirecionarComFiltros($request)
                ->withErrors(['pagamento' => 'Esta inscrição não possui cobrança Pix para consultar.']);
        }

        if (! $inscricao->temPagamentoEmAberto()) {
            return $this->redirecionarComFiltros($request)
                ->with('info', 'Não há pagamento em aberto para consultar.');
        }

        try {
            $pagamentoService->verificarPagamento($inscricao);
        } catch (RuntimeException $exception) {
            return $this->redirecionarComFiltros($request)
                ->withErrors(['pagamento' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            return $this->redirecionarComFiltros($request)
                ->withErrors(['pagamento' => 'Não foi possível consultar o pagamento no WSPIX. Tente novamente.']);
        }

        $inscricao->refresh();

        if ($inscricao->temPagamentoPendente()) {
            return $this->redirecionarComFiltros($request)
                ->with('info', 'Pagamento ainda não identificado no WSPIX.');
        }

        return $this->redirecionarComFiltros($request)
            ->with('success', 'Pagamento confirmado com sucesso.');
    }

    public function confirmar(
        Request $request,
        Inscricao $inscricao,
        InscricaoPagamentoService $pagamentoService,
    ): RedirectResponse {
        $request->validate([
            'motivo' => ['nullable', 'string', 'max:2000'],
        ]);

        $motivo = $request->input('motivo');
        $motivo = is_string($motivo) && trim($motivo) !== '' ? trim($motivo) : null;

        try {
            $pagamentoService->confirmarPagamentoManualmente($inscricao, $motivo);
        } catch (RuntimeException $exception) {
            return $this->redirecionarComFiltros($request)
                ->withErrors(['pagamento' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            return $this->redirecionarComFiltros($request)
                ->withErrors(['pagamento' => 'Não foi possível confirmar o pagamento. Tente novamente.']);
        }

        return $this->redirecionarComFiltros($request)
            ->with('success', 'Pagamento confirmado manualmente.');
    }

    public function relatorio(Request $request): StreamedResponse
    {
        [$periodoId, $todosPeriodos] = $this->resolverPeriodo($request);
        $search = trim($request->string('q')->toString());
        $status = $this->normalizarStatus($request->string('status')->toString());

        $inscricoes = $this->consultarInscricoes($search, $status, $periodoId, $todosPeriodos)
            ->orderBy('nome_completo')
            ->orderBy('id')
            ->get();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Pagamentos');

        $headers = [
            'ID inscrição',
            'Período',
            'Nome completo',
            'E-mail',
            'CPF',
            'Perfil do candidato',
            'Pagamento (resumo)',
            'Status do Pix',
            'ID Pix',
            'Valor Pix',
            'Quantidade de disciplinas no Pix',
            'Disciplinas com taxa',
            'Pix gerado em',
            'Pix pago em',
            'Status da inscrição',
        ];

        $sheet->fromArray($headers, null, 'A1');

        $linha = 2;
        foreach ($inscricoes as $inscricao) {
            $dados = is_array($inscricao->dados_etapa_2) ? $inscricao->dados_etapa_2 : [];
            $cpf = $dados['cpf'] ?? '';

            $disciplinas = [];
            foreach ($inscricao->disciplinasPorSlot() as $slot => $disciplina) {
                if ($disciplina === null || ! Inscricao::departamentoRequerPagamento($disciplina)) {
                    continue;
                }

                $statusPagamento = $inscricao->statusPagamentoNoSlot($slot)
                    ?? PagamentoDisciplinaStatus::Pendente;

                $disciplinas[] = sprintf(
                    '%s %s (%s): %s',
                    $disciplina->codigo_completo,
                    $disciplina->nome,
                    $this->slotLabel($slot),
                    $statusPagamento->label(),
                );
            }

            $sheet->fromArray([
                $inscricao->id,
                $inscricao->periodo?->nomeExibicao() ?? '',
                $inscricao->nome_completo ?? '',
                $inscricao->email ?? '',
                is_scalar($cpf) ? (string) $cpf : '',
                $inscricao->perfilEfetivo()->label(),
                $inscricao->resumoPagamento()->label(),
                $inscricao->pix_status ?? '',
                $inscricao->pix_idfpix ?? '',
                $inscricao->pix_valor !== null ? (float) $inscricao->pix_valor : '',
                $inscricao->pix_quantidade_disciplinas ?? '',
                implode('; ', $disciplinas),
                $inscricao->pix_gerado_em?->format('d/m/Y H:i') ?? '',
                $inscricao->pix_pago_em?->format('d/m/Y H:i') ?? '',
                $inscricao->statusLabel(),
            ], null, 'A'.$linha);

            $linha++;
        }

        $this->formatarAba($sheet, count($headers));
        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'relatorio-pagamentos-'.now()->format('Y-m-d-His').'.xlsx';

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
    private function consultarInscricoes(string $search, string $status, int $periodoId, bool $todosPeriodos): Builder
    {
        $query = Inscricao::query()
            ->where('etapa_concluida', '>=', 3)
            ->with([
                'periodo',
                'disciplinaObrigatoria',
                'disciplinaOpcional1',
                'disciplinaOpcional2',
                'solicitacaoIsencao',
            ])
            ->when(! $todosPeriodos && $periodoId > 0, fn (Builder $q) => $q->where('periodo_id', $periodoId));

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('nome_completo', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        match ($status) {
            'em_aberto' => $query->comPagamentoEmAberto(),
            'nao_pago' => $query->filtrarResumoPagamento(ResumoPagamentoInscricao::NaoPago),
            'aguardando_isencao' => $query->filtrarResumoPagamento(ResumoPagamentoInscricao::AguardandoIsencao),
            'quitado' => $query->comPagamentoConcluido(),
            'pago' => $query->filtrarResumoPagamento(ResumoPagamentoInscricao::Pago),
            'isento' => $query->filtrarResumoPagamento(ResumoPagamentoInscricao::Isento),
            'pago_ou_isento' => $query->filtrarResumoPagamento(ResumoPagamentoInscricao::PagoOuIsento),
            'nao_aplicavel' => $query->semPagamentoAplicavel(),
            'reprovado_pagamento' => $query->where('status', InscricaoStatus::ReprovadoSecretaria->value),
            default => null,
        };

        return $query;
    }

    /**
     * @return array<string, int>
     */
    private function calcularResumo(int $periodoId, bool $todosPeriodos): array
    {
        $base = Inscricao::query()
            ->where('etapa_concluida', '>=', 3)
            ->when(! $todosPeriodos && $periodoId > 0, fn (Builder $q) => $q->where('periodo_id', $periodoId));

        return [
            'total' => (clone $base)->count(),
            'em_aberto' => (clone $base)->comPagamentoEmAberto()->count(),
            'pendentes' => (clone $base)->filtrarResumoPagamento(ResumoPagamentoInscricao::NaoPago)->count(),
            'aguardando_isencao' => (clone $base)->filtrarResumoPagamento(ResumoPagamentoInscricao::AguardandoIsencao)->count(),
            'pagos' => (clone $base)->filtrarResumoPagamento(ResumoPagamentoInscricao::Pago)->count(),
            'isentos' => (clone $base)->filtrarResumoPagamento(ResumoPagamentoInscricao::Isento)->count(),
            'nao_aplicavel' => (clone $base)->semPagamentoAplicavel()->count(),
            'reprovados_pagamento' => (clone $base)
                ->where('status', InscricaoStatus::ReprovadoSecretaria->value)
                ->count(),
            'pix_gerados' => (clone $base)->whereNotNull('pix_idfpix')->count(),
        ];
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
            $periodoAtivo = Periodo::emAndamento();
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

    private function normalizarStatus(string $status): string
    {
        return match ($status) {
            'pendente' => 'nao_pago',
            'reprovado' => 'reprovado_pagamento',
            default => $status,
        };
    }

    private function redirecionarComFiltros(Request $request): RedirectResponse
    {
        $filtros = [];

        foreach (['q', 'periodo_id', 'status', 'page'] as $chave) {
            if ($request->filled($chave)) {
                $filtros[$chave] = $request->input($chave);
            }
        }

        return redirect()->route('secretaria.pagamentos.index', $filtros);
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
}
