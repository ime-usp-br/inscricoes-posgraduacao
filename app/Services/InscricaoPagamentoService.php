<?php

namespace App\Services;

use App\Contracts\WspixClient;
use App\Enums\SolicitacaoIsencaoStatus;
use App\Models\Inscricao;
use App\Models\Periodo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class InscricaoPagamentoService
{
    public function __construct(
        private readonly WspixClient $wspix,
        private readonly SolicitacaoIsencaoService $isencao,
        private readonly NotificacaoCandidatoService $notificacoes,
    ) {}

    public function valorPorDisciplina(): float
    {
        $valor = config('wspix.valor_por_disciplina', 107);

        if (! is_int($valor) && ! is_float($valor) && ! (is_string($valor) && is_numeric($valor))) {
            throw new RuntimeException('Valor por disciplina do WSPIX não configurado corretamente.');
        }

        return (float) $valor;
    }

    public function quantidadeDisciplinasComPagamento(Inscricao $inscricao): int
    {
        return count($inscricao->disciplinasComPagamentoPendente());
    }

    public function valorTotal(Inscricao $inscricao): float
    {
        return round(
            $this->valorPorDisciplina() * $this->quantidadeDisciplinasComPagamento($inscricao),
            2
        );
    }

    /**
     * Gera (ou reaproveita) a cobrança Pix da inscrição, por ação explícita do candidato.
     *
     * @return array<string, mixed> dados do Pix
     */
    public function gerarPix(Inscricao $inscricao): array
    {
        return $this->comBloqueioDaInscricao($inscricao, function (Inscricao $inscricao): array {
            if ($inscricao->temSolicitacaoIsencaoDecidida() && $inscricao->prazoPagamentoExpirado()) {
                throw new RuntimeException(
                    'O prazo para pagamento após a decisão da isenção expirou. Solicite a extensão do prazo à secretaria.'
                );
            }

            return $this->garantirPixAtivoBloqueado($inscricao);
        });
    }

    /**
     * Consulta o Pix já gerado sem criar uma nova cobrança.
     *
     * @return array<string, mixed>|null
     */
    public function pixAtual(Inscricao $inscricao): ?array
    {
        return $this->comBloqueioDaInscricao($inscricao, function (Inscricao $inscricao): ?array {
            $idfpix = $inscricao->pix_idfpix;
            if ($idfpix === null) {
                return null;
            }

            if ($inscricao->temIsencaoPendente()) {
                throw new RuntimeException(
                    'O pagamento está indisponível enquanto a solicitação de isenção estiver pendente.'
                );
            }

            $this->garantirGeracaoDePixPermitida($inscricao);

            $dados = $this->wspix->consultar($idfpix);

            $quantidade = $this->quantidadeDisciplinasComPagamento($inscricao);

            if ($this->pixEstaConcluido($dados)) {
                $this->confirmarPagamentoBloqueado($inscricao, $dados);

                return $dados;
            }

            $this->atualizarPixDaConsultaBloqueada($inscricao, $dados, $quantidade, $this->valorTotal($inscricao));

            return $dados;
        });
    }

    /**
     * Garante Pix ativo com valor e quantidade de disciplinas corretos.
     *
     * @return array<string, mixed> dados do Pix (consulta ou geração)
     */
    public function garantirPixAtivo(Inscricao $inscricao): array
    {
        return $this->comBloqueioDaInscricao(
            $inscricao,
            fn (Inscricao $inscricao): array => $this->garantirPixAtivoBloqueado($inscricao),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function verificarPagamento(Inscricao $inscricao): array
    {
        return $this->comBloqueioDaInscricao($inscricao, function (Inscricao $inscricao): array {
            if ($inscricao->temIsencaoPendente()) {
                throw new RuntimeException(
                    'O pagamento está indisponível enquanto a solicitação de isenção estiver pendente.'
                );
            }

            if ($inscricao->temSolicitacaoIsencaoDecidida() && $inscricao->prazoPagamentoExpirado()) {
                throw new RuntimeException(
                    'O prazo para pagamento após a decisão da isenção expirou. Solicite a extensão do prazo à secretaria.'
                );
            }

            if ($inscricao->pix_idfpix === null) {
                throw new RuntimeException('Gere a cobrança Pix antes de verificar o pagamento.');
            }

            $dados = $this->wspix->consultar($inscricao->pix_idfpix, verificar: true);

            if ($this->pixEstaConcluido($dados)) {
                $this->confirmarPagamentoBloqueado($inscricao, $dados);
            } else {
                $quantidade = $this->quantidadeDisciplinasComPagamento($inscricao);
                $this->atualizarPixDaConsultaBloqueada($inscricao, $dados, $quantidade, $this->valorTotal($inscricao));
            }

            return $dados;
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    public function confirmarPagamento(Inscricao $inscricao, array $dados): void
    {
        $this->comBloqueioDaInscricao($inscricao, function (Inscricao $inscricao) use ($dados): void {
            $this->confirmarPagamentoBloqueado($inscricao, $dados);
        });
    }

    /**
     * Confirma manualmente o pagamento de uma inscrição com pagamento pendente,
     * registrando a operação na auditoria da inscrição e no log da aplicação.
     */
    public function confirmarPagamentoManualmente(Inscricao $inscricao, ?string $motivo = null): void
    {
        $this->comBloqueioDaInscricao($inscricao, function (Inscricao $inscricao) use ($motivo): void {
            if ($inscricao->temIsencaoPendente()) {
                throw new RuntimeException(
                    'Não é possível confirmar manualmente um pagamento enquanto houver solicitação de isenção pendente.'
                );
            }

            if (! $inscricao->temPagamentoPendente()) {
                throw new RuntimeException(
                    'Esta inscrição não possui pagamento pendente para confirmação manual.'
                );
            }

            $this->confirmarPagamentoBloqueado($inscricao, [
                'dataPag' => now(Periodo::BRASILIA_TIMEZONE)->format('d/m/Y H:i:s'),
            ]);

            Log::info('Pagamento confirmado manualmente pela Secretaria.', [
                'inscricao_id' => $inscricao->id,
                'motivo' => $motivo,
                'usuario_id' => auth()->id(),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function confirmarPagamentoBloqueado(Inscricao $inscricao, array $dados): void
    {
        $solicitacao = $inscricao->solicitacaoIsencao;

        $isencaoAtiva = $solicitacao !== null && in_array(
            $solicitacao->status,
            [SolicitacaoIsencaoStatus::Pendente, SolicitacaoIsencaoStatus::Aprovada],
            true
        );

        if (! $inscricao->temPagamentoEmAberto() && ! $isencaoAtiva) {
            return;
        }

        $inscricao->marcarTodasDisciplinasPagas();

        $pagoEm = $this->parseDataPagamentoWspix($dados['dataPag'] ?? null);

        $inscricao->pix_status = 'Concluído';
        $inscricao->pix_pago_em = $pagoEm;
        $inscricao->save();

        if ($solicitacao !== null) {
            $this->isencao->cancelarPorPagamento($solicitacao, $pagoEm);
        }

        $this->notificacoes->pagamentoConfirmado($inscricao);
    }

    /**
     * @return array<string, mixed>
     */
    private function garantirPixAtivoBloqueado(Inscricao $inscricao): array
    {
        if ($inscricao->temIsencaoPendente()) {
            throw new RuntimeException(
                'O pagamento está indisponível enquanto a solicitação de isenção estiver pendente.'
            );
        }

        if (! $inscricao->temPagamentoPendente()) {
            throw new RuntimeException('Esta inscrição não possui pagamento pendente.');
        }

        $this->garantirGeracaoDePixPermitida($inscricao);

        $quantidade = $this->quantidadeDisciplinasComPagamento($inscricao);
        $valor = $this->valorTotal($inscricao);

        if ($quantidade < 1 || $valor <= 0) {
            throw new RuntimeException('Nenhuma disciplina exige pagamento.');
        }

        if (
            $inscricao->pix_idfpix !== null
            && ! $inscricao->precisaGerarNovoPix($quantidade, $valor)
        ) {
            $dados = $this->wspix->consultar($inscricao->pix_idfpix);

            if ($this->pixEstaConcluido($dados)) {
                $this->confirmarPagamentoBloqueado($inscricao, $dados);

                return $dados;
            }

            $this->atualizarPixDaConsultaBloqueada($inscricao, $dados, $quantidade, $valor);

            return $dados;
        }

        return $this->gerarNovoPixBloqueado($inscricao, $quantidade, $valor);
    }

    /**
     * Serializa as operações de pagamento da inscrição, relendo o estado
     * persistido enquanto a linha está bloqueada para evitar cobranças ou
     * confirmações duplicadas em requisições concorrentes.
     *
     * @template T
     *
     * @param  callable(Inscricao): T  $callback
     * @return T
     */
    private function comBloqueioDaInscricao(Inscricao $inscricao, callable $callback): mixed
    {
        /** @var T $resultado */
        $resultado = DB::transaction(function () use ($inscricao, $callback): mixed {
            $bloqueada = Inscricao::query()
                ->whereKey($inscricao->getKey())
                ->lockForUpdate()
                ->first();

            if (! $bloqueada instanceof Inscricao) {
                throw new RuntimeException('Inscrição não encontrada.');
            }

            return $callback($bloqueada);
        });

        $inscricao->refresh();

        return $resultado;
    }

    private function garantirGeracaoDePixPermitida(Inscricao $inscricao): void
    {
        if ($inscricao->temIsencaoPendente()) {
            throw new RuntimeException(
                'O pagamento está indisponível enquanto a solicitação de isenção estiver pendente.'
            );
        }

        if ($inscricao->temSolicitacaoIsencaoDecidida() && $inscricao->prazoPagamentoExpirado()) {
            throw new RuntimeException(
                'O prazo para pagamento após a decisão da isenção expirou. Solicite a extensão do prazo à secretaria.'
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function gerarNovoPixBloqueado(Inscricao $inscricao, int $quantidade, float $valor): array
    {
        $cpf = $inscricao->cpfCandidato();
        if ($cpf === null) {
            throw new RuntimeException('CPF do candidato não encontrado para gerar o Pix.');
        }

        $periodo = $inscricao->periodo;
        $periodoLabel = $periodo !== null
            ? $periodo->nomeExibicao()
            : 'período atual';

        $disciplinas = collect($inscricao->disciplinasComPagamentoPendente())
            ->map(fn (array $item): string => $item['disciplina']->codigo_completo)
            ->implode(', ');

        $estruturaHierarquica = config('wspix.estrutura_hierarquica');
        if (! is_string($estruturaHierarquica)) {
            throw new RuntimeException('Estrutura hierárquica do WSPIX não configurada corretamente.');
        }

        $payload = [
            'tipoPessoa' => 'PF',
            'docPesOrg' => $cpf,
            'nomePesOrg' => $this->sanitizeForWspix($inscricao->nome_completo ?? '', 150),
            'valor' => $this->formatValorParaWspix($valor),
            'infoCobranca' => $this->sanitizeForWspix(sprintf(
                'Inscricao pos-graduacao %s - %d disciplina(s): %s',
                $periodoLabel,
                $quantidade,
                $disciplinas
            ), 140),
            'emailPesOrg' => $inscricao->email,
            'expiracao' => $this->configInt(
                config('wspix.expiracao_segundos', 86400),
                'expiracao_segundos'
            ),
            'codigoFonteRecurso' => $this->configInt(
                config('wspix.codigo_fonte_recurso'),
                'codigo_fonte_recurso'
            ),
            'codigoUnidadeDespesa' => $this->configInt(
                config('wspix.codigo_unidade_despesa'),
                'codigo_unidade_despesa'
            ),
            'estruturaHierarquica' => $estruturaHierarquica,
        ];

        $dados = $this->wspix->gerar($payload);

        $inscricao->pix_idfpix = $this->stringDoPayloadWspix($dados['idfpix'] ?? null);
        $inscricao->pix_status = 'Ativo';
        $inscricao->pix_valor = $valor;
        $inscricao->pix_quantidade_disciplinas = $quantidade;
        $inscricao->pix_qr_code = $this->stringDoPayloadWspix($dados['qrCode'] ?? null);
        $inscricao->pix_gerado_em = now();
        $inscricao->pix_pago_em = null;
        $inscricao->save();

        return $dados;
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function atualizarPixDaConsultaBloqueada(
        Inscricao $inscricao,
        array $dados,
        int $quantidade,
        float $valor,
    ): void {
        if (
            $inscricao->pix_pago_em !== null
            || in_array($inscricao->pix_status, ['Concluído', 'Pago'], true)
        ) {
            return;
        }

        $status = $this->stringDoPayloadWspix($dados['status'] ?? null) ?? $inscricao->pix_status;

        $inscricao->pix_status = $status;
        $inscricao->pix_valor = $valor;
        $inscricao->pix_quantidade_disciplinas = $quantidade;

        if (isset($dados['qrCode']) && is_string($dados['qrCode']) && $dados['qrCode'] !== '') {
            $inscricao->pix_qr_code = $dados['qrCode'];
        }

        $inscricao->save();
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    public function pixEstaConcluido(array $dados): bool
    {
        $status = $dados['status'] ?? null;

        return in_array($status, ['Concluído', 'Pago'], true);
    }

    private function configInt(mixed $value, string $option): int
    {
        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            throw new RuntimeException("Configuração WSPIX inválida: {$option}.");
        }

        return (int) $value;
    }

    private function stringDoPayloadWspix(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return null;
    }

    private function sanitizeForWspix(string $value, int $maxLength): string
    {
        $normalized = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if (! is_string($normalized) || $normalized === '') {
            $normalized = $value;
        }

        $normalized = preg_replace('/[^\x20-\x7E]/', '', $normalized) ?? '';
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? '';
        $normalized = trim($normalized);

        if ($normalized === '') {
            $normalized = 'Pagamento de inscricao';
        }

        return substr($normalized, 0, $maxLength);
    }

    private function formatValorParaWspix(float $valor): string
    {
        // WSPIX documenta "formato pt-BR" para valor decimal.
        return number_format($valor, 2, ',', '');
    }

    private function parseDataPagamentoWspix(mixed $dataPag): Carbon
    {
        if (! is_string($dataPag) || trim($dataPag) === '') {
            return now();
        }

        $dataPag = trim($dataPag);

        try {
            $data = Carbon::createFromFormat('d/m/Y H:i:s', $dataPag, Periodo::BRASILIA_TIMEZONE);
            if ($data instanceof Carbon) {
                return $data;
            }
        } catch (Throwable) {
            // Tenta o parser flexível abaixo para preservar formatos já aceitos.
        }

        try {
            return Carbon::parse($dataPag, Periodo::BRASILIA_TIMEZONE);
        } catch (Throwable) {
            return now();
        }
    }
}
