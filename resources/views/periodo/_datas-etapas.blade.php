@props(['periodo'])

<div class="space-y-6">
    <div>
        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Datas das etapas</h2>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            As janelas podem se sobrepor, mas cada etapa deve começar e terminar na ordem:
            inscrições, análises (secretaria e professores) e aceite. As análises da secretaria
            e dos professores também podem se sobrepor.
        </p>
    </div>

    <fieldset class="rounded-lg border border-gray-200 dark:border-gray-700 p-4">
        <legend class="px-1 text-sm font-semibold text-gray-800 dark:text-gray-200">Inscrições</legend>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="data_inicio_inscricao" class="block font-medium text-sm text-gray-700 dark:text-gray-300">Início das inscrições</label>
                <input type="date" id="data_inicio_inscricao" name="data_inicio_inscricao"
                       value="{{ old('data_inicio_inscricao', $periodo->data_inicio_inscricao?->format('Y-m-d')) }}"
                       required
                       class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('data_inicio_inscricao')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="data_fim_inscricao" class="block font-medium text-sm text-gray-700 dark:text-gray-300">Fim das inscrições</label>
                <input type="date" id="data_fim_inscricao" name="data_fim_inscricao"
                       value="{{ old('data_fim_inscricao', $periodo->data_fim_inscricao?->format('Y-m-d')) }}"
                       required
                       class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('data_fim_inscricao')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </fieldset>

    <fieldset class="rounded-lg border border-gray-200 dark:border-gray-700 p-4">
        <legend class="px-1 text-sm font-semibold text-gray-800 dark:text-gray-200">Análise da Secretaria</legend>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="data_inicio_analise_secretaria" class="block font-medium text-sm text-gray-700 dark:text-gray-300">Início da análise da Secretaria</label>
                <input type="date" id="data_inicio_analise_secretaria" name="data_inicio_analise_secretaria"
                       value="{{ old('data_inicio_analise_secretaria', $periodo->data_inicio_analise_secretaria?->format('Y-m-d')) }}"
                       required
                       class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('data_inicio_analise_secretaria')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="data_fim_analise_secretaria" class="block font-medium text-sm text-gray-700 dark:text-gray-300">Fim da análise da Secretaria</label>
                <input type="date" id="data_fim_analise_secretaria" name="data_fim_analise_secretaria"
                       value="{{ old('data_fim_analise_secretaria', $periodo->data_fim_analise_secretaria?->format('Y-m-d')) }}"
                       required
                       class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('data_fim_analise_secretaria')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </fieldset>

    <fieldset class="rounded-lg border border-gray-200 dark:border-gray-700 p-4">
        <legend class="px-1 text-sm font-semibold text-gray-800 dark:text-gray-200">Análise dos Professores</legend>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="data_inicio_analise_professor" class="block font-medium text-sm text-gray-700 dark:text-gray-300">Início da análise dos professores</label>
                <input type="date" id="data_inicio_analise_professor" name="data_inicio_analise_professor"
                       value="{{ old('data_inicio_analise_professor', $periodo->data_inicio_analise_professor?->format('Y-m-d')) }}"
                       required
                       class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('data_inicio_analise_professor')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="data_fim_analise_professor" class="block font-medium text-sm text-gray-700 dark:text-gray-300">Fim da análise dos professores</label>
                <input type="date" id="data_fim_analise_professor" name="data_fim_analise_professor"
                       value="{{ old('data_fim_analise_professor', $periodo->data_fim_analise_professor?->format('Y-m-d')) }}"
                       required
                       class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('data_fim_analise_professor')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </fieldset>

    <fieldset class="rounded-lg border border-gray-200 dark:border-gray-700 p-4">
        <legend class="px-1 text-sm font-semibold text-gray-800 dark:text-gray-200">Aceite</legend>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="data_inicio_aceite" class="block font-medium text-sm text-gray-700 dark:text-gray-300">Início do aceite</label>
                <input type="date" id="data_inicio_aceite" name="data_inicio_aceite"
                       value="{{ old('data_inicio_aceite', $periodo->data_inicio_aceite?->format('Y-m-d')) }}"
                       required
                       class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('data_inicio_aceite')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="data_fim_aceite" class="block font-medium text-sm text-gray-700 dark:text-gray-300">Fim do aceite</label>
                <input type="date" id="data_fim_aceite" name="data_fim_aceite"
                       value="{{ old('data_fim_aceite', $periodo->data_fim_aceite?->format('Y-m-d')) }}"
                       required
                       class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('data_fim_aceite')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </fieldset>
</div>
