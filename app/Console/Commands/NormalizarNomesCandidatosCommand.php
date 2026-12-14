<?php

namespace App\Console\Commands;

use App\Models\Inscricao;
use App\Support\NomePessoa;
use Illuminate\Console\Command;

class NormalizarNomesCandidatosCommand extends Command
{
    protected $signature = 'nomes:normalizar
                            {--dry-run : Apenas exibe o que seria alterado}
                            {--chunk=100 : Quantidade de inscrições processadas por lote}';

    protected $description = 'Normaliza os nomes dos candidatos e das mães já cadastrados.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunk = max(1, (int) $this->option('chunk'));

        $processadas = 0;
        $atualizadas = 0;
        $inalteradas = 0;

        Inscricao::query()
            ->orderBy('id')
            ->chunkById($chunk, function ($inscricoes) use ($dryRun, &$processadas, &$atualizadas, &$inalteradas): void {
                foreach ($inscricoes as $inscricao) {
                    $processadas++;
                    $dados = is_array($inscricao->dados_etapa_2) ? $inscricao->dados_etapa_2 : null;

                    if (filled($inscricao->nome_completo)) {
                        $inscricao->nome_completo = NomePessoa::normalizar($inscricao->nome_completo);
                    }

                    if (is_array($dados) && isset($dados['nome_mae']) && is_string($dados['nome_mae'])) {
                        $dados['nome_mae'] = NomePessoa::normalizar($dados['nome_mae']);
                        $inscricao->dados_etapa_2 = $dados;
                    }

                    if (! $inscricao->isDirty()) {
                        $inalteradas++;

                        continue;
                    }

                    $atualizadas++;

                    if (! $dryRun) {
                        $inscricao->save();
                    }
                }
            });

        $modo = $dryRun ? ' (simulação)' : '';

        $this->info(sprintf(
            'Nomes normalizados%s: %d inscrição(ões) processada(s), %d atualizada(s), %d inalterada(s).',
            $modo,
            $processadas,
            $atualizadas,
            $inalteradas
        ));

        return self::SUCCESS;
    }
}
