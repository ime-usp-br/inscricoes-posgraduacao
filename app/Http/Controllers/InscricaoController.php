<?php

namespace App\Http\Controllers;

use App\Enums\InscricaoStatus;
use App\Enums\PerfilCandidato;
use App\Http\Requests\InscricaoEtapa1Request;
use App\Http\Requests\InscricaoEtapa2Request;
use App\Http\Requests\InscricaoEtapa3Request;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Services\NotificacaoCandidatoService;
use App\Support\Localidades;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class InscricaoController extends Controller
{
    public function home(): View|RedirectResponse
    {
        $periodoAtivo = Periodo::ativoParaInscricoes();

        if ($periodoAtivo === null) {
            return view('inscricao.fora-periodo');
        }

        $inscricao = $this->inscricaoAtualNaSessao($periodoAtivo->id);

        if ($inscricao !== null && $inscricao->etapa_concluida >= 3) {
            if ($inscricao->temIsencaoPendente() && config('isencao.habilitado', false)) {
                return redirect()->route('inscricao.isencao.show');
            }

            if ($inscricao->temPagamentoPendente()) {
                return redirect()->route('inscricao.pagamento');
            }

            return view('inscricao.concluida', [
                'periodo' => $periodoAtivo,
                'inscricao' => $inscricao,
            ]);
        }

        $disciplinas = DisciplinaOfertada::query()
            ->where('periodo_id', $periodoAtivo->id)
            ->orderBy('departamento')
            ->orderBy('codigo')
            ->get();

        $passo = 1;
        if ($inscricao !== null) {
            if ($inscricao->etapa_concluida === 1) {
                $passo = 2;
            } elseif ($inscricao->etapa_concluida === 2) {
                $passo = 3;
            }
        }

        return view('inscricao.home', [
            'periodo' => $periodoAtivo,
            'inscricao' => $inscricao,
            'disciplinas' => $disciplinas,
            'passo' => $passo,
            'paises' => Localidades::paises(),
            'estadosBrasileiros' => Localidades::estadosBrasileiros(),
        ]);
    }

    public function storeEtapa1(InscricaoEtapa1Request $request): RedirectResponse
    {
        $periodoAtivo = Periodo::ativoParaInscricoes();
        if ($periodoAtivo === null) {
            return redirect()->route('home')->withErrors(['periodo' => 'Não há período de inscrições ativo.']);
        }

        $validated = $request->validated();
        $perfilValidado = $validated['perfil'] ?? null;
        $perfil = PerfilCandidato::from(
            is_string($perfilValidado) ? $perfilValidado : PerfilCandidato::PublicoExterno->value
        );
        $alunoUsp = $perfil === PerfilCandidato::AlunoUspRegular;
        $numeroUsp = $perfil->usaNumeroUsp() ? ($validated['numero_usp'] ?? null) : null;

        $existente = $this->inscricaoAtualNaSessao($periodoAtivo->id);

        if ($existente !== null && $existente->etapa_concluida >= 2) {
            return redirect()->route('home')->withErrors(['fluxo' => 'Para alterar a primeira etapa, reinicie a inscrição.']);
        }

        if ($existente !== null && $existente->etapa_concluida === 1) {
            Storage::disk('local')->deleteDirectory('inscricoes/'.$existente->id);
            $existente->update([
                'nome_completo' => $validated['nome_completo'],
                'email' => $validated['email'],
                'perfil' => $perfil,
                'aluno_usp' => $alunoUsp,
                'numero_usp' => $numeroUsp,
                'dados_etapa_2' => null,
                'disciplina_obrigatoria_id' => null,
                'justificativa_disciplina_obrigatoria' => null,
                'disciplina_opcional_1_id' => null,
                'justificativa_disciplina_opcional_1' => null,
                'disciplina_opcional_2_id' => null,
                'justificativa_disciplina_opcional_2' => null,
                'concluido_em' => null,
            ]);
        } else {
            $inscricao = Inscricao::query()->create([
                'periodo_id' => $periodoAtivo->id,
                'nome_completo' => $validated['nome_completo'],
                'email' => $validated['email'],
                'perfil' => $perfil,
                'aluno_usp' => $alunoUsp,
                'numero_usp' => $numeroUsp,
                'dados_etapa_2' => null,
                'etapa_concluida' => 1,
            ]);
            session(['inscricao_id' => $inscricao->id]);
        }

        return redirect()->route('home')->with('success', 'Dados da etapa 1 salvos. Continue para a etapa 2.');
    }

    public function storeEtapa2(InscricaoEtapa2Request $request): RedirectResponse
    {
        $periodoAtivo = Periodo::ativoParaInscricoes();
        if ($periodoAtivo === null) {
            return redirect()->route('home')->withErrors(['periodo' => 'Não há período de inscrições ativo.']);
        }

        $inscricao = $this->inscricaoAtualNaSessao($periodoAtivo->id);
        if ($inscricao === null || $inscricao->etapa_concluida !== 1) {
            return redirect()->route('home')->withErrors(['sessao' => 'Sessão inválida ou etapa incorreta. Reinicie a inscrição.']);
        }

        $validated = $request->validated();

        if ($inscricao->perfilEfetivo() === PerfilCandidato::AlunoUspRegular) {
            $dados = [
                'tipo' => 'usp',
                'unidade' => $validated['unidade'],
                'pdf_comprovante_matricula' => $this->storePdf($inscricao, $this->singleUploadedFile($request, 'pdf_comprovante_matricula'), 'comprovante_matricula'),
                'pdf_historico_escolar' => $this->storePdf($inscricao, $this->singleUploadedFile($request, 'pdf_historico_escolar'), 'historico_escolar'),
            ];
        } else {
            $perfil = $inscricao->perfilEfetivo();
            $ehExAlunoUsp = $perfil === PerfilCandidato::ExAlunoUspRegular;
            $estrangeiro = ($validated['estrangeiro'] ?? 'nao') === 'sim';
            $paisNascimento = is_string($validated['pais_nascimento'] ?? null) ? $validated['pais_nascimento'] : '';
            $estadoNascimento = Localidades::ehBrasil($paisNascimento)
                ? (is_string($validated['estado_nascimento'] ?? null) ? $validated['estado_nascimento'] : null)
                : null;
            $dados = [
                'tipo' => $ehExAlunoUsp ? 'ex_aluno_usp' : 'nao_usp',
                'pos_graduacao_externo' => $validated['pos_graduacao_externo'],
                'nome_programa_externo' => $validated['nome_programa_externo'] ?? null,
                'formado_graduacao_usp' => $ehExAlunoUsp ? 'sim' : $validated['formado_graduacao_usp'],
                'curso_usp_anterior' => $ehExAlunoUsp ? 'sim' : $validated['curso_usp_anterior'],
                'data_nascimento' => $validated['data_nascimento'],
                'genero' => $validated['genero'],
                'nome_mae' => $validated['nome_mae'],
                'cpf' => $validated['cpf'],
                'rg_rne_rnm' => $validated['rg_rne_rnm'],
                'visto_estudante_mercosul' => $validated['visto_estudante_mercosul'] ?? null,
                'orgao_expedidor' => $validated['orgao_expedidor'],
                'estado_expedicao' => $validated['estado_expedicao'],
                'data_expedicao' => $validated['data_expedicao'],
                'pais_nascimento' => $paisNascimento,
                'estado_nascimento' => $estadoNascimento,
                'municipio_provincia' => $validated['municipio_provincia'],
                'nacionalidade' => $validated['nacionalidade'],
                'endereco_completo' => $validated['endereco_completo'],
                'cep' => $validated['cep'],
                'telefone' => $validated['telefone'],
                'estrangeiro' => $estrangeiro,
                'pdf_diploma_graduacao' => $this->storePdf($inscricao, $this->singleUploadedFile($request, 'pdf_diploma_graduacao'), 'diploma_graduacao'),
                'pdf_historico_graduacao' => $this->storePdf($inscricao, $this->singleUploadedFile($request, 'pdf_historico_graduacao'), 'historico_graduacao'),
                'pdf_rg_rne_rnm' => $this->storePdf($inscricao, $this->singleUploadedFile($request, 'pdf_rg_rne_rnm'), 'rg_rne_rnm'),
                'pdf_cpf' => $this->storePdf($inscricao, $this->singleUploadedFile($request, 'pdf_cpf'), 'cpf'),
            ];
            if ($estrangeiro) {
                $dados['pdf_passaporte'] = $this->storePdf($inscricao, $this->singleUploadedFile($request, 'pdf_passaporte'), 'passaporte');
                $dados['pdf_visto_estudante_mercosul'] = $this->storePdf($inscricao, $this->singleUploadedFile($request, 'pdf_visto_estudante_mercosul'), 'visto_estudante_mercosul');
            }
        }

        $inscricao->update([
            'dados_etapa_2' => $dados,
            'etapa_concluida' => 2,
        ]);

        return redirect()->route('home')->with('success', 'Dados da etapa 2 salvos. Selecione as disciplinas na etapa 3.');
    }

    public function storeEtapa3(
        InscricaoEtapa3Request $request,
        NotificacaoCandidatoService $notificacoes,
    ): RedirectResponse {
        $periodoAtivo = Periodo::ativoParaInscricoes();
        if ($periodoAtivo === null) {
            return redirect()->route('home')->withErrors(['periodo' => 'Não há período de inscrições ativo.']);
        }

        $inscricao = $this->inscricaoAtualNaSessao($periodoAtivo->id);
        if ($inscricao === null || $inscricao->etapa_concluida !== 2) {
            return redirect()->route('home')->withErrors(['sessao' => 'Sessão inválida ou etapa incorreta.']);
        }

        $validated = $request->validated();
        $op1 = $request->filled('disciplina_opcional_1_id') ? $request->integer('disciplina_opcional_1_id') : null;
        $op2 = $request->filled('disciplina_opcional_2_id') ? $request->integer('disciplina_opcional_2_id') : null;

        $inscricao->update([
            'disciplina_obrigatoria_id' => $request->integer('disciplina_obrigatoria_id'),
            'justificativa_disciplina_obrigatoria' => $validated['justificativa_disciplina_obrigatoria'],
            'disciplina_opcional_1_id' => $op1,
            'justificativa_disciplina_opcional_1' => $validated['justificativa_disciplina_opcional_1'] ?? null,
            'disciplina_opcional_2_id' => $op2,
            'justificativa_disciplina_opcional_2' => $validated['justificativa_disciplina_opcional_2'] ?? null,
            'etapa_concluida' => 3,
            'concluido_em' => now(),
            'status' => InscricaoStatus::Inscrito,
        ]);

        $inscricao->refresh();
        $inscricao->load(['disciplinaObrigatoria', 'disciplinaOpcional1', 'disciplinaOpcional2']);
        $inscricao->sincronizarPagamentosDisciplinas();
        $inscricao->save();

        $notificacoes->inscricaoEnviada($inscricao);

        if ($inscricao->temPagamentoPendente()) {
            return redirect()
                ->route('inscricao.pagamento')
                ->with('success', 'Inscrição registrada. Conclua o pagamento via Pix para finalizar.');
        }

        return redirect()->route('home')->with('success', 'Inscrição enviada com sucesso.');
    }

    public function reiniciar(): RedirectResponse
    {
        $id = $this->inscricaoIdFromSession();
        if ($id === null) {
            return redirect()->route('home');
        }

        $inscricao = Inscricao::query()->whereKey($id)->first();
        if ($inscricao === null) {
            session()->forget('inscricao_id');

            return redirect()->route('home');
        }

        if (! $inscricao->podeSerReiniciada()) {
            $mensagem = $inscricao->etapa_concluida >= 3
                ? 'A inscrição já foi concluída e não pode ser reiniciada.'
                : 'A inscrição já possui etapas em andamento e não pode ser reiniciada.';

            return redirect()->route('home')->withErrors(['fluxo' => $mensagem]);
        }

        $inscricao->delete();
        session()->forget('inscricao_id');

        return redirect()->route('home');
    }

    private function inscricaoIdFromSession(): ?int
    {
        $raw = session('inscricao_id');
        if (is_int($raw)) {
            return $raw;
        }
        if (is_string($raw) && ctype_digit($raw)) {
            return (int) $raw;
        }

        return null;
    }

    private function inscricaoAtualNaSessao(int $periodoAtivoId): ?Inscricao
    {
        $id = $this->inscricaoIdFromSession();
        if ($id === null) {
            return null;
        }
        $inscricao = Inscricao::query()
            ->with(['periodo', 'disciplinaObrigatoria', 'disciplinaOpcional1', 'disciplinaOpcional2'])
            ->whereKey($id)
            ->first();
        if ($inscricao === null || (int) $inscricao->periodo_id !== $periodoAtivoId) {
            session()->forget('inscricao_id');

            return null;
        }

        return $inscricao;
    }

    private function singleUploadedFile(FormRequest $request, string $key): ?UploadedFile
    {
        $file = $request->file($key);

        return $file instanceof UploadedFile ? $file : null;
    }

    private function storePdf(Inscricao $inscricao, ?UploadedFile $file, string $prefix): string
    {
        if ($file === null || ! $file->isValid()) {
            return '';
        }

        $nome = $prefix.'_'.uniqid('', true).'.pdf';
        $path = $file->storeAs('inscricoes/'.$inscricao->id, $nome, 'local');

        return is_string($path) ? $path : '';
    }
}
