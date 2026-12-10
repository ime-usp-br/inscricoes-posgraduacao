@props([
    'inscricao',
    'editavel' => true,
])

@if ($inscricao->etapa_concluida >= 3)
    @php
        $gruposSecretaria = [
            \App\Models\Inscricao::GRUPO_DISCIPLINAS_SEM_TAXA => [
                'titulo' => 'Disciplinas sem taxa',
                'descricao' => 'Estas disciplinas podem ser aprovadas independentemente do pagamento de outras disciplinas.',
                'botao' => 'Aprovar todas sem taxa',
            ],
            \App\Models\Inscricao::GRUPO_DISCIPLINAS_COM_TAXA => [
                'titulo' => 'Disciplinas com taxa',
                'descricao' => 'A aprovação deste bloco é liberada quando todas as disciplinas estiverem pagas ou isentas.',
                'botao' => 'Aprovar todas com taxa',
            ],
        ];
        $jaReprovada = $inscricao->resumoAprovacaoSecretaria() === \App\Enums\ResumoAprovacaoInscricao::Reprovada;
    @endphp

    <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg ring-1 ring-gray-200 dark:ring-gray-700">
        <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-6">
            <div>
                <h3 class="text-lg font-semibold border-b border-gray-200 dark:border-gray-600 pb-2">
                    Aprovação pela Secretaria (1ª etapa)
                </h3>
                <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">
                    Aprove cada disciplina individualmente ou todas as disciplinas de um bloco de uma só vez.
                    O pagamento de um bloco não impede a análise das disciplinas sem taxa.
                </p>
            </div>

            @foreach ($gruposSecretaria as $grupo => $configuracao)
                @php
                    $itens = $inscricao->disciplinasParaAprovacaoSecretariaNoGrupo($grupo);
                    $bloqueadoGrupo = $inscricao->temPagamentoEmAbertoNoGrupo($grupo);
                    $motivoBloqueioGrupo = 'A aprovação deste bloco será liberada quando todas as suas disciplinas estiverem pagas ou isentas.';
                    $haDisciplinasParaAprovar = collect($itens)->contains(
                        fn (array $item): bool => $inscricao->aprovacaoSecretariaParaSlot($item['slot']) !== \App\Enums\AprovacaoSecretariaDisciplina::Aprovado
                    );
                @endphp

                <section class="rounded-lg border border-gray-200 dark:border-gray-600 p-4 space-y-4" data-grupo="{{ $grupo }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h4 class="font-semibold text-gray-900 dark:text-gray-100">{{ $configuracao['titulo'] }}</h4>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ $configuracao['descricao'] }}</p>
                        </div>

                        @if ($editavel && $itens !== [])
                            @if ($haDisciplinasParaAprovar)
                                <form method="POST" action="{{ route('inscricoes.aprovar-secretaria', $inscricao) }}" class="m-0">
                                    @csrf
                                    @include('inscricao._contexto-listagem')
                                    <input type="hidden" name="grupo" value="{{ $grupo }}">
                                    <button type="submit"
                                            @disabled($bloqueadoGrupo)
                                            title="{{ $bloqueadoGrupo ? $motivoBloqueioGrupo : null }}"
                                            class="inline-flex items-center rounded-md bg-green-600 px-4 py-2 text-sm font-semibold text-white shadow-sm ring-1 ring-green-700/30 hover:bg-green-500 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 transition disabled:cursor-not-allowed disabled:opacity-50">
                                        {{ $configuracao['botao'] }}
                                    </button>
                                </form>
                            @else
                                <span class="inline-flex items-center rounded-full bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300 ring-1 ring-emerald-200 dark:ring-emerald-800">
                                    Bloco aprovado
                                </span>
                            @endif
                        @endif
                    </div>

                    @if ($bloqueadoGrupo)
                        <div class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/20 px-4 py-3">
                            <p class="text-sm text-amber-800 dark:text-amber-200">
                                @if ($inscricao->temIsencaoPendente())
                                    Existe uma solicitação de isenção em análise. O bloco com taxa será liberado após a decisão; o bloco sem taxa continua disponível.
                                @else
                                    {{ $motivoBloqueioGrupo }} O bloco sem taxa continua disponível para aprovação.
                                @endif
                            </p>
                        </div>
                    @endif

                    @if ($itens === [])
                        <p class="text-sm text-gray-500 dark:text-gray-400">Nenhuma disciplina neste bloco.</p>
                    @else
                        <div class="flex flex-col gap-3">
                            @foreach ($itens as $item)
                                @php
                                    $disciplina = $item['disciplina'];
                                    $slot = $item['slot'];
                                    $codigo = $disciplina->codigo_completo;
                                    $justificativa = $item['justificativa'] ?? null;
                                    $aprovacao = $inscricao->aprovacaoSecretariaParaSlot($slot);
                                    $jaAprovada = $aprovacao === \App\Enums\AprovacaoSecretariaDisciplina::Aprovado;
                                    $jaReprovadaDisciplina = $aprovacao === \App\Enums\AprovacaoSecretariaDisciplina::Reprovado;
                                    $bloqueadoDisciplina = $inscricao->pagamentoEmAbertoNoSlot($slot);
                                    $statusPagamento = $inscricao->statusPagamentoNoSlot($slot) ?? \App\Enums\PagamentoDisciplinaStatus::Pendente;
                                @endphp

                                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                                    <div>
                                        <p class="font-semibold text-gray-900 dark:text-gray-100">{{ $codigo }}</p>
                                        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $disciplina->nome }}</p>
                                        @if ($grupo === \App\Models\Inscricao::GRUPO_DISCIPLINAS_COM_TAXA)
                                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                                Pagamento: <span class="font-medium">{{ $statusPagamento->label() }}</span>
                                            </p>
                                        @endif
                                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400 whitespace-pre-line">
                                            <span class="font-medium">Justificativa:</span> {{ $justificativa ?: '—' }}
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($jaAprovada)
                                            <span class="inline-flex items-center rounded-full bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300 ring-1 ring-emerald-200 dark:ring-emerald-800">
                                                Aprovada pela Secretaria
                                            </span>
                                        @elseif ($jaReprovadaDisciplina)
                                            <span class="inline-flex items-center rounded-full bg-red-100 px-3 py-1.5 text-xs font-semibold text-red-800 dark:bg-red-900/40 dark:text-red-300 ring-1 ring-red-200 dark:ring-red-800">
                                                Reprovada pela Secretaria
                                            </span>
                                        @else
                                            <span class="text-sm text-gray-500 dark:text-gray-400">Pendente</span>
                                        @endif

                                        @if ($editavel && ! $jaAprovada)
                                            <form method="POST" action="{{ route('inscricoes.aprovar-secretaria', $inscricao) }}" class="m-0">
                                                @csrf
                                                @include('inscricao._contexto-listagem')
                                                <input type="hidden" name="disciplina" value="{{ $slot }}">
                                                <button type="submit"
                                                        @disabled($bloqueadoDisciplina)
                                                        title="{{ $bloqueadoDisciplina ? 'Esta disciplina ainda possui pagamento ou isenção pendente.' : null }}"
                                                        class="inline-flex items-center rounded-md bg-green-600 px-4 py-2 text-sm font-semibold text-white shadow-sm ring-1 ring-green-700/30 hover:bg-green-500 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 transition disabled:cursor-not-allowed disabled:opacity-50">
                                                    Aprovar {{ $codigo }}
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endforeach

            @if (filled($inscricao->justificativa_reprovacao_secretaria))
                <div class="rounded-lg border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 px-4 py-3">
                    <p class="text-xs font-semibold uppercase tracking-wide text-red-700 dark:text-red-300">
                        Motivo da reprovação
                    </p>
                    <p class="mt-1 text-sm text-red-800 dark:text-red-200 whitespace-pre-line">{{ $inscricao->justificativa_reprovacao_secretaria }}</p>
                </div>
            @endif

            @if ($editavel)
                <div class="border-t border-gray-200 dark:border-gray-600 pt-4">
                    <p class="mb-3 text-sm text-gray-600 dark:text-gray-400">
                        A reprovação geral continua disponível independentemente do pagamento e se aplica a todas as disciplinas.
                    </p>
                    <button type="button"
                            x-data=""
                            x-on:click.prevent="$dispatch('open-modal', 'reprovar-inscricao-secretaria')"
                            @class([
                                'inline-flex items-center rounded-md px-4 py-2 text-sm font-semibold shadow-sm focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 transition',
                                'bg-red-600 text-white ring-1 ring-red-700/30 hover:bg-red-500' => ! $jaReprovada,
                                'bg-red-100 text-red-800 ring-1 ring-red-200 hover:bg-red-200 dark:bg-red-900/40 dark:text-red-300 dark:ring-red-800 dark:hover:bg-red-900/60' => $jaReprovada,
                            ])>
                        {{ $jaReprovada ? 'Editar reprovação' : 'Reprovar inscrição' }}
                    </button>
                </div>

                <x-modal name="reprovar-inscricao-secretaria" :show="$errors->has('justificativa')" focusable>
                    <form method="POST" action="{{ route('inscricoes.reprovar-secretaria', $inscricao) }}" class="p-6">
                        @csrf
                        @include('inscricao._contexto-listagem')

                        <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                            {{ $jaReprovada ? 'Editar reprovação' : 'Reprovar inscrição' }}
                        </h2>

                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                            @if ($jaReprovada)
                                Atualize a justificativa da reprovação desta inscrição.
                                A justificativa é opcional.
                            @else
                                Todas as disciplinas desta inscrição serão reprovadas pela secretaria.
                                A justificativa é opcional.
                            @endif
                        </p>

                        <div class="mt-4">
                            <x-input-label for="justificativa" value="Justificativa (opcional)" />
                            <textarea
                                id="justificativa"
                                name="justificativa"
                                rows="4"
                                maxlength="5000"
                                placeholder="Descreva o motivo da reprovação (opcional)."
                                class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 shadow-sm focus:border-red-500 focus:ring-red-500"
                            >{{ old('justificativa', $inscricao->justificativa_reprovacao_secretaria) }}</textarea>
                            <x-input-error :messages="$errors->get('justificativa')" class="mt-2" />
                        </div>

                        <div class="mt-6 flex justify-end gap-3">
                            <x-secondary-button type="button" x-on:click="$dispatch('close-modal', 'reprovar-inscricao-secretaria')">
                                Cancelar
                            </x-secondary-button>

                            <x-danger-button>
                                {{ $jaReprovada ? 'Salvar justificativa' : 'Confirmar reprovação' }}
                            </x-danger-button>
                        </div>
                    </form>
                </x-modal>
            @else
                <div class="pt-2">
                    <x-inscricao-resumo-etapa-badge :resumo="$inscricao->resumoAprovacaoSecretaria()" etapa="secretaria" />
                </div>
            @endif
        </div>
    </div>
@endif
