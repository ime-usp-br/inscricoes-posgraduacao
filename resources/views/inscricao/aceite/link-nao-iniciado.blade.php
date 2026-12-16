<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Aceite de disciplinas
        </h2>
    </x-slot>

    <div class="py-10">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-4">
                    <h3 class="text-lg font-semibold">Aceite ainda não iniciado</h3>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        O período para responder ao aceite de disciplinas começa em
                        <strong>{{ $inicio?->format('d/m/Y H:i') ?? 'breve' }}</strong>.
                    </p>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        Volte a partir dessa data para concluir o aceite. Se você precisa de orientação ou acredita que houve algum problema, entre em contato com a Secretaria.
                    </p>
                    <a href="{{ route('home') }}"
                       class="inline-flex items-center rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-500">
                        Voltar ao início
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
