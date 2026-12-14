<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RedirecionaParaShowInscricao;
use App\Http\Requests\DecidirSolicitacaoIsencaoRequest;
use App\Models\Inscricao;
use App\Models\SolicitacaoIsencaoDocumento;
use App\Services\SolicitacaoIsencaoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SolicitacaoIsencaoAdminController extends Controller
{
    use RedirecionaParaShowInscricao;

    public function decidir(
        DecidirSolicitacaoIsencaoRequest $request,
        Inscricao $inscricao,
        SolicitacaoIsencaoService $service,
    ): RedirectResponse {
        $solicitacao = $inscricao->solicitacaoIsencao;

        if ($solicitacao === null) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors(['isencao' => 'Não há solicitação de isenção para esta inscrição.']);
        }

        $usuario = Auth::user();

        if ($usuario === null) {
            abort(403);
        }

        $decisao = $request->string('decisao')->toString();
        $aprovada = $decisao === 'aprovar';

        try {
            $service->decidir(
                $solicitacao,
                $usuario,
                $aprovada,
                is_string($request->input('resposta_secretaria')) ? $request->input('resposta_secretaria') : null,
                is_string($request->input('motivo_reprovacao')) ? $request->input('motivo_reprovacao') : null,
            );
        } catch (\Throwable $exception) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors(['isencao' => $exception->getMessage()]);
        }

        $mensagem = $aprovada
            ? 'Solicitação de isenção aprovada.'
            : 'Solicitação de isenção reprovada.';

        return redirect()
            ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
            ->with('success', $mensagem);
    }

    public function estender(
        Request $request,
        Inscricao $inscricao,
        SolicitacaoIsencaoService $service,
    ): RedirectResponse {
        $validator = Validator::make($request->all(), [
            'prazo_pagamento' => ['required', 'date'],
        ]);

        if ($validator->fails()) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors($validator);
        }

        $solicitacao = $inscricao->solicitacaoIsencao;

        if ($solicitacao === null) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors(['isencao' => 'Não há solicitação de isenção para esta inscrição.']);
        }

        $prazo = $request->input('prazo_pagamento');

        try {
            $service->estenderPrazo($solicitacao, Carbon::parse(is_string($prazo) ? $prazo : now()->toDateTimeString()));
        } catch (\Throwable $exception) {
            return redirect()
                ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors(['isencao' => $exception->getMessage()]);
        }

        return redirect()
            ->route('inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
            ->with('success', 'Prazo de pagamento da isenção estendido.');
    }

    public function documento(Inscricao $inscricao, SolicitacaoIsencaoDocumento $documento): StreamedResponse
    {
        return $this->entregarDocumento($inscricao, $documento, inline: false);
    }

    public function visualizarDocumento(Inscricao $inscricao, SolicitacaoIsencaoDocumento $documento): StreamedResponse
    {
        return $this->entregarDocumento($inscricao, $documento, inline: true);
    }

    /**
     * Entrega o anexo da isenção somente quando ele pertence à inscrição
     * informada na URL, para que a Secretaria não acesse documentos de
     * outra inscrição trocando o id na rota.
     */
    private function entregarDocumento(
        Inscricao $inscricao,
        SolicitacaoIsencaoDocumento $documento,
        bool $inline,
    ): StreamedResponse {
        $documento->loadMissing('solicitacaoIsencao');

        abort_unless($documento->solicitacaoIsencao?->inscricao_id === $inscricao->id, 404);

        $disco = config('isencao.documentos.disco', 'local');
        $disco = is_string($disco) ? $disco : 'local';

        abort_unless(Storage::disk($disco)->exists($documento->path), 404);

        if ($inline) {
            return Storage::disk($disco)->response($documento->path, $documento->nome_original, [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
            ], 'inline');
        }

        return Storage::disk($disco)->download($documento->path, $documento->nome_original);
    }
}
