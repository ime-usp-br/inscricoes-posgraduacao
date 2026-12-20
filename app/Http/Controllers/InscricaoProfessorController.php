<?php

namespace App\Http\Controllers;

use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Http\Controllers\Concerns\DownloadsInscricaoPdf;
use App\Http\Controllers\Concerns\RedirecionaParaShowInscricao;
use App\Http\Requests\AprovarDisciplinaProfessorRequest;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use App\Services\AceiteInscricaoService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InscricaoProfessorController extends Controller
{
    use DownloadsInscricaoPdf;
    use RedirecionaParaShowInscricao;

    public function index(Request $request): View
    {
        $usuario = $this->usuario();
        $filtros = $this->resolverFiltros($request, $usuario);

        $disciplinas = DisciplinaOfertada::query()
            ->with('periodo')
            ->where('periodo_id', $filtros['periodoAtivoId'])
            ->when(! $usuario->isAdmin(), fn (Builder $q) => $q->responsavelPor($usuario))
            ->orderByDesc('periodo_id')
            ->orderBy('departamento')
            ->orderBy('codigo')
            ->get();

        $inscricoes = $this->consultarListagem($filtros, $usuario)
            ->with(['periodo', 'disciplinaObrigatoria', 'disciplinaOpcional1', 'disciplinaOpcional2'])
            ->paginate(20)
            ->withQueryString();
        Inscricao::atribuirFlagDuplicataPorEmail($inscricoes);

        $limparFiltros = $filtros['search'] !== '' || $filtros['disciplinaId'] > 0;

        return view('inscricao.professor.index', compact(
            'inscricoes',
            'disciplinas',
            'limparFiltros',
        ) + [
            'search' => $filtros['search'],
            'disciplinaId' => $filtros['disciplinaId'],
            'semPeriodoAtivo' => $filtros['semPeriodoAtivo'],
        ]);
    }

    /**
     * Resolve os filtros da listagem do professor, ignorando disciplina que o
     * usuário não pode avaliar (mesmo reset do select).
     *
     * @return array{search: string, disciplinaId: int, periodoAtivoId: int, semPeriodoAtivo: bool}
     */
    private function resolverFiltros(Request $request, User $usuario): array
    {
        $search = trim($request->string('q')->toString());
        $disciplinaId = $request->integer('disciplina_id');

        $periodoAtivo = Periodo::ativoParaAnaliseProfessor();
        $semPeriodoAtivo = $periodoAtivo === null;
        $periodoAtivoId = $periodoAtivo === null ? 0 : $periodoAtivo->id;

        if ($disciplinaId > 0 && ! DisciplinaOfertada::query()
            ->where('periodo_id', $periodoAtivoId)
            ->when(! $usuario->isAdmin(), fn (Builder $q) => $q->responsavelPor($usuario))
            ->whereKey($disciplinaId)
            ->exists()) {
            $disciplinaId = 0;
        }

        return [
            'search' => $search,
            'disciplinaId' => $disciplinaId,
            'periodoAtivoId' => $periodoAtivoId,
            'semPeriodoAtivo' => $semPeriodoAtivo,
        ];
    }

    /**
     * Monta a consulta da listagem (sem paginação) na ordenação canônica
     * (concluido_em DESC, id DESC), reaproveitada pela navegação Anterior/Próxima:
     * só período ativo e inscrições sob responsabilidade do usuário.
     *
     * @param  array{search: string, disciplinaId: int, periodoAtivoId: int, semPeriodoAtivo: bool}  $filtros
     * @return Builder<Inscricao>
     */
    private function consultarListagem(array $filtros, User $usuario): Builder
    {
        $query = Inscricao::query()
            ->where('etapa_concluida', '>=', 3)
            ->avaliavelPeloProfessor($usuario)
            ->orderByDesc('concluido_em')
            ->orderByDesc('id');

        if ($filtros['search'] !== '') {
            $query->where('nome_completo', 'like', '%'.$filtros['search'].'%');
        }

        $query->where('periodo_id', $filtros['periodoAtivoId']);

        if ($filtros['disciplinaId'] > 0) {
            $slots = [
                ['disciplina_obrigatoria_id', 'aprovacao_obrigatoria_secretaria'],
                ['disciplina_opcional_1_id', 'aprovacao_opcional_1_secretaria'],
                ['disciplina_opcional_2_id', 'aprovacao_opcional_2_secretaria'],
            ];

            $query->where(function (Builder $q) use ($filtros, $slots, $usuario): void {
                foreach ($slots as [$campoDisciplina, $campoAprovacao]) {
                    $q->orWhere(function (Builder $slot) use ($filtros, $campoDisciplina, $campoAprovacao, $usuario): void {
                        $slot->where($campoDisciplina, $filtros['disciplinaId']);

                        // Para o professor, a disciplina só conta quando o slot está
                        // aprovado pela Secretaria, ou seja, elegível para avaliação.
                        if (! $usuario->isAdmin()) {
                            $slot->where($campoAprovacao, AprovacaoSecretariaDisciplina::Aprovado);
                        }
                    });
                }
            });
        }

        return $query;
    }

    /**
     * Vizinhas da inscrição na ordenação da listagem (concluido_em DESC, id DESC),
     * restritas aos filtros ativos e ao escopo do professor. "anterior" é a linha
     * acima (mais recente) e "proxima" a de baixo (mais antiga); null nas pontas.
     *
     * @return array{anterior: string|null, proxima: string|null}
     */
    private function vizinhasDaInscricao(Inscricao $inscricao, Request $request, User $usuario): array
    {
        $em = $inscricao->concluido_em;

        if ($em === null) {
            return ['anterior' => null, 'proxima' => null];
        }

        $filtros = $this->resolverFiltros($request, $usuario);
        $contexto = $this->contextoListagem($request);

        $anterior = $this->consultarListagem($filtros, $usuario)
            ->where(function (Builder $q) use ($em, $inscricao): void {
                $q->where('concluido_em', '>', $em)
                    ->orWhere(function (Builder $igual) use ($em, $inscricao): void {
                        $igual->where('concluido_em', $em)->where('id', '>', $inscricao->id);
                    });
            })
            // reorder(): descarta a ordenação DESC da listagem antes de
            // procurar a linha imediatamente acima (a mais próxima mais nova).
            ->reorder()
            ->orderBy('concluido_em')
            ->orderBy('id')
            ->first(['id']);

        $proxima = $this->consultarListagem($filtros, $usuario)
            ->where(function (Builder $q) use ($em, $inscricao): void {
                $q->where('concluido_em', '<', $em)
                    ->orWhere(function (Builder $igual) use ($em, $inscricao): void {
                        $igual->where('concluido_em', $em)->where('id', '<', $inscricao->id);
                    });
            })
            ->reorder()
            ->orderByDesc('concluido_em')
            ->orderByDesc('id')
            ->first(['id']);

        return [
            'anterior' => $anterior === null
                ? null
                : route('professor.inscricoes.show', array_merge(['inscricao' => $anterior->id], $contexto)),
            'proxima' => $proxima === null
                ? null
                : route('professor.inscricoes.show', array_merge(['inscricao' => $proxima->id], $contexto)),
        ];
    }

    public function show(Inscricao $inscricao, Request $request): View
    {
        $this->garantirInscricaoDoPeriodoAtivo($inscricao);

        $usuario = $this->usuario();

        if ($inscricao->disciplinasParaAprovacaoProfessorDe($usuario) === []) {
            abort(404);
        }

        $inscricao->load([
            'periodo',
            'disciplinaObrigatoria',
            'disciplinaOpcional1',
            'disciplinaOpcional2',
        ]);
        Inscricao::atribuirFlagDuplicataPorEmail([$inscricao]);

        $vizinhas = $this->vizinhasDaInscricao($inscricao, $request, $usuario);

        return view('inscricao.professor.show', compact('inscricao', 'vizinhas'));
    }

    public function download(Inscricao $inscricao, string $campo): StreamedResponse
    {
        $this->autorizarAcessoAoArquivo($inscricao, $campo);

        return $this->streamInscricaoPdf($inscricao, $campo);
    }

    public function visualizar(Inscricao $inscricao, string $campo): StreamedResponse
    {
        $this->autorizarAcessoAoArquivo($inscricao, $campo);

        return $this->visualizarInscricaoPdf($inscricao, $campo);
    }

    /**
     * Regras comuns a download e visualização: período ativo, vínculo docente
     * e bloqueio dos documentos de identidade para professores.
     */
    private function autorizarAcessoAoArquivo(Inscricao $inscricao, string $campo): void
    {
        $this->garantirInscricaoDoPeriodoAtivo($inscricao);

        if ($inscricao->disciplinasParaAprovacaoProfessorDe($this->usuario()) === []) {
            abort(404);
        }

        if (in_array($campo, $this->pdfsIdentidadeOcultosAoProfessor, true)) {
            abort(403);
        }
    }

    public function aprovarDisciplinaProfessor(
        AprovarDisciplinaProfessorRequest $request,
        Inscricao $inscricao,
        AceiteInscricaoService $aceiteService,
    ): RedirectResponse {
        return $this->processarAprovacaoProfessor($request, $inscricao, true, $aceiteService);
    }

    public function reprovarDisciplinaProfessor(
        AprovarDisciplinaProfessorRequest $request,
        Inscricao $inscricao,
        AceiteInscricaoService $aceiteService,
    ): RedirectResponse {
        return $this->processarAprovacaoProfessor($request, $inscricao, false, $aceiteService);
    }

    private function processarAprovacaoProfessor(
        AprovarDisciplinaProfessorRequest $request,
        Inscricao $inscricao,
        bool $aprovar,
        AceiteInscricaoService $aceiteService,
    ): RedirectResponse {
        $this->garantirInscricaoDoPeriodoAtivo($inscricao);

        $slot = $request->string('disciplina')->toString();

        Gate::authorize('avaliarDisciplinaComoProfessor', [$inscricao, $slot]);

        if ($inscricao->etapa_concluida < 3) {
            return redirect()
                ->route('professor.inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors(['aprovacao' => 'A inscrição ainda não foi concluída pelo candidato.']);
        }

        if ($inscricao->aprovacaoSecretariaParaSlot($slot) !== AprovacaoSecretariaDisciplina::Aprovado) {
            return redirect()
                ->route('professor.inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->withErrors(['aprovacao' => 'Esta disciplina ainda não está disponível para avaliação nesta etapa.']);
        }

        $aprovacaoAtual = $inscricao->aprovacaoProfessorParaSlot($slot);

        if ($aprovar && $aprovacaoAtual === AprovacaoProfessorDisciplina::Aprovado) {
            return redirect()
                ->route('professor.inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->with('info', 'Esta disciplina já está aprovada pelo professor.');
        }

        if (! $aprovar && $aprovacaoAtual === AprovacaoProfessorDisciplina::Reprovado) {
            return redirect()
                ->route('professor.inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
                ->with('info', 'Esta disciplina já está reprovada pelo professor.');
        }

        if ($aprovar) {
            $inscricao->marcarDisciplinaAprovadaPeloProfessor($slot);
            $mensagem = 'aprovada';
        } else {
            $inscricao->marcarDisciplinaReprovadaPeloProfessor($slot);
            $mensagem = 'reprovada';
        }

        $aceiteService->sincronizarDecisoesComAprovacoes($inscricao);

        $inscricao->load([
            'disciplinaObrigatoria',
            'disciplinaOpcional1',
            'disciplinaOpcional2',
        ]);

        $codigo = match ($slot) {
            'obrigatoria' => $inscricao->disciplinaObrigatoria?->codigo_completo,
            'opcional_1' => $inscricao->disciplinaOpcional1?->codigo_completo,
            'opcional_2' => $inscricao->disciplinaOpcional2?->codigo_completo,
            default => null,
        };

        return redirect()
            ->route('professor.inscricoes.show', $this->parametrosShowInscricao($inscricao, $request))
            ->with('success', "Disciplina {$codigo} {$mensagem} pelo professor.");
    }

    private function garantirInscricaoDoPeriodoAtivo(Inscricao $inscricao): void
    {
        $periodoAtivo = Periodo::ativoParaAnaliseProfessor();

        abort_unless(
            $periodoAtivo !== null && (int) $inscricao->periodo_id === (int) $periodoAtivo->id,
            404,
        );
    }

    private function usuario(): User
    {
        $usuario = Auth::user();

        abort_unless($usuario instanceof User, 403);

        return $usuario;
    }
}
