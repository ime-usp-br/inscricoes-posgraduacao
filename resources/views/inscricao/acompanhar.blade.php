<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                Acompanhamento da inscrição
            </h2>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-4">
            @if ($urlRetomar)
                <div class="rounded-md bg-blue-50 dark:bg-blue-900/30 p-4 text-sm text-blue-800 dark:text-blue-200 flex flex-wrap items-center justify-between gap-3">
                    <p>Sua inscrição ainda está em preenchimento. Você pode retomar de onde parou.</p>
                    <a href="{{ $urlRetomar }}"
                       class="inline-flex items-center rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-500">
                        Continuar inscrição
                    </a>
                </div>
            @endif

            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-6">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-lg font-semibold">{{ $inscricao->nome_completo ?: 'Candidato' }}</p>
                            @if ($inscricao->email)
                                <p class="text-sm text-gray-600 dark:text-gray-400">{{ $inscricao->email }}</p>
                            @endif
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                Protocolo: <strong>#{{ $inscricao->id }}</strong>
                                @if ($periodo)
                                    · Período: <strong>{{ $periodo->nomeExibicao() }}</strong>
                                @endif
                            </p>
                        </div>
                        <span class="inline-flex items-center rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-800 ring-1 ring-gray-200 dark:bg-gray-700 dark:text-gray-200 dark:ring-gray-600">
                            {{ $inscricao->statusLabel() }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm">
                        <div class="rounded-lg border border-gray-200 dark:border-gray-700 px-4 py-3">
                            <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Secretaria</p>
                            <p class="mt-1 font-medium">{{ $inscricao->resumoAprovacaoSecretaria()->label('secretaria') }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200 dark:border-gray-700 px-4 py-3">
                            <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Professor</p>
                            <p class="mt-1 font-medium">{{ $inscricao->resumoAprovacaoProfessor()->label('professor') }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200 dark:border-gray-700 px-4 py-3">
                            <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Pagamento</p>
                            <p class="mt-1 font-medium">{{ $resumoPagamento->label() }}</p>
                        </div>
                    </div>

                    <div>
                        <h3 class="text-base font-semibold mb-3">Disciplinas</h3>
                        @if (count($disciplinas))
                            <div class="space-y-2">
                                @foreach ($disciplinas as $item)
                                    <div class="rounded-lg border border-gray-200 dark:border-gray-700 px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                                        <div>
                                            <p class="font-medium">{{ $item['disciplina']->codigo_completo }} — {{ $item['disciplina']->nome }}</p>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">Justificativa: {{ $item['justificativa'] ?: '—' }}</p>
                                        </div>
                                        <span class="text-xs font-semibold text-gray-700 dark:text-gray-200">{{ $item['resultado_label'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="text-sm text-gray-500 dark:text-gray-400">Nenhuma disciplina selecionada até o momento.</p>
                        @endif
                    </div>

                    @if ($inscricao->justificativa_reprovacao_secretaria)
                        <div class="rounded-md bg-red-50 dark:bg-red-900/30 p-4 text-sm text-red-800 dark:text-red-200">
                            <p class="font-medium">Motivo informado pela Secretaria</p>
                            <p class="mt-1 whitespace-pre-line">{{ $inscricao->justificativa_reprovacao_secretaria }}</p>
                        </div>
                    @endif

                    @if ($inscricao->solicitacaoIsencao)
                        <div class="rounded-md bg-gray-50 dark:bg-gray-900/30 p-4 text-sm text-gray-700 dark:text-gray-300">
                            <p>
                                Solicitação de isenção:
                                <strong>{{ $inscricao->solicitacaoIsencao->status->label() }}</strong>.
                            </p>
                            @if ($urlIsencao)
                                <a href="{{ $urlIsencao }}" class="mt-2 inline-block font-medium text-indigo-600 dark:text-indigo-400 hover:underline">
                                    Acompanhar solicitação de isenção
                                </a>
                            @endif
                        </div>
                    @elseif ($urlIsencao)
                        <div class="rounded-md bg-gray-50 dark:bg-gray-900/30 p-4 text-sm text-gray-700 dark:text-gray-300">
                            <p>Você ainda pode solicitar isenção da taxa para disciplinas elegíveis.</p>
                            <a href="{{ $urlIsencao }}" class="mt-2 inline-block font-medium text-indigo-600 dark:text-indigo-400 hover:underline">
                                Solicitar isenção da taxa
                            </a>
                        </div>
                    @endif

                    @if ($urlPagamento)
                        <div class="rounded-md bg-amber-50 dark:bg-amber-900/30 p-4 text-sm text-amber-800 dark:text-amber-200 flex flex-wrap items-center justify-between gap-3">
                            <p>Há pagamento pendente para a sua inscrição.</p>
                            <a href="{{ $urlPagamento }}"
                               class="inline-flex items-center rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-amber-500">
                                Pagar inscrição
                            </a>
                        </div>
                    @endif

                    @if ($inscricao->aceiteInscricao)
                        <div class="rounded-md bg-gray-50 dark:bg-gray-900/30 p-4 text-sm text-gray-700 dark:text-gray-300">
                            <p>
                                Aceite de disciplinas:
                                <strong>{{ $inscricao->aceiteInscricao->status->label() }}</strong>.
                                @if ($inscricao->aceiteInscricao->prazo_aceite_em)
                                    Prazo: {{ $inscricao->aceiteInscricao->prazo_aceite_em->format('d/m/Y H:i') }}.
                                @endif
                            </p>
                            @if ($urlAceite)
                                <a href="{{ $urlAceite }}" class="mt-2 inline-block font-medium text-indigo-600 dark:text-indigo-400 hover:underline">
                                    Acessar aceite de disciplinas
                                </a>
                            @endif
                        </div>
                    @endif

                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Este link é pessoal e intransferível. Não compartilhe com terceiros.
                    </p>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
