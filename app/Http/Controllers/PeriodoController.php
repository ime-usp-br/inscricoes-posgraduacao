<?php

namespace App\Http\Controllers;

use App\Exceptions\ReplicadoServiceException;
use App\Http\Requests\StorePeriodoRequest;
use App\Http\Requests\UpdatePeriodoRequest;
use App\Models\Periodo;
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
        /** @var array{ano:int,semestre:int,data_inicio_inscricao:string,data_fim_inscricao:string} $validated */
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
        /** @var array{ano:int,semestre:int,data_inicio_inscricao:string,data_fim_inscricao:string} $validated */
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

        return redirect()->route('periodo.show', $periodo)
            ->with(
                'success',
                "Período criado com sucesso. {$totalDisciplinas} disciplina(s) importada(s) do Replicado. Docentes: "
                    .implode('; ', $detalhesDocentes).'.',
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
    public function update(UpdatePeriodoRequest $request, Periodo $periodo): RedirectResponse
    {
        $validated = $request->validated();
        $periodo->update($validated);

        return redirect()->route('periodo.index')
            ->with('success', 'Período atualizado com sucesso.');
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
