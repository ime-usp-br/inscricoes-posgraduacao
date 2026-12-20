<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use PDO;
use Throwable;

class IntegracoesUspService
{
    /**
     * @return array{integracao: string, status: string, detalhe: string}
     */
    public function verificarSenhaUnica(bool $testarConexao = false): array
    {
        $faltando = [];

        if (! $this->preenchido(config('services.senhaunica.client_id'))) {
            $faltando[] = 'SENHAUNICA_KEY';
        }

        if (! $this->preenchido(config('services.senhaunica.client_secret'))) {
            $faltando[] = 'SENHAUNICA_SECRET';
        }

        if (! $this->preenchido(config('senhaunica.callback_id'))) {
            $faltando[] = 'SENHAUNICA_CALLBACK_ID';
        }

        if ($faltando !== []) {
            return $this->resultado(
                'Senha Única',
                'FALHA',
                'Variáveis ausentes: '.implode(', ', $faltando).'.'
            );
        }

        if (! $testarConexao) {
            return $this->resultado(
                'Senha Única',
                'OK',
                'Credenciais configuradas; conexão não testada (use --testar-conexao).'
            );
        }

        $url = rtrim($this->urlSenhaUnica(), '/').'/request_token';

        try {
            $response = Http::timeout(5)->acceptJson()->get($url);
            $status = $response->status();

            if ($status >= 500) {
                return $this->resultado('Senha Única', 'FALHA', 'Endpoint respondeu HTTP '.$status.'.');
            }

            return $this->resultado('Senha Única', 'OK', 'Endpoint acessível (HTTP '.$status.').');
        } catch (Throwable $exception) {
            return $this->resultado(
                'Senha Única',
                'FALHA',
                'Falha de conexão: '.$exception->getMessage()
            );
        }
    }

    /**
     * @return array{integracao: string, status: string, detalhe: string}
     */
    public function verificarReplicado(bool $testarConexao = false): array
    {
        $host = config('replicado.host');
        $port = config('replicado.port');
        $database = config('replicado.database');
        $username = config('replicado.username');
        $password = config('replicado.password');

        $faltando = [];

        if (! $this->preenchido($host)) {
            $faltando[] = 'REPLICADO_HOST';
        }

        if (! is_numeric($port) || (int) $port <= 0) {
            $faltando[] = 'REPLICADO_PORT';
        }

        if (! $this->preenchido($database)) {
            $faltando[] = 'REPLICADO_DATABASE';
        }

        if (! $this->preenchido($username)) {
            $faltando[] = 'REPLICADO_USERNAME';
        }

        if (! $this->preenchido($password)) {
            $faltando[] = 'REPLICADO_PASSWORD';
        }

        if ($faltando !== []) {
            return $this->resultado(
                'Replicado',
                'FALHA',
                'Variáveis ausentes: '.implode(', ', $faltando).'.'
            );
        }

        if (! $testarConexao) {
            return $this->resultado(
                'Replicado',
                'OK',
                'Configurações presentes; conexão não testada (use --testar-conexao).'
            );
        }

        $senha = is_string($password) ? $password : $this->textoConfig($password);

        $config = [
            'host' => $this->textoConfig($host),
            'port' => $this->inteiroConfig($port),
            'database' => $this->textoConfig($database),
            'username' => $this->textoConfig($username),
            'password' => $senha,
            'timeout' => max(1, $this->inteiroConfig(config('replicado.timeout'), 5)),
        ];

        try {
            $this->executarPingReplicado($config);

            return $this->resultado('Replicado', 'OK', 'Conexão com o Replicado realizada com sucesso.');
        } catch (Throwable $exception) {
            return $this->resultado(
                'Replicado',
                'FALHA',
                'Falha ao conectar ao Replicado: '.$exception->getMessage()
            );
        }
    }

    /**
     * @return array{integracao: string, status: string, detalhe: string}
     */
    public function verificarWspix(bool $testarConexao = false): array
    {
        $baseUrl = config('wspix.base_url');
        $username = config('wspix.username');
        $password = config('wspix.password');
        $webhookToken = config('wspix.webhook_token');

        $faltando = [];

        if (! $this->preenchido($baseUrl)) {
            $faltando[] = 'WSPIX_BASE_URL';
        }

        if (! $this->preenchido($username)) {
            $faltando[] = 'WSPIX_USERNAME';
        }

        if (! $this->preenchido($password)) {
            $faltando[] = 'WSPIX_PASSWORD';
        }

        if (! $this->preenchido($webhookToken)) {
            $faltando[] = 'WSPIX_WEBHOOK_TOKEN';
        }

        if ($faltando !== []) {
            return $this->resultado(
                'WSPIX',
                'FALHA',
                'Variáveis ausentes: '.implode(', ', $faltando).'.'
            );
        }

        if (! $testarConexao) {
            return $this->resultado(
                'WSPIX',
                'OK',
                'Configurações presentes; conexão não testada (use --testar-conexao).'
            );
        }

        $url = rtrim($this->textoConfig($baseUrl), '/');

        try {
            $response = Http::timeout(5)
                ->withHeaders([
                    'X-Username' => $this->textoConfig($username),
                    'X-Password' => $this->textoConfig($password),
                    'Accept' => 'application/json',
                ])
                ->get($url);

            $status = $response->status();

            if ($status >= 500) {
                return $this->resultado('WSPIX', 'FALHA', 'Endpoint respondeu HTTP '.$status.'.');
            }

            return $this->resultado('WSPIX', 'OK', 'Endpoint acessível (HTTP '.$status.').');
        } catch (Throwable $exception) {
            return $this->resultado(
                'WSPIX',
                'FALHA',
                'Falha de conexão: '.$exception->getMessage()
            );
        }
    }

    /**
     * @param  array{host: string, port: int, database: string, username: string, password: string, timeout: int}  $config
     */
    protected function executarPingReplicado(array $config): void
    {
        $dsn = sprintf(
            'dblib:host=%s:%d;dbname=%s',
            $config['host'],
            $config['port'],
            $config['database'],
        );

        $pdo = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => $config['timeout'],
        ]);

        $pdo->query('SELECT 1');
    }

    /**
     * @return array{integracao: string, status: string, detalhe: string}
     */
    private function resultado(string $integracao, string $status, string $detalhe): array
    {
        return [
            'integracao' => $integracao,
            'status' => $status,
            'detalhe' => $detalhe,
        ];
    }

    private function preenchido(mixed $valor): bool
    {
        if (is_string($valor)) {
            return trim($valor) !== '';
        }

        return is_int($valor) || is_float($valor) || $valor === true;
    }

    private function textoConfig(mixed $valor): string
    {
        if (is_string($valor)) {
            return trim($valor);
        }

        if (is_int($valor) || is_float($valor)) {
            return trim((string) $valor);
        }

        return '';
    }

    private function inteiroConfig(mixed $valor, int $padrao = 0): int
    {
        if (is_int($valor)) {
            return $valor;
        }

        if (is_numeric($valor)) {
            return (int) $valor;
        }

        return $padrao;
    }

    private function urlSenhaUnica(): string
    {
        $dev = config('senhaunica.dev', 'no');

        if (is_string($dev) && trim($dev) !== '' && $dev !== 'no') {
            return $dev;
        }

        return 'https://uspdigital.usp.br/wsusuario/oauth';
    }
}
