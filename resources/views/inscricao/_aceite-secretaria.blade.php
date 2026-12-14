@props(['inscricao'])

@php
    $aceite = $inscricao->aceiteInscricao;
    $decisoes = $aceite?->disciplinas->keyBy('slot') ?? collect();
@endphp

@if (config('aceite.habilitado'))
    <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg ring-1 ring-teal-200 dark:ring-teal-800">
        <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-200 dark:border-gray-600 pb-2">
                <div>
                    <h3 class="text-lg font-semibold">Aceite de disciplinas</h3>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        Acompanhamento da confirmação do candidato. A resposta pode ser alterada até o fim do prazo.
                    </p>
                </div>
                <a href="{{ route('secretaria.aceites.index', ['periodo_id' => $inscricao->periodo_id]) }}"
                   class="text-sm font-semibold text-blue-700 dark:text-blue-400 hover:underline">
                    Ver todos os aceites
                </a>
            </div>

            @if ($aceite === null)
                <div class="rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 p-4 text-sm text-gray-700 dark:text-gray-300">
                    Esta inscrição ainda não possui convite de aceite.
                    @if ($inscricao->podeReceberConviteAceite())
                        Ela já está elegível e pode ser notificada pela sincronização.
                    @else
                        É necessário aguardar a conclusão das avaliações de Secretaria e professor.
                    @endif
                </div>
            @else
                @php
                    $statusClasses = match ($aceite->status) {
                        \App\Enums\AceiteInscricaoStatus::Respondido => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
                        \App\Enums\AceiteInscricaoStatus::Expirado => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
                        \App\Enums\AceiteInscricaoStatus::Cancelado => 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
                        default => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                    };
                    $urlAceite = $aceite->prazo_aceite_em !== null
                        ? \Illuminate\Support\Facades\URL::temporarySignedRoute('inscricao.aceite.show', $aceite->prazo_aceite_em, ['inscricao' => $inscricao->id])
                        : null;
                @endphp

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
                    <div class="rounded-md border border-gray-200 dark:border-gray-700 p-3">
                        <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Situação</p>
                        <span class="mt-1 inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClasses }}">
                            {{ $aceite->status->label() }}
                        </span>
                    </div>
                    <div class="rounded-md border border-gray-200 dark:border-gray-700 p-3">
                        <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Prazo</p>
                        <p class="mt-1 font-medium">{{ $aceite->prazo_aceite_em?->format('d/m/Y H:i') ?? '—' }}</p>
                    </div>
                    <div class="rounded-md border border-gray-200 dark:border-gray-700 p-3">
                        <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Última resposta</p>
                        <p class="mt-1 font-medium">{{ $aceite->respondido_em?->format('d/m/Y H:i') ?? '—' }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                    <div class="rounded-md border border-gray-200 dark:border-gray-700 p-3">
                        <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Notificação inicial</p>
                        <p class="mt-1">{{ $aceite->notificacao_status->label() }} — {{ $aceite->notificacao_enviada_em?->format('d/m/Y H:i') ?? '—' }}</p>
                        @if ($aceite->notificacao_erro)
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $aceite->notificacao_erro }}</p>
                        @endif
                    </div>
                    <div class="rounded-md border border-gray-200 dark:border-gray-700 p-3">
                        <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Lembrete final</p>
                        <p class="mt-1">{{ $aceite->lembrete_status->label() }} — {{ $aceite->lembrete_enviado_em?->format('d/m/Y H:i') ?? '—' }}</p>
                        @if ($aceite->lembrete_erro)
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $aceite->lembrete_erro }}</p>
                        @endif
                    </div>
                </div>

                <x-data-table caption="Decisões do aceite">
                    <thead>
                        <tr class="text-left text-gray-600 dark:text-gray-400">
                            <th class="px-4 py-3 font-semibold">Disciplina</th>
                            <th class="px-4 py-3 font-semibold">Resultado</th>
                            <th class="px-4 py-3 font-semibold">Decisão</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($inscricao->disciplinasComResolucaoFinal() as $item)
                            @php
                                $decisao = $decisoes->get($item['slot'])?->decisao;
                            @endphp
                            <tr class="bg-white dark:bg-gray-900 shadow-sm ring-1 ring-gray-200 dark:ring-gray-700">
                                <td class="px-4 py-3 rounded-l-lg">
                                    <p class="font-medium">{{ $item['disciplina']->codigo_completo }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $item['disciplina']->nome }}</p>
                                </td>
                                <td class="px-4 py-3 text-sm">
                                    {{ match ($item['resultado']) {
                                        'aprovada' => 'Aprovada',
                                        'reprovada_secretaria' => 'Reprovada pela Secretaria',
                                        'reprovada_professor' => 'Reprovada pelo professor',
                                        default => 'Em análise',
                                    } }}
                                </td>
                                <td class="px-4 py-3 rounded-r-lg text-sm">
                                    @if ($decisao)
                                        {{ $decisao->label() }}
                                    @else
                                        <span class="text-gray-500 dark:text-gray-400">Aguardando</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-data-table>

                <div class="flex flex-wrap items-center gap-3 border-t border-gray-200 dark:border-gray-600 pt-4 text-sm">
                    @if ($urlAceite)
                        <a href="{{ $urlAceite }}" target="_blank" rel="noopener"
                           class="font-semibold text-blue-700 dark:text-blue-400 hover:underline">
                            Abrir link do aceite
                        </a>
                    @endif

                    @if (in_array($aceite->status, [\App\Enums\AceiteInscricaoStatus::Pendente, \App\Enums\AceiteInscricaoStatus::Expirado], true))
                        <form method="POST" action="{{ route('secretaria.aceites.reenviar', $aceite) }}">
                            @csrf
                            <button type="submit" class="font-semibold text-indigo-700 dark:text-indigo-300 hover:underline">
                                Reenviar e-mail
                            </button>
                        </form>
                    @endif

                    @if (auth()->user()?->isAdmin())
                        <form method="POST" action="{{ route('secretaria.aceites.reabrir', $aceite) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="date" name="novo_prazo" required
                                   class="rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1 text-xs" />
                            <input type="text" name="motivo" placeholder="Motivo (opcional)"
                                   class="rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1 text-xs" />
                            <button type="submit" class="font-semibold text-amber-700 dark:text-amber-300 hover:underline">
                                Reabrir aceite
                            </button>
                        </form>

                        <form method="POST" action="{{ route('secretaria.aceites.cancelar', $aceite) }}"
                              onsubmit="return confirm('Cancelar este convite de aceite?');">
                            @csrf
                            <button type="submit" class="font-semibold text-red-700 dark:text-red-300 hover:underline">
                                Cancelar convite
                            </button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endif
