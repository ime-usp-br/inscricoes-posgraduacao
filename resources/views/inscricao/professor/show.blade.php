<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                    Inscrição — {{ $inscricao->nome_completo }}
                </h2>
                <x-inscricao-duplicata-badge :inscricao="$inscricao" />
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-back-link
                    :href="route('professor.inscricoes.index', request()->only(['q', 'disciplina_id', 'page']))"
                    label="Voltar à lista"
                />
                @if($vizinhas['anterior'] !== null)
                    <a data-nav="anterior" href="{{ $vizinhas['anterior'] }}"
                       class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900 transition">
                        <span aria-hidden="true">←</span> Anterior
                    </a>
                @else
                    <span data-nav="anterior" aria-disabled="true"
                          class="inline-flex items-center gap-1.5 rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 px-3 py-2 text-sm font-semibold text-gray-400 dark:text-gray-600 cursor-not-allowed">
                        <span aria-hidden="true">←</span> Anterior
                    </span>
                @endif
                @if($vizinhas['proxima'] !== null)
                    <a data-nav="proxima" href="{{ $vizinhas['proxima'] }}"
                       class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900 transition">
                        Próxima <span aria-hidden="true">→</span>
                    </a>
                @else
                    <span data-nav="proxima" aria-disabled="true"
                          class="inline-flex items-center gap-1.5 rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 px-3 py-2 text-sm font-semibold text-gray-400 dark:text-gray-600 cursor-not-allowed">
                        Próxima <span aria-hidden="true">→</span>
                    </span>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @include('inscricao._flash-aprovacao')

            @include('inscricao._dados-candidato', [
                'inscricao' => $inscricao,
                'downloadRoute' => 'professor.inscricoes.download',
                'visualizarRoute' => 'professor.inscricoes.arquivo.visualizar',
                'ocultarDocumentosIdentidade' => true,
            ])

            @if (auth()->user()?->isAdmin())
                @include('inscricao._aprovacao-secretaria', ['inscricao' => $inscricao, 'editavel' => false])
            @endif

            @include('inscricao._aprovacao-professor', [
                'inscricao' => $inscricao,
                'editavel' => $inscricao->periodo?->analiseProfessorAberta() ?? false,
                'usuario' => auth()->user(),
            ])
        </div>
    </div>

    <x-pdf-viewer />
</x-app-layout>
