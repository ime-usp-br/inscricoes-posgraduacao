<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                Inscrições — Aprovação do Professor
            </h2>
            <x-back-link :href="route('professor')" label="Voltar ao Professor" />
        </div>
    </x-slot>

    @php
        $mostrarColunaSecretaria = auth()->user()?->isAdmin();
    @endphp

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-4">
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        Avaliação das inscrições concluídas do período ativo.
                    </p>

                    <form method="GET" action="{{ route('professor.inscricoes.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-3">
                        <div class="md:col-span-6">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Busca por nome</label>
                            <input type="search" name="q" value="{{ $search }}" placeholder="Nome completo..."
                                   class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm focus:border-blue-500 focus:ring-blue-500" />
                        </div>
                        <div class="md:col-span-4">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Disciplina</label>
                            <select name="disciplina_id" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm">
                                <option value="">Todas</option>
                                @foreach ($disciplinas as $d)
                                    <option value="{{ $d->id }}" @selected((int) $disciplinaId === (int) $d->id)>
                                        {{ $d->codigo_completo }} — {{ $d->nome }}
                                        @if ($d->periodo)
                                            ({{ $d->periodo->ano }}/{{ $d->periodo->semestre }})
                                        @endif
                                    </option>
                                @endforeach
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
                            <a href="{{ route('professor.inscricoes.index') }}"
                               class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-1.5 text-sm font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                Limpar filtros
                            </a>
                        </div>
                    @endif

                    @if ($semPeriodoAtivo)
                        <div class="rounded-md border border-blue-200 bg-blue-50 px-4 py-6 text-center text-blue-800 dark:border-blue-800 dark:bg-blue-900/30 dark:text-blue-200" role="status">
                            <p class="font-medium">Nenhum período de inscrições está ativo no momento.</p>
                            <p class="mt-1 text-sm">As inscrições ficam disponíveis para análise somente durante um período ativo. Se isso parecer um erro, entre em contato com a secretaria.</p>
                        </div>
                    @else
                    <x-data-table caption="Inscrições para avaliação do professor">
                            <thead>
                                <tr class="text-left text-gray-600 dark:text-gray-400">
                                    <th class="px-4 py-3 font-semibold">Nome</th>
                                    @if ($mostrarColunaSecretaria)
                                        <th class="px-4 py-3 font-semibold">Secretaria</th>
                                    @endif
                                    <th class="px-4 py-3 font-semibold">Disciplina(s)</th>
                                    <th class="px-4 py-3 font-semibold">Período</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($inscricoes as $i)
                                    <tr class="bg-white dark:bg-gray-900 shadow-sm ring-1 ring-gray-200 dark:ring-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800/60">
                                        <td class="px-4 py-4 rounded-l-lg">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <a href="{{ route('professor.inscricoes.show', array_merge(['inscricao' => $i], request()->only(['q', 'disciplina_id', 'page']))) }}" class="font-medium text-blue-700 dark:text-blue-400 hover:underline">
                                                    {{ $i->nome_completo }}
                                                </a>
                                                <x-inscricao-duplicata-badge :inscricao="$i" />
                                            </div>
                                        </td>
                                        @if ($mostrarColunaSecretaria)
                                            <td class="px-4 py-4">
                                                <x-inscricao-resumo-etapa-badge :resumo="$i->resumoAprovacaoSecretaria()" etapa="secretaria" />
                                            </td>
                                        @endif
                                        <td class="px-4 py-4 text-gray-800 dark:text-gray-200">
                                            @php
                                                $disciplinasBadge = [];
                                                foreach ($i->disciplinasParaAprovacaoProfessorDe(auth()->user()) as $item) {
                                                    $disciplina = $item['disciplina'];
                                                    $campoProfessor = match ($item['slot']) {
                                                        'obrigatoria' => 'aprovacao_obrigatoria_professor',
                                                        'opcional_1' => 'aprovacao_opcional_1_professor',
                                                        'opcional_2' => 'aprovacao_opcional_2_professor',
                                                        default => $item['aprovacao'],
                                                    };
                                                    $aprovacao = $i->{$campoProfessor};

                                                    $status = match (true) {
                                                        $aprovacao === \App\Enums\AprovacaoProfessorDisciplina::Aprovado => 'aprovado',
                                                        $aprovacao === \App\Enums\AprovacaoProfessorDisciplina::Reprovado => 'reprovado',
                                                        default => 'pendente',
                                                    };

                                                    $disciplinasBadge[] = [
                                                        'codigo' => $disciplina->codigo_completo,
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
                                                {{ $i->periodo->ano }}/{{ $i->periodo->semestre }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $mostrarColunaSecretaria ? 4 : 3 }}" class="px-4 py-8 text-center text-gray-600 dark:text-gray-400">
                                            Nenhuma inscrição disponível para avaliação do professor.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                    </x-data-table>

                    <div>
                        {{ $inscricoes->links() }}
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
