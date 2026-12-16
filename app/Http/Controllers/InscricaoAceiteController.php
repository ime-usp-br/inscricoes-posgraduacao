<?php

namespace App\Http\Controllers;

use App\Enums\AceiteDisciplinaDecisao;
use App\Enums\AceiteInscricaoStatus;
use App\Http\Requests\ResponderAceiteRequest;
use App\Models\AceiteInscricao;
use App\Models\Inscricao;
use App\Services\AceiteInscricaoService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class InscricaoAceiteController extends Controller
{
    public function show(Inscricao $inscricao): View|Response
    {
        $this->garantirFluxoHabilitado();

        $aceite = $inscricao->aceiteInscricao()->with('disciplinas')->first();

        if ($aceite === null || $aceite->status === AceiteInscricaoStatus::Cancelado) {
            abort(404);
        }

        if (! $aceite->aceiteIniciado()) {
            $aceite->loadMissing('periodo');

            return response()->view('inscricao.aceite.link-nao-iniciado', [
                'inicio' => $aceite->periodo?->data_inicio_aceite,
            ], 403);
        }

        if ($aceite->estaExpirado()) {
            return response()->view('inscricao.aceite.link-expirado', [], 403);
        }

        $inscricao->loadMissing([
            'periodo',
            'disciplinaObrigatoria',
            'disciplinaOpcional1',
            'disciplinaOpcional2',
            'aceiteInscricao.disciplinas',
        ]);

        $disciplinas = $inscricao->disciplinasComResolucaoFinal();
        $ofertadas = collect($inscricao->disciplinasElegiveisParaAceite())->keyBy('slot');
        $decisoes = $aceite->disciplinas->keyBy('slot');

        $selecionados = old('aceites');

        if (! is_array($selecionados)) {
            $selecionadosBase = $ofertadas
                ->keys()
                ->filter(fn (string $slot): bool => $decisoes->get($slot)?->decisao === AceiteDisciplinaDecisao::Aceita)
                ->take(AceiteInscricao::MAX_DISCIPLINAS_ACEITAS)
                ->values()
                ->all();

            foreach ($ofertadas->keys() as $slot) {
                if (count($selecionadosBase) >= AceiteInscricao::MAX_DISCIPLINAS_ACEITAS) {
                    break;
                }

                if (in_array($slot, $selecionadosBase, true)) {
                    continue;
                }

                $decisao = $decisoes->get($slot)?->decisao;

                if ($decisao === null || $decisao === AceiteDisciplinaDecisao::Revogada) {
                    $selecionadosBase[] = $slot;
                }
            }

            $selecionados = $ofertadas
                ->keys()
                ->filter(fn (string $slot): bool => in_array($slot, $selecionadosBase, true))
                ->values()
                ->all();
        }

        $novas = [];
        foreach ($ofertadas as $slot => $item) {
            $decisao = $decisoes->get($slot)?->decisao;

            if ($decisao === null || $decisao === AceiteDisciplinaDecisao::Revogada) {
                $novas[] = $slot;
            }
        }

        $urlFormulario = URL::temporarySignedRoute(
            'inscricao.aceite.store',
            $aceite->prazo_aceite_em ?? now()->addDay(),
            ['inscricao' => $inscricao->id]
        );

        return view('inscricao.aceite.form', [
            'inscricao' => $inscricao,
            'periodo' => $inscricao->periodo,
            'aceite' => $aceite,
            'disciplinas' => $disciplinas,
            'ofertadas' => $ofertadas->all(),
            'selecionados' => array_map(fn (mixed $slot): string => is_scalar($slot) ? (string) $slot : '', $selecionados),
            'novas' => $novas,
            'urlFormulario' => $urlFormulario,
        ]);
    }

    public function store(
        ResponderAceiteRequest $request,
        Inscricao $inscricao,
        AceiteInscricaoService $service,
    ): RedirectResponse {
        $this->garantirFluxoHabilitado();

        $aceite = $inscricao->aceiteInscricao;

        if ($aceite === null) {
            abort(404);
        }

        try {
            $service->responder(
                $aceite,
                $request->slotsSelecionados(),
                $request->ip(),
                $request->userAgent()
            );
        } catch (RuntimeException|InvalidArgumentException $exception) {
            return $this->redirecionarParaShow($aceite)
                ->withErrors(['aceite' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            return $this->redirecionarParaShow($aceite)
                ->withErrors(['aceite' => 'Não foi possível salvar o aceite. Tente novamente.']);
        }

        return $this->redirecionarParaShow($aceite)
            ->with('success', 'Aceite salvo. Você pode alterar sua resposta até o fim do prazo.');
    }

    private function redirecionarParaShow(AceiteInscricao $aceite): RedirectResponse
    {
        if ($aceite->prazo_aceite_em === null || $aceite->inscricao === null) {
            return redirect()->route('home');
        }

        return redirect()->to(URL::temporarySignedRoute('inscricao.aceite.show', $aceite->prazo_aceite_em, [
            'inscricao' => $aceite->inscricao->id,
        ]));
    }

    private function garantirFluxoHabilitado(): void
    {
        abort_unless((bool) config('aceite.habilitado', false), 404);
    }
}
