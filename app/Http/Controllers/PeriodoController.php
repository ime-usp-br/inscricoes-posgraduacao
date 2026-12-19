<?php

namespace App\Http\Controllers;

use App\Exceptions\ReplicadoServiceException;
use App\Http\Requests\StorePeriodoRequest;
use App\Http\Requests\UpdatePeriodoRequest;
use App\Models\Periodo;
use App\Services\AceiteInscricaoService;
use App\Services\ReplicadoDisciplinaOfertadaService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PeriodoController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): View
    {
        $periodos = Periodo::query()
            ->orderByDesc('ano')
            ->orderByDesc('semestre')
            ->get();

        return view('periodo.index', compact('periodos'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        // if(!Auth::check()){
        //     return redirect()->route('login');
        // }elseif(!Auth::user()->hasRole('admin')){
        //     abort(403);
        // }

        $periodo = new Periodo;

        return view('periodo.create', compact('periodo'));
    }

    public function confirmar(
        StorePeriodoRequest $request,
        ReplicadoDisciplinaOfertadaService $replicadoDisciplinas,
    ): View|RedirectResponse {
        /** @var array{ano:int,semestre:int,tipo:string,nome:?string,data_inicio_inscricao:string,data_fim_inscricao:string,data_inicio_analise_secretaria:string,data_fim_analise_secretaria:string,data_inicio_analise_professor:string,data_fim_analise_professor:string,data_inicio_aceite:string,data_fim_aceite:string} $validated */
        $validated = $request->validated();

        try {
            $disciplinasReplicado = $replicadoDisciplinas->listarParaPeriodo(
                (string) $validated['data_inicio_inscricao']
            );
        } catch (ReplicadoServiceException $exception) {
            return redirect()
                ->route('periodo.create')
                ->withInput()
                ->withErrors(['replicado' => $exception->getMessage()]);
        }

        return view('periodo.confirmar', compact('validated', 'disciplinasReplicado'));
    }

    public function salvar(
        StorePeriodoRequest $request,
        ReplicadoDisciplinaOfertadaService $replicadoDisciplinas,
    ): RedirectResponse {
        /** @var array{ano:int,semestre:int,tipo:string,nome:?string,data_inicio_inscricao:string,data_fim_inscricao:string,data_inicio_analise_secretaria:string,data_fim_analise_secretaria:string,data_inicio_analise_professor:string,data_fim_analise_professor:string,data_inicio_aceite:string,data_fim_aceite:string} $validated */
        $validated = $request->validated();

        try {
            $periodo = DB::transaction(function () use ($validated, $replicadoDisciplinas): Periodo {
                $periodo = Periodo::create($validated);

                $replicadoDisciplinas->importarParaPeriodo(
                    $periodo,
                    (string) $validated['data_inicio_inscricao']
                );

                return $periodo;
            });
        } catch (ReplicadoServiceException $exception) {
            return redirect()
                ->route('periodo.create')
                ->withInput()
                ->withErrors(['replicado' => $exception->getMessage()]);
        }

        return redirect()->route('periodo.show', $periodo)
            ->with(
                'success',
                $this->mensagemResumoImportacao('Período criado com sucesso.', $periodo, $replicadoDisciplinas),
            );
    }

    public function sincronizar(
        Periodo $periodo,
        ReplicadoDisciplinaOfertadaService $replicadoDisciplinas,
    ): RedirectResponse {
        abort_unless(
            $periodo->inscricoesAbertas(),
            422,
            'Somente o período atualmente aberto pode ser sincronizado.',
        );

        $dataInicio = $periodo->data_inicio_inscricao->toDateString();

        try {
            DB::transaction(function () use ($periodo, $replicadoDisciplinas, $dataInicio): void {
                $replicadoDisciplinas->importarParaPeriodo($periodo, $dataInicio);
            });
        } catch (ReplicadoServiceException $exception) {
            return redirect()
                ->route('periodo.show', $periodo)
                ->withErrors(['replicado' => $exception->getMessage()]);
        }

        return redirect()->route('periodo.show', $periodo)
            ->with(
                'success',
                $this->mensagemResumoImportacao('Período sincronizado com sucesso.', $periodo, $replicadoDisciplinas),
            );
    }

    /**
     * Display the specified resource.
     */
    public function show(Periodo $periodo): View
    {
        return view('periodo.show', compact('periodo'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Periodo $periodo): View
    {
        return view('periodo.edit', compact('periodo'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
        UpdatePeriodoRequest $request,
        Periodo $periodo,
        AceiteInscricaoService $aceiteService,
    ): RedirectResponse {
        $prazoAnterior = $periodo->data_fim_aceite?->toDateTimeString();
        $validated = $request->validated();
        $periodo->update($validated);

        if ($periodo->data_fim_aceite?->toDateTimeString() !== $prazoAnterior) {
            $aceiteService->atualizarPrazoAceiteDoPeriodo($periodo, $periodo->data_fim_aceite, true);
        }

        return redirect()->route('periodo.index')
            ->with('success', 'Período atualizado com sucesso.');
    }

    private function mensagemResumoImportacao(
        string $prefixo,
        Periodo $periodo,
        ReplicadoDisciplinaOfertadaService $replicadoDisciplinas,
    ): string {
        $totalDisciplinas = $periodo->disciplinasOfertadas()->count();
        $resumo = $replicadoDisciplinas->resumoUltimaImportacao();
        $detalhesDocentes = [];

        if ($resumo['sincronizacao_falhou']) {
            $detalhesDocentes[] = 'não foi possível sincronizar os ministrantes; revise as atribuições';
        } else {
            $detalhesDocentes[] = "{$resumo['atribuidas']} atribuição(ões) automática(s)";

            if ($resumo['multiplos_ministrantes'] > 0) {
                $detalhesDocentes[] = "{$resumo['multiplos_ministrantes']} com múltiplos ministrantes";
            }

            if ($resumo['sem_ministrantes'] > 0) {
                $detalhesDocentes[] = "{$resumo['sem_ministrantes']} sem ministrante";
            }

            if ($resumo['sem_email'] > 0) {
                $detalhesDocentes[] = "{$resumo['sem_email']} sem e-mail definido";
            }

            if ($resumo['manuais_preservadas'] > 0) {
                $detalhesDocentes[] = "{$resumo['manuais_preservadas']} atribuição(ões) manual(is) preservada(s)";
            }
        }

        return "{$prefixo} {$totalDisciplinas} disciplina(s) importada(s) do Replicado. Docentes: "
            .implode('; ', $detalhesDocentes).'.';
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Periodo $periodo): RedirectResponse
    {
        abort_unless((bool) (auth()->user()?->canDeleteSecretariaResources()), 403, 'Somente administradores podem excluir períodos.');

        $periodo->delete();

        return redirect()->route('periodo.index')
            ->with('success', 'Período excluído com sucesso.');
    }
}
