<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                {{ __('Cadastrar Período de Inscrições') }}
            </h2>
            <x-back-link :href="route('periodo.index')" label="Voltar à lista" />
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

        @if ($errors->has('replicado'))
            <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-800">
                {{ $errors->first('replicado') }}
            </div>
        @endif

        @php
            $inicioInscricaoPadrao = old('data_inicio_inscricao', $periodo->data_inicio_inscricao?->format('Y-m-d'));
            $fimAceitePadrao = old(
                'data_fim_aceite',
                $periodo->data_fim_aceite?->format('Y-m-d')
                    ?? ($inicioInscricaoPadrao ? \Illuminate\Support\Carbon::parse($inicioInscricaoPadrao)->addMonthNoOverflow()->format('Y-m-d') : '')
            );
        @endphp

        {{-- Formulário --}}
        <form action="{{ route('periodo.confirmar') }}" method="POST" class="mt-6 space-y-6">
            @csrf
            
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 lg:p-8 text-gray-900">

                    <h1 class="text-2xl font-semibold text-gray-900">
                        Novo Período
                    </h1>

                    <p class="mt-4 text-gray-700 leading-relaxed">
                        Preencha os campos abaixo para cadastrar o período de inscrições.
                    </p>

                    <p class="mt-2 text-sm text-gray-600">
                        O status do período é calculado automaticamente pelo sistema no horário de Brasília.
                    </p>

                    {{-- Ano/Semestre --}}
                    <div class="flex gap-4 mb-4">

                        {{-- Ano --}}
                        <div class="w-1/2">
                            <label for="ano" class="block font-medium text-sm text-gray-700">Ano</label>
                            <input type="number" name="ano" id="ano"
                                    class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-blue-500 focus:ring-blue-500"
                                    value="{{ old('ano') }}" required>
                        </div>

                        {{-- Semestre --}}
                        <div class="w-1/2">
                            <label for="semestre" class="block font-medium text-sm text-gray-700">Semestre</label>
                            <select name="semestre" id="semestre"
                                    class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-blue-500 focus:ring-blue-500"
                                    required>
                                <option value="">Selecione</option>
                                <option value="1" @selected(old('semestre') == 1)>1</option>
                                <option value="2" @selected(old('semestre') == 2)>2</option>
                            </select>
                        </div>

                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label for="tipo" class="block font-medium text-sm text-gray-700">Tipo do período</label>
                            <select name="tipo" id="tipo" required
                                    class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                @foreach (\App\Enums\PeriodoTipo::cases() as $tipo)
                                    <option value="{{ $tipo->value }}" @selected(old('tipo', \App\Enums\PeriodoTipo::Regular->value) === $tipo->value)>
                                        {{ $tipo->label() }}
                                    </option>
                                @endforeach
                            </select>
                            @error('tipo')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="nome" class="block font-medium text-sm text-gray-700">Nome do período (opcional)</label>
                            <input type="text" name="nome" id="nome" maxlength="100"
                                   value="{{ old('nome') }}"
                                   placeholder="Ex.: Verão 2027, Alunos especiais..."
                                   class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            @error('nome')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                    </div>

                        {{-- Início das Inscrições --}}
                        <div>
                            <label for="inicio" class="block font-medium text-gray-700">
                                Início das Inscrições
                            </label>

                            <input
                                type="date"
                                id="data_inicio_inscricao"
                                name="data_inicio_inscricao"
                                value="{{ old('data_inicio_inscricao', $periodo->data_inicio_inscricao ?? '') }}"
                                required
                                class="mt-1 block w-full rounded-md shadow-sm
                                       bg-gray-100 text-gray-900
                                       border-gray-300
                                       focus:border-blue-500 focus:ring-blue-500"
                            >

                            @error('data_inicio_inscricao')
                                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Fim das inscrições --}}
                        <div>
                            <label for="fim" class="block font-medium text-gray-700">
                                Fim das Inscrições
                            </label>

                            <input
                                type="date"
                                id="data_fim_inscricao"
                                name="data_fim_inscricao"
                                value="{{ old('data_fim_inscricao', $periodo->data_fim_inscricao ?? '') }}"
                                required
                                class="mt-1 block w-full rounded-md shadow-sm
                                       bg-gray-100 text-gray-900
                                       border-gray-300
                                       focus:border-blue-500 focus:ring-blue-500"
                            >

                            @error('data_fim_inscricao')
                                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Fim do aceite --}}
                        <div class="mb-4">
                            <label for="data_fim_aceite" class="block font-medium text-gray-700">
                                Fim do Aceite
                            </label>
                            <input
                                type="date"
                                id="data_fim_aceite"
                                name="data_fim_aceite"
                                value="{{ $fimAceitePadrao }}"
                                class="mt-1 block w-full rounded-md shadow-sm
                                       bg-gray-100 text-gray-900
                                       border-gray-300
                                       focus:border-blue-500 focus:ring-blue-500"
                            >
                            <p class="mt-1 text-sm text-gray-600">
                                Data final para os candidatos responderem ao aceite, independentemente do envio do e-mail.
                                Se não informada, será definida como um mês após o início das inscrições.
                            </p>
                            @error('data_fim_aceite')
                                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div><br>

                        {{-- Botão --}}
                        <div>
                            <x-primary-button>
                                {{ __('Cadastrar Período') }}
                            </x-primary-button>
                        </div>
                </div>
            </div>
        </form>
        </div>
    </div>
</x-app-layout>