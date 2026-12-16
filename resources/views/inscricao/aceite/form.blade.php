<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                Aceite de disciplinas
            </h2>
            <span class="text-sm text-gray-600 dark:text-gray-400">
                Período {{ $periodo?->ano }}/{{ $periodo?->semestre }}
            </span>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-4">
            @if (session('success'))
                <div class="rounded-md bg-green-50 dark:bg-green-900/30 p-4 text-sm text-green-800 dark:text-green-200">
                    {{ session('success') }}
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
                    <div class="space-y-2">
                        <p class="text-sm text-gray-600 dark:text-gray-400">
                            Candidato(a): <strong>{{ $inscricao->nome_completo }}</strong>
                            @if ($inscricao->numero_usp)
                                — NUSP {{ $inscricao->numero_usp }}
                            @endif
                        </p>
                        <p class="text-sm text-gray-600 dark:text-gray-400">
                            Prazo para responder: <strong>{{ $aceite->prazo_aceite_em?->format('d/m/Y H:i') }}</strong>.
                        </p>
                        <p class="text-sm text-gray-600 dark:text-gray-400">
                            Marque as disciplinas que deseja cursar. Você pode aceitar no máximo 2 disciplinas;
                            quando houver mais disciplinas aprovadas, as duas primeiras vêm marcadas e você pode
                            ajustar a seleção. Você pode alterar sua resposta até o fim do prazo.
                        </p>
                    </div>

                    @if ($aceite->status === \App\Enums\AceiteInscricaoStatus::Respondido)
                        <div class="rounded-md border border-blue-200 dark:border-blue-800 bg-blue-50 dark:bg-blue-900/30 p-4 text-sm text-blue-800 dark:text-blue-200">
                            Sua resposta já foi registrada. Se houver novas disciplinas aprovadas ou alterações, você pode
                            atualizar sua escolha e salvar novamente até o fim do prazo.
                        </div>
                    @endif

                    @if ($novas !== [])
                        <div class="rounded-md border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/30 p-4 text-sm text-amber-800 dark:text-amber-200">
                            Há disciplinas aprovadas recentemente. Confirme abaixo se deseja cursá-las.
                        </div>
                    @endif

                    @if ($ofertadas === [])
                        <div class="rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 p-4 text-sm text-gray-700 dark:text-gray-300">
                            Nenhuma disciplina está disponível para aceite neste momento.
                        </div>
                    @endif

                    <form method="POST" action="{{ $urlFormulario }}" class="space-y-6">
                        @csrf

                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead>
                                    <tr class="border-b border-gray-200 dark:border-gray-700 text-left text-gray-600 dark:text-gray-400">
                                        <th class="px-3 py-3 font-semibold">Aceitar</th>
                                        <th class="px-3 py-3 font-semibold">Disciplina</th>
                                        <th class="px-3 py-3 font-semibold">Secretaria</th>
                                        <th class="px-3 py-3 font-semibold">Professor</th>
                                        <th class="px-3 py-3 font-semibold">Resultado</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                    @foreach ($disciplinas as $item)
                                        @php
                                            $slot = $item['slot'];
                                            $disciplina = $item['disciplina'];
                                            $aprovada = $item['resultado'] === 'aprovada';
                                            $resultadoLabel = match ($item['resultado']) {
                                                'aprovada' => 'Aprovada',
                                                'reprovada_secretaria' => 'Reprovada pela Secretaria',
                                                'reprovada_professor' => 'Reprovada pelo professor',
                                                default => 'Em análise',
                                            };
                                            $resultadoClasses = match ($item['resultado']) {
                                                'aprovada' => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
                                                'reprovada_secretaria', 'reprovada_professor' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
                                                default => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
                                            };
                                        @endphp

                                        <tr class="align-top">
                                            <td class="px-3 py-4">
                                                @if ($aprovada)
                                                    <input type="checkbox"
                                                           name="aceites[]"
                                                           value="{{ $slot }}"
                                                           class="aceite-disciplina-checkbox rounded border-gray-300 dark:border-gray-600"
                                                           @checked(in_array($slot, $selecionados, true)) />
                                                @else
                                                    <span class="text-xs text-gray-500 dark:text-gray-400">—</span>
                                                @endif
                                            </td>
                                            <td class="px-3 py-4">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="font-semibold">{{ $disciplina->codigo_completo }}</span>
                                                    <span>— {{ $disciplina->nome }}</span>
                                                    @if (in_array($slot, $novas, true))
                                                        <span class="inline-flex items-center rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300">
                                                            Nova
                                                        </span>
                                                    @endif
                                                </div>
                                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                                    {{ $disciplina->departamento }}
                                                    @if ($disciplina->professor_nome)
                                                        — {{ $disciplina->professor_nome }}
                                                    @endif
                                                </p>
                                            </td>
                                            <td class="px-3 py-4 text-gray-700 dark:text-gray-300">
                                                {{ $item['aprovacao_secretaria']?->label() ?? '—' }}
                                            </td>
                                            <td class="px-3 py-4 text-gray-700 dark:text-gray-300">
                                                {{ $item['aprovacao_professor']?->label() ?? 'Em análise' }}
                                            </td>
                                            <td class="px-3 py-4">
                                                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $resultadoClasses }}">
                                                    {{ $resultadoLabel }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 border-t border-gray-200 dark:border-gray-700 pt-4">
                            <x-primary-button>
                                Salvar aceite
                            </x-primary-button>
                            <span class="text-sm text-gray-600 dark:text-gray-400">
                                Você pode desmarcar todas as disciplinas e salvar mesmo assim, respeitando o máximo de 2 aceites.
                            </span>
                        </div>
                    </form>

                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Este link é pessoal e intransferível. Em caso de dúvidas, entre em contato com a Secretaria.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const checkboxes = Array.from(document.querySelectorAll('.aceite-disciplina-checkbox'));
            const max = {{ \App\Models\AceiteInscricao::MAX_DISCIPLINAS_ACEITAS }};

            const atualizarLimite = () => {
                const marcados = checkboxes.filter((checkbox) => checkbox.checked).length;

                checkboxes.forEach((checkbox) => {
                    if (! checkbox.checked) {
                        checkbox.disabled = marcados >= max;
                    }
                });
            };

            checkboxes.forEach((checkbox) => checkbox.addEventListener('change', atualizarLimite));
            atualizarLimite();
        })();
    </script>
</x-app-layout>
