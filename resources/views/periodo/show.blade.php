<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Período {{ $periodo->nomeExibicao() }}
            </h2>

            <div class="flex items-center gap-3">
                <x-table-action-edit :href="route('periodo.edit', $periodo)" class="!px-4 !py-2 !text-sm">
                    Editar
                </x-table-action-edit>
                <x-back-link :href="route('periodo.index')" label="Voltar à lista" />
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="rounded-md bg-green-50 p-4 text-green-800">
                    {{ session('success') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-md bg-red-50 p-4 text-red-800">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-4">
                    @php
                        $status = $periodo->status;
                        $statusClasses = match ($status) {
                            \App\Enums\PeriodoStatus::Inscricoes => 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
                            \App\Enums\PeriodoStatus::Analise => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                            \App\Enums\PeriodoStatus::Aceite => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
                            \App\Enums\PeriodoStatus::Fechado => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200',
                        };
                    @endphp
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="inline-flex items-center rounded-full px-2 py-1 text-xs font-semibold {{ $statusClasses }}">
                            {{ $status->label() }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
                        <div class="rounded-lg border border-gray-200 dark:border-gray-700 px-4 py-3">
                            <p class="font-medium text-gray-700 dark:text-gray-300">Inscrições</p>
                            <p class="mt-1 text-gray-900 dark:text-gray-100">
                                {{ optional($periodo->data_inicio_inscricao)->format('d/m/Y') ?? '—' }}
                                até {{ optional($periodo->data_fim_inscricao)->format('d/m/Y') ?? '—' }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-gray-200 dark:border-gray-700 px-4 py-3">
                            <p class="font-medium text-gray-700 dark:text-gray-300">Análise da Secretaria</p>
                            <p class="mt-1 text-gray-900 dark:text-gray-100">
                                {{ optional($periodo->data_inicio_analise_secretaria)->format('d/m/Y') ?? '—' }}
                                até {{ optional($periodo->data_fim_analise_secretaria)->format('d/m/Y') ?? '—' }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-gray-200 dark:border-gray-700 px-4 py-3">
                            <p class="font-medium text-gray-700 dark:text-gray-300">Análise dos Professores</p>
                            <p class="mt-1 text-gray-900 dark:text-gray-100">
                                {{ optional($periodo->data_inicio_analise_professor)->format('d/m/Y') ?? '—' }}
                                até {{ optional($periodo->data_fim_analise_professor)->format('d/m/Y') ?? '—' }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-gray-200 dark:border-gray-700 px-4 py-3">
                            <p class="font-medium text-gray-700 dark:text-gray-300">Aceite</p>
                            <p class="mt-1 text-gray-900 dark:text-gray-100">
                                {{ optional($periodo->data_inicio_aceite)->format('d/m/Y') ?? '—' }}
                                até {{ optional($periodo->data_fim_aceite)->format('d/m/Y') ?? '—' }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            @if ($periodo->inscricoesAbertas())
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 lg:p-8 text-gray-900 space-y-4">
                        <div>
                            <h3 class="text-lg font-semibold">Sincronização com o Replicado</h3>
                            <p class="mt-1 text-sm text-gray-600">
                                Atualiza disciplinas e ministrantes do período atual. As atribuições manuais são preservadas.
                            </p>
                        </div>
                        <form method="POST" action="{{ route('periodo.sincronizar', $periodo) }}"
                              onsubmit="return confirm('Sincronizar disciplinas e ministrantes deste período com o Replicado?')">
                            @csrf
                            <button type="submit"
                                    class="inline-flex items-center rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-500">
                                Sincronizar período atual
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            @if (auth()->user()?->canDeleteSecretariaResources())
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 lg:p-8 text-gray-900">
                        <x-table-action-delete
                            :action="route('periodo.destroy', $periodo)"
                            confirm="Tem certeza que deseja excluir este período?"
                            class="!px-4 !py-2 !text-sm">
                            Excluir período
                        </x-table-action-delete>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>

