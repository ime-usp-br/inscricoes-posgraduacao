<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Inscricao;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait DownloadsInscricaoPdf
{
    /**
     * @var list<string>
     */
    protected array $pdfsIdentidadeOcultosAoProfessor = [
        'pdf_cpf',
        'pdf_rg_rne_rnm',
        'pdf_passaporte',
        'pdf_visto_estudante_mercosul',
    ];

    protected function streamInscricaoPdf(Inscricao $inscricao, string $campo): StreamedResponse
    {
        return Storage::disk('local')->download($this->pathInscricaoPdf($inscricao, $campo));
    }

    /**
     * Serve o PDF para exibição embutida (iframe/visualizador), sem forçar
     * o download. O nome de arquivo original não é usado: o visualizador só
     * precisa do conteúdo.
     */
    protected function visualizarInscricaoPdf(Inscricao $inscricao, string $campo): StreamedResponse
    {
        $path = $this->pathInscricaoPdf($inscricao, $campo);

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    /**
     * Valida o campo e o caminho armazenado antes de qualquer entrega,
     * garantindo que o PDF pertence à inscrição informada.
     */
    private function pathInscricaoPdf(Inscricao $inscricao, string $campo): string
    {
        if (! str_starts_with($campo, 'pdf_')) {
            abort(404);
        }

        /** @var array<string, mixed>|null $dados */
        $dados = $inscricao->dados_etapa_2;
        if (! is_array($dados) || ! isset($dados[$campo]) || ! is_string($dados[$campo])) {
            abort(404);
        }

        $path = $dados[$campo];
        $prefix = 'inscricoes/'.$inscricao->id.'/';
        if (! str_starts_with($path, $prefix)) {
            abort(403);
        }

        if (! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return $path;
    }
}
