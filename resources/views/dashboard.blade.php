<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700">
                <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100">
                    <h3 class="text-lg font-semibold">Olá, {{ $usuario->name }}</h3>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        Acesse os indicadores e atalhos disponíveis para o seu perfil.
                    </p>
                </div>
            </div>

            @forelse ($secoes as $secao)
                <section class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700">
                    <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="text-lg font-semibold">{{ $secao['titulo'] }}</h3>
                                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                    {{ $secao['descricao'] }}
                                </p>
                            </div>

                            @if ($secao['periodo'])
                                <div class="text-sm sm:text-right">
                                    <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        Período em foco
                                    </p>
                                    <p class="mt-1 font-medium">{{ $secao['periodo'] }}</p>
                                    @if ($secao['periodo_status'])
                                        <span class="mt-1 inline-flex items-center rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold text-blue-800 dark:bg-blue-900/40 dark:text-blue-300">
                                            {{ $secao['periodo_status'] }}
                                        </span>
                                    @endif
                                </div>
                            @endif
                        </div>

                        @if ($secao['aviso'])
                            <div class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-200" role="status">
                                {{ $secao['aviso'] }}
                            </div>
                        @endif

                        @if (count($secao['metricas']))
                            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-3">
                                @foreach ($secao['metricas'] as $metrica)
                                    <div class="rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                                        <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                            {{ $metrica['rotulo'] }}
                                        </p>
                                        <p class="mt-1 text-2xl font-semibold {{ $metrica['destaque'] ? 'text-red-700 dark:text-red-300' : 'text-gray-900 dark:text-gray-100' }}">
                                            {{ $metrica['valor'] }}
                                        </p>
                                        @if ($metrica['detalhe'])
                                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                                {{ $metrica['detalhe'] }}
                                            </p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        @if (count($secao['atalhos']))
                            <div class="flex flex-wrap gap-2">
                                @foreach ($secao['atalhos'] as $atalho)
                                    <a href="{{ $atalho['url'] }}"
                                       class="inline-flex items-center rounded-md px-4 py-2 text-sm font-semibold shadow-sm transition {{ $atalho['principal'] ? 'bg-blue-600 text-white hover:bg-blue-500' : 'border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700' }}">
                                        {{ $atalho['rotulo'] }}
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>
            @empty
                <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700">
                    <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-4">
                        <p class="text-sm text-gray-600 dark:text-gray-400">
                            Sua conta está ativa, mas ainda não possui permissões administrativas ou docentes.
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('home') }}"
                               class="inline-flex items-center rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-500">
                                Acompanhar inscrição
                            </a>
                            <a href="{{ route('profile') }}"
                               class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700">
                                Editar perfil
                            </a>
                        </div>
                    </div>
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
