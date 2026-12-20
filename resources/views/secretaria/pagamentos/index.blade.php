<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                Pagamentos e reconciliação
            </h2>
            <div class="flex flex-wrap items-center gap-3">
                <x-back-link :href="route('secretaria')" label="Voltar à Secretaria" />
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            @if (session('success'))
                <div class="rounded-md bg-green-50 dark:bg-green-900/30 p-4 text-sm text-green-800 dark:text-green-200">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('info'))
                <div class="rounded-md bg-blue-50 dark:bg-blue-900/30 p-4 text-sm text-blue-800 dark:text-blue-200">
                    {{ session('info') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-md bg-red-50 dark:bg-red-900/30 p-4 text-sm text-red-800 dark:text-red-200 space-y-1">
                    @foreach ($errors->all() as $erro)
                        <p>{{ $erro }}</p>
                    @endforeach
                </div>
            @endif

            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-6">
                    <form method="GET" action="{{ route('secretaria.pagamentos.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-3">
                        <div class="md:col-span-4">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Busca</label>
                            <input type="search" name="q" value="{{ $search }}" placeholder="Nome ou e-mail..."
                                   class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm focus:border-blue-500 focus:ring-blue-500" />
                        </div>
                        <div class="md:col-span-3">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Período</label>
                            <select name="periodo_id" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm">
                                <option value="" @selected($todosPeriodos)>Todos</option>
                                @foreach ($periodos as $p)
                                    <option value="{{ $p->id }}" @selected(! $todosPeriodos && (int) $periodoId === (int) $p->id)>
                                        {{ $p->nomeExibicao() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="md:col-span-3">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Situação do pagamento</label>
                            <select name="status" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm">
                                <option value="" @selected($status === '')>Todas</option>
                                <option value="em_aberto" @selected($status === 'em_aberto')>Pagamento/isenção em aberto</option>
                                <option value="nao_pago" @selected($status === 'nao_pago')>Pendentes (não pagos)</option>
                                <option value="aguardando_isencao" @selected($status === 'aguardando_isencao')>Aguardando isenção</option>
                                <option value="pago" @selected($status === 'pago')>Pagos</option>
                                <option value="isento" @selected($status === 'isento')>Isentos</option>
                                <option value="quitado" @selected($status === 'quitado')>Quitados</option>
                                <option value="nao_aplicavel" @selected($status === 'nao_aplicavel')>Não aplicável</option>
                                <option value="reprovado_pagamento" @selected($status === 'reprovado_pagamento')>Reprovados por pagamento</option>
                            </select>
                        </div>
                        <div class="md:col-span-2 flex items-end gap-2">
                            <button type="submit" class="inline-flex w-full justify-center rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-gray-800 dark:bg-gray-200 dark:text-gray-900 dark:hover:bg-white">
                                Filtrar
                            </button>
                            @if ($limparFiltros)
                                <a href="{{ route('secretaria.pagamentos.index') }}"
                                   class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                                    Limpar
                                </a>
                            @endif
                        </div>
                    </form>

                    <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-8 gap-3">
                        @foreach ([
                            ['label' => 'Total', 'valor' => $resumo['total'], 'classe' => 'text-gray-700 dark:text-gray-300'],
                            ['label' => 'Em aberto', 'valor' => $resumo['em_aberto'], 'classe' => 'text-amber-700 dark:text-amber-300'],
                            ['label' => 'Pendentes', 'valor' => $resumo['pendentes'], 'classe' => 'text-amber-700 dark:text-amber-300'],
                            ['label' => 'Aguardando isenção', 'valor' => $resumo['aguardando_isencao'], 'classe' => 'text-blue-700 dark:text-blue-300'],
                            ['label' => 'Pagos', 'valor' => $resumo['pagos'], 'classe' => 'text-green-700 dark:text-green-300'],
                            ['label' => 'Isentos', 'valor' => $resumo['isentos'], 'classe' => 'text-emerald-700 dark:text-emerald-300'],
                            ['label' => 'Reprovados por pagamento', 'valor' => $resumo['reprovados_pagamento'], 'classe' => 'text-red-700 dark:text-red-300'],
                            ['label' => 'Pix gerados', 'valor' => $resumo['pix_gerados'], 'classe' => 'text-indigo-700 dark:text-indigo-300'],
                        ] as $card)
                            <div class="rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                                <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $card['label'] }}</p>
                                <p class="mt-1 text-xl font-semibold {{ $card['classe'] }}">{{ $card['valor'] }}</p>
                            </div>
                        @endforeach
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                        <div class="text-sm text-gray-600 dark:text-gray-400">
                            <p class="font-medium text-gray-800 dark:text-gray-200">Reconciliação de pagamentos</p>
                            <p>Consulte o status no WSPIX ou confirme manualmente um pagamento pendente com registro na auditoria.</p>
                            @if ($periodoSelecionado)
                                <p class="mt-1 text-xs">Período selecionado: {{ $periodoSelecionado->nomeExibicao() }}</p>
                            @endif
                        </div>

                        <form method="GET" action="{{ route('secretaria.pagamentos.relatorio') }}">
                            <input type="hidden" name="q" value="{{ $search }}">
                            <input type="hidden" name="periodo_id" value="{{ $todosPeriodos ? '' : $periodoId }}">
                            <input type="hidden" name="status" value="{{ $status }}">
                            <button type="submit"
                                    class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700">
                                Exportar XLSX
                            </button>
                        </form>
                    </div>

                    <x-data-table caption="Pagamentos das inscrições">
                        <thead>
                            <tr class="text-left text-gray-600 dark:text-gray-400">
                                <th class="px-4 py-3 font-semibold">Candidato</th>
                                <th class="px-4 py-3 font-semibold">Período</th>
                                <th class="px-4 py-3 font-semibold">Pagamento</th>
                                <th class="px-4 py-3 font-semibold">Disciplinas com taxa</th>
                                <th class="px-4 py-3 font-semibold">Pix</th>
                                <th class="px-4 py-3 font-semibold text-right">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($inscricoes as $i)
                                @php
                                    $filtrosFormulario = [
                                        'q' => $search,
                                        'periodo_id' => $todosPeriodos ? '' : $periodoId,
                                        'status' => $status,
                                        'page' => request('page'),
                                    ];
                                    $podeConfirmarManual = $i->temPagamentoPendente() && ! $i->temIsencaoPendente();
                                @endphp
                                <tr class="bg-white dark:bg-gray-900 shadow-sm ring-1 ring-gray-200 dark:ring-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800/60">
                                    <td class="px-4 py-4 rounded-l-lg">
                                        <a href="{{ route('inscricoes.show', $i) }}" class="font-medium text-blue-700 dark:text-blue-400 hover:underline">
                                            {{ $i->nome_completo ?: '—' }}
                                        </a>
                                        @if ($i->email)
                                            <div class="text-xs text-gray-500 dark:text-gray-400">{{ $i->email }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 text-sm">
                                        @if ($i->periodo)
                                            {{ $i->periodo->nomeExibicao() }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-4 py-4">
                                        <div class="space-y-1">
                                            <x-inscricao-resumo-pagamento-badge :resumo="$i->resumoPagamento()" />
                                            @if ($i->status === \App\Enums\InscricaoStatus::ReprovadoSecretaria)
                                                <div class="text-xs text-red-700 dark:text-red-300">Reprovado pela Secretaria</div>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-4 text-sm text-gray-700 dark:text-gray-300">
                                        @php
                                            $disciplinasComTaxa = [];
                                            foreach ($i->disciplinasPorSlot() as $slot => $disciplina) {
                                                if ($disciplina === null || ! \App\Models\Inscricao::departamentoRequerPagamento($disciplina)) {
                                                    continue;
                                                }

                                                $statusPagamento = $i->statusPagamentoNoSlot($slot)
                                                    ?? \App\Enums\PagamentoDisciplinaStatus::Pendente;

                                                $disciplinasComTaxa[] = [
                                                    'codigo' => $disciplina->codigo_completo,
                                                    'status' => $statusPagamento->label(),
                                                ];
                                            }
                                        @endphp
                                        @if (count($disciplinasComTaxa))
                                            <ul class="space-y-1">
                                                @foreach ($disciplinasComTaxa as $disciplina)
                                                    <li>
                                                        <span class="font-medium">{{ $disciplina['codigo'] }}</span>
                                                        <span class="text-xs text-gray-500 dark:text-gray-400">— {{ $disciplina['status'] }}</span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @else
                                            <span class="text-gray-500 dark:text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 text-sm text-gray-700 dark:text-gray-300">
                                        @if ($i->pix_idfpix)
                                            <div class="space-y-1">
                                                <div><span class="font-medium">ID:</span> {{ $i->pix_idfpix }}</div>
                                                <div><span class="font-medium">Status:</span> {{ $i->pix_status ?: '—' }}</div>
                                                @if ($i->pix_valor !== null)
                                                    <div><span class="font-medium">Valor:</span> R$ {{ number_format((float) $i->pix_valor, 2, ',', '.') }}</div>
                                                @endif
                                                @if ($i->pix_gerado_em)
                                                    <div class="text-xs text-gray-500 dark:text-gray-400">Gerado em {{ $i->pix_gerado_em->format('d/m/Y H:i') }}</div>
                                                @endif
                                                @if ($i->pix_pago_em)
                                                    <div class="text-xs text-green-700 dark:text-green-300">Pago em {{ $i->pix_pago_em->format('d/m/Y H:i') }}</div>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-gray-500 dark:text-gray-400">Não gerado</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 text-right rounded-r-lg">
                                        <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                            @if ($i->pix_idfpix)
                                                <form method="POST" action="{{ route('secretaria.pagamentos.consultar', $i) }}" class="inline">
                                                    @csrf
                                                    @foreach ($filtrosFormulario as $nome => $valor)
                                                        <input type="hidden" name="{{ $nome }}" value="{{ $valor }}">
                                                    @endforeach
                                                    <button type="submit"
                                                            class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700">
                                                        Consultar WSPIX
                                                    </button>
                                                </form>
                                            @endif

                                            @if ($podeConfirmarManual)
                                                <button type="button"
                                                        x-data
                                                        x-on:click="$dispatch('open-modal', 'confirmar-pagamento-{{ $i->id }}')"
                                                        class="inline-flex items-center rounded-md bg-green-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-green-500">
                                                    Confirmar pagamento
                                                </button>

                                                <x-modal name="confirmar-pagamento-{{ $i->id }}" maxWidth="lg">
                                                    <form method="POST" action="{{ route('secretaria.pagamentos.confirmar', $i) }}" class="p-6 space-y-4">
                                                        @csrf
                                                        @foreach ($filtrosFormulario as $nome => $valor)
                                                            <input type="hidden" name="{{ $nome }}" value="{{ $valor }}">
                                                        @endforeach

                                                        <div>
                                                            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                                                                Confirmar pagamento manualmente
                                                            </h2>
                                                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                                                Confirma o pagamento pendente de {{ $i->nome_completo ?: 'candidato' }} sem depender do retorno do WSPIX. A ação fica registrada na auditoria da inscrição.
                                                            </p>
                                                        </div>

                                                        <div>
                                                            <x-input-label for="motivo_pagamento_{{ $i->id }}" value="Motivo (opcional)" />
                                                            <input id="motivo_pagamento_{{ $i->id }}"
                                                                   type="text"
                                                                   name="motivo"
                                                                   maxlength="2000"
                                                                   placeholder="Ex.: pagamento recebido por transferência"
                                                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                                                        </div>

                                                        <div class="flex flex-wrap justify-end gap-3 pt-2">
                                                            <x-secondary-button type="button"
                                                                                x-on:click="$dispatch('close-modal', 'confirmar-pagamento-{{ $i->id }}')">
                                                                Cancelar
                                                            </x-secondary-button>
                                                            <button type="submit"
                                                                    class="inline-flex items-center rounded-md bg-green-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-green-500 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2">
                                                                Confirmar pagamento manualmente
                                                            </button>
                                                        </div>
                                                    </form>
                                                </x-modal>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-8 text-center text-gray-600 dark:text-gray-400">
                                        Nenhuma inscrição encontrada para os filtros selecionados.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </x-data-table>

                    <div>
                        {{ $inscricoes->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
