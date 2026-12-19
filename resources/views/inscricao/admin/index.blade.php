<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                Inscrições
            </h2>
            <x-back-link :href="route('secretaria')" label="Voltar à Secretaria" />
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            @include('inscricao._flash-aprovacao')
            @if ($errors->any() && ! $errors->has('aprovacao'))
                <div class="rounded-md bg-red-50 dark:bg-red-900/30 p-4 text-red-800 dark:text-red-200 text-sm space-y-1">
                    @foreach ($errors->all() as $erro)
                        <p>{{ $erro }}</p>
                    @endforeach
                </div>
            @endif

            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-4">
                    <form method="GET" action="{{ route('inscricoes.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-3">
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Busca por nome</label>
                            <input type="search" name="q" value="{{ $search }}" placeholder="Nome completo..."
                                   class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm focus:border-blue-500 focus:ring-blue-500" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Período</label>
                            <select name="periodo_id" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm">
                                <option value="" @selected($todosPeriodos)>Todos</option>
                                @foreach ($periodos as $p)
                                    <option value="{{ $p->id }}" @selected((int) $periodoId === (int) $p->id)>
                                        {{ $p->nomeExibicao() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Disciplina</label>
                            <select name="disciplina_id" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm">
                                <option value="">Todas</option>
                                @foreach ($disciplinas as $d)
                                    <option value="{{ $d->id }}" @selected((int) $disciplinaId === (int) $d->id)>
                                        {{ $d->codigo_completo }} — {{ $d->nome }}
                                        @if ($d->periodo)
                                            ({{ $d->periodo->nomeExibicao() }})
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Aprovação</label>
                            <select name="aprovacao" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm">
                                <option value="">Todas</option>
                                <optgroup label="Secretaria">
                                    <option value="secretaria_pendente" @selected($filtroAprovacao === 'secretaria_pendente')>Com pendências na Secretaria</option>
                                    <option value="secretaria_aprovada" @selected($filtroAprovacao === 'secretaria_aprovada')>Aprovada pela Secretaria</option>
                                    <option value="secretaria_reprovada" @selected($filtroAprovacao === 'secretaria_reprovada')>Reprovada pela Secretaria</option>
                                </optgroup>
                                <optgroup label="Professor">
                                    <option value="professor_pendente" @selected($filtroAprovacao === 'professor_pendente')>Com pendências do professor</option>
                                    <option value="professor_aprovada" @selected($filtroAprovacao === 'professor_aprovada')>Aprovada pelo professor</option>
                                    <option value="professor_reprovada" @selected($filtroAprovacao === 'professor_reprovada')>Reprovada pelo professor</option>
                                </optgroup>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Pagamento</label>
                            <select name="pagamento" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm">
                                <option value="" @selected($filtroPagamento === '')>Todos</option>
                                <option value="em_aberto" @selected($filtroPagamento === 'em_aberto')>Pagamento/isenção em aberto</option>
                                <option value="aguardando_isencao" @selected($filtroPagamento === 'aguardando_isencao')>Aguardando isenção</option>
                                <option value="quitado" @selected($filtroPagamento === 'quitado')>Quitado</option>
                                <option value="nao_aplicavel" @selected($filtroPagamento === 'nao_aplicavel')>Não aplicável</option>
                            </select>
                        </div>
                        <div class="md:col-span-2 flex items-end">
                            <button type="submit" class="inline-flex w-full justify-center rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-gray-800 dark:bg-gray-200 dark:text-gray-900 dark:hover:bg-white">
                                Filtrar
                            </button>
                        </div>
                    </form>

                    @if ($limparFiltros)
                        <div class="flex justify-end">
                            <a href="{{ route('inscricoes.index') }}"
                               class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-1.5 text-sm font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                Limpar filtros
                            </a>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-end justify-between gap-3 rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                        <div class="text-sm text-gray-600 dark:text-gray-400">
                            <p class="font-medium text-gray-800 dark:text-gray-200">Relatório de inscrições</p>
                            <p>Exporte em XLSX as inscrições filtradas por período e situação.</p>
                        </div>

                        <form method="GET" action="{{ route('inscricoes.relatorio') }}" class="flex flex-wrap items-end gap-2">
                            <div>
                                <label for="relatorio_periodo_id" class="block text-xs font-medium text-gray-700 dark:text-gray-300">Período</label>
                                <select id="relatorio_periodo_id" name="periodo_id" class="mt-1 block rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm shadow-sm">
                                    <option value="" @selected($todosPeriodos || $periodoId <= 0)>Todos</option>
                                    @foreach ($periodos as $p)
                                        <option value="{{ $p->id }}" @selected(! $todosPeriodos && (int) $periodoId === (int) $p->id)>
                                            {{ $p->nomeExibicao() }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="relatorio_status" class="block text-xs font-medium text-gray-700 dark:text-gray-300">Situação</label>
                                <select id="relatorio_status" name="status" class="mt-1 block rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm shadow-sm">
                                    <option value="aprovados">Aprovados (Secretaria + professor)</option>
                                    <option value="todos">Todos</option>
                                    <option value="em_analise">Em análise / inscrito</option>
                                    <option value="aprovado_secretaria">Aprovado pela Secretaria</option>
                                    <option value="reprovado_secretaria">Reprovado pela Secretaria</option>
                                    <option value="aprovado_professor">Aprovado pelo professor</option>
                                    <option value="reprovado_professor">Reprovado pelo professor</option>
                                </select>
                            </div>
                            <div>
                                <label for="relatorio_q" class="block text-xs font-medium text-gray-700 dark:text-gray-300">Busca (opcional)</label>
                                <input id="relatorio_q" type="search" name="q" value="" placeholder="Nome ou e-mail..." class="mt-1 block rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm shadow-sm" />
                            </div>
                            <button type="submit"
                                    class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700">
                                Exportar XLSX
                            </button>
                        </form>
                    </div>

                    @if (! $aguardandoSelecaoPeriodo)
                    @if (! $analiseAberta)
                        <div class="rounded-md border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/30 px-4 py-3 text-sm text-amber-800 dark:text-amber-200" role="status">
                            As aprovações pela Secretaria estão disponíveis somente durante o período de análise da Secretaria.
                        </div>
                    @endif
                    <form
                        method="POST"
                        action="{{ route('inscricoes.aprovar-bloco-secretaria') }}"
                        class="space-y-4"
                        x-data="{
                            selecionadas: 0,
                            atualizar() {
                                this.selecionadas = $el.querySelectorAll('.inscricao-bulk-checkbox:checked').length;
                            },
                            marcarTodas(checked) {
                                $el.querySelectorAll('.inscricao-bulk-checkbox').forEach((cb) => { cb.checked = checked; });
                                this.atualizar();
                            }
                        }"
                        @submit="if (selecionadas === 0) { $event.preventDefault(); return; } if (! confirm('Aprovar todas as disciplinas pendentes das inscrições selecionadas?')) { $event.preventDefault(); }"
                    >
                        @csrf
                        <input type="hidden" name="q" value="{{ $search }}">
                        <input type="hidden" name="periodo_id" value="{{ $periodoId ?: '' }}">
                        <input type="hidden" name="disciplina_id" value="{{ $disciplinaId ?: '' }}">
                        <input type="hidden" name="aprovacao" value="{{ $filtroAprovacao }}">
                        <input type="hidden" name="pagamento" value="{{ $filtroPagamento }}">
                        <input type="hidden" name="page" value="{{ request('page') }}">

                        @if ($analiseAberta)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                                <p class="text-sm text-gray-600 dark:text-gray-400">
                                    Selecione inscrições e aprove de uma vez todas as disciplinas ainda não aprovadas pela secretaria.
                                </p>
                                <button
                                    type="submit"
                                    class="inline-flex items-center rounded-md bg-green-600 px-4 py-2 text-sm font-semibold text-white shadow-sm ring-1 ring-green-700/30 hover:bg-green-500 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 transition disabled:opacity-50 disabled:cursor-not-allowed"
                                    :disabled="selecionadas === 0"
                                >
                                    Aprovar selecionadas (<span x-text="selecionadas">0</span>)
                                </button>
                            </div>
                        @endif

                    <x-data-table caption="Inscrições">
                            <thead>
                                <tr class="text-left text-gray-600 dark:text-gray-400">
                                    <th class="px-4 py-3 font-semibold w-10">
                                        @if ($analiseAberta)
                                            <span class="sr-only">Selecionar</span>
                                            <input
                                                type="checkbox"
                                                class="rounded border-gray-300 dark:border-gray-600 text-green-600 focus:ring-green-500"
                                                title="Selecionar todas elegíveis nesta página"
                                                @change="marcarTodas($event.target.checked)"
                                            >
                                        @endif
                                    </th>
                                    <th class="px-4 py-3 font-semibold">Nome</th>
                                    <th class="px-4 py-3 font-semibold">Pagamento</th>
                                    <th class="px-4 py-3 font-semibold">Secretaria</th>
                                    <th class="px-4 py-3 font-semibold">Disciplina(s)</th>
                                    <th class="px-4 py-3 font-semibold">Período</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($inscricoes as $i)
                                    <tr class="bg-white dark:bg-gray-900 shadow-sm ring-1 ring-gray-200 dark:ring-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800/60">
                                        <td class="px-4 py-4 rounded-l-lg">
                                            @if ($analiseAberta && $i->podeAprovarEmBlocoSecretaria())
                                                <input
                                                    type="checkbox"
                                                    name="inscricoes[]"
                                                    value="{{ $i->id }}"
                                                    class="inscricao-bulk-checkbox rounded border-gray-300 dark:border-gray-600 text-green-600 focus:ring-green-500"
                                                    @change="atualizar()"
                                                >
                                            @endif
                                        </td>
                                        <td class="px-4 py-4">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <a href="{{ route('inscricoes.show', array_merge(['inscricao' => $i], request()->only(['q', 'periodo_id', 'disciplina_id', 'aprovacao', 'pagamento', 'page']))) }}" class="font-medium text-blue-700 dark:text-blue-400 hover:underline">
                                                    {{ $i->nome_completo }}
                                                </a>
                                                <x-inscricao-duplicata-badge :inscricao="$i" />
                                            </div>
                                        </td>
                                        <td class="px-4 py-4">
                                            <x-inscricao-resumo-pagamento-badge :resumo="$i->resumoPagamento()" />
                                        </td>
                                        <td class="px-4 py-4">
                                            <x-inscricao-resumo-etapa-badge :resumo="$i->resumoAprovacaoSecretaria()" etapa="secretaria" />
                                        </td>
                                        <td class="px-4 py-4 text-gray-800 dark:text-gray-200">
                                            @php
                                                $disciplinasBadge = [];
                                                foreach ([
                                                    ['disciplina' => $i->disciplinaObrigatoria, 'status' => $i->aprovacao_obrigatoria_professor],
                                                    ['disciplina' => $i->disciplinaOpcional1, 'status' => $i->aprovacao_opcional_1_professor],
                                                    ['disciplina' => $i->disciplinaOpcional2, 'status' => $i->aprovacao_opcional_2_professor],
                                                ] as $item) {
                                                    if ($item['disciplina'] === null) {
                                                        continue;
                                                    }

                                                    $status = match (true) {
                                                        $item['status'] === \App\Enums\AprovacaoProfessorDisciplina::Aprovado => 'aprovado',
                                                        $item['status'] === \App\Enums\AprovacaoProfessorDisciplina::Reprovado => 'reprovado',
                                                        default => 'pendente',
                                                    };

                                                    $disciplinasBadge[] = [
                                                        'codigo' => $item['disciplina']->codigo_completo,
                                                        'status' => $status,
                                                    ];
                                                }
                                            @endphp
                                            @if (count($disciplinasBadge))
                                                <div class="flex flex-wrap gap-1.5">
                                                    @foreach ($disciplinasBadge as $item)
                                                        <x-inscricao-disciplina-badge
                                                            :codigo="$item['codigo']"
                                                            :status="$item['status']"
                                                        />
                                                    @endforeach
                                                </div>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="px-4 py-4 rounded-r-lg">
                                            @if ($i->periodo)
                                                {{ $i->periodo->nomeExibicao() }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-4 py-8 text-center text-gray-600 dark:text-gray-400">
                                            Nenhuma inscrição encontrada.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                    </x-data-table>
                    </form>

                    <div>
                        {{ $inscricoes->links() }}
                    </div>
                    @else
                        <div class="rounded-md border border-blue-200 bg-blue-50 px-4 py-6 text-center text-blue-800 dark:border-blue-800 dark:bg-blue-900/30 dark:text-blue-200" role="status">
                            <p class="font-medium">Nenhum período em andamento no momento.</p>
                            <p class="mt-1 text-sm">Use o filtro de período para consultar inscrições antigas ou selecione "Todos".</p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
