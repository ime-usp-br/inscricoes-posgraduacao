<?php

namespace App\Http\Controllers;

use App\Enums\AceiteInscricaoStatus;
use App\Models\Inscricao;
use App\Support\LinksInscricao;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;

class InscricaoAcompanhamentoController extends Controller
{
    public function show(Inscricao $inscricao): View
    {
        $inscricao->load([
            'periodo',
            'disciplinaObrigatoria',
            'disciplinaOpcional1',
            'disciplinaOpcional2',
            'solicitacaoIsencao',
            'aceiteInscricao.disciplinas',
        ]);

        $periodo = $inscricao->periodo;
        $urlRetomar = null;

        if ($inscricao->etapa_concluida < 3 && $periodo?->inscricoesAbertas()) {
            $urlRetomar = LinksInscricao::retomar($inscricao);
        }

        $urlPagamento = null;
        if ($inscricao->etapa_concluida >= 3 && $inscricao->temPagamentoPendente()) {
            $expiracao = $inscricao->prazoPagamento();
            if ($expiracao === null || $expiracao->isPast()) {
                $expiracao = now()->addDays(LinksInscricao::validadeDias());
            }

            $urlPagamento = URL::temporarySignedRoute('inscricao.pagamento.assinada', $expiracao, [
                'inscricao' => $inscricao->id,
            ]);
        }

        $urlIsencao = null;
        if (
            (bool) config('isencao.habilitado', false)
            && $inscricao->etapa_concluida >= 3
            && ($inscricao->solicitacaoIsencao !== null || $inscricao->podeSolicitarIsencao())
        ) {
            $expiracao = now()->addDays(LinksInscricao::validadeDias());
            $urlIsencao = URL::temporarySignedRoute('inscricao.isencao.assinada', $expiracao, [
                'inscricao' => $inscricao->id,
            ]);
        }

        $urlAceite = null;
        $aceite = $inscricao->aceiteInscricao;
        if (
            (bool) config('aceite.habilitado', false)
            && $aceite !== null
            && $aceite->status !== AceiteInscricaoStatus::Cancelado
            && $aceite->prazo_aceite_em !== null
            && $aceite->prazo_aceite_em->isFuture()
        ) {
            $urlAceite = URL::temporarySignedRoute('inscricao.aceite.show', $aceite->prazo_aceite_em, [
                'inscricao' => $inscricao->id,
            ]);
        }

        $disciplinas = $inscricao->disciplinasComResolucaoFinal();
        foreach ($disciplinas as &$item) {
            $item['resultado_label'] = match ($item['resultado']) {
                'aprovada' => 'Aprovada',
                'reprovada_secretaria' => 'Reprovada pela Secretaria',
                'reprovada_professor' => 'Reprovada pelo professor',
                default => 'Em análise',
            };
        }
        unset($item);

        return view('inscricao.acompanhar', [
            'inscricao' => $inscricao,
            'periodo' => $periodo,
            'disciplinas' => $disciplinas,
            'resumoPagamento' => $inscricao->resumoPagamento(),
            'urlRetomar' => $urlRetomar,
            'urlPagamento' => $urlPagamento,
            'urlIsencao' => $urlIsencao,
            'urlAceite' => $urlAceite,
        ]);
    }

    public function retomar(Inscricao $inscricao): RedirectResponse
    {
        $periodo = $inscricao->periodo;

        if ($inscricao->etapa_concluida < 3 && ($periodo === null || ! $periodo->inscricoesAbertas())) {
            return redirect()->route('home')->withErrors([
                'periodo' => 'O período de inscrições não está aberto.',
            ]);
        }

        session(['inscricao_id' => $inscricao->id]);

        return redirect()->route('home');
    }
}
