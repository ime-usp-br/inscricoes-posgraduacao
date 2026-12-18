@props(['inscricao'])

@php
    $aceite = $inscricao->aceiteInscricao;
    $decisoes = $aceite?->disciplinas->keyBy('slot') ?? collect();
    $urlAceite = $aceite?->prazo_aceite_em !== null
        ? \Illuminate\Support\Facades\URL::temporarySignedRoute('inscricao.aceite.show', $aceite->prazo_aceite_em, ['inscricao' => $inscricao->id])
        : null;
    $menuItemClass = 'block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 transition hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:text-gray-300 dark:hover:bg-gray-800 dark:focus:bg-gray-800';
    $temAcoesMenu = $aceite !== null && (
        $urlAceite !== null
        || $aceite->status === \App\Enums\AceiteInscricaoStatus::Pendente
        || auth()->user()?->isAdmin()
    );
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
                <div class="flex flex-wrap items-center gap-3">
                    @if ($aceite && $temAcoesMenu)
                        <x-table-actions-menu>
                            @if ($urlAceite)
                                <a href="{{ $urlAceite }}" target="_blank" rel="noopener"
                                   role="menuitem"
                                   class="{{ $menuItemClass }}"
                                   x-on:click="open = false">
                                    Abrir aceite
                                </a>
                                <button
                                    type="button"
                                    role="menuitem"
                                    x-data="{ copied: false }"
                                    x-on:click.stop="
                                        const url = @js($urlAceite);
                                        const done = () => {
                                            copied = true;
                                            setTimeout(() => copied = false, 2000);
                                        };

                                        if (navigator.clipboard?.writeText) {
                                            navigator.clipboard.writeText(url).then(done).catch(() => window.prompt('Copie o link:', url));
                                        } else {
                                            window.prompt('Copie o link:', url);
                                        }
                                    "
                                    class="{{ $menuItemClass }}"
                                >
                                    <span x-text="copied ? 'Link copiado!' : 'Copiar link'">Copiar link</span>
                                </button>
                            @endif

                            @if ($aceite->status === \App\Enums\AceiteInscricaoStatus::Pendente)
                                <form method="POST" action="{{ route('secretaria.aceites.reenviar', $aceite) }}">
                                    @csrf
                                    <button type="submit" role="menuitem"
                                            class="{{ $menuItemClass }}"
                                            x-on:click="open = false">
                                        Reenviar e-mail
                                    </button>
                                </form>
                            @endif

                            @if (auth()->user()?->isAdmin())
                                <div class="my-1 border-t border-gray-200 dark:border-gray-600"></div>
                                <button type="button" role="menuitem"
                                        class="{{ $menuItemClass }}"
                                        x-on:click="open = false; $dispatch('open-modal', 'reabrir-aceite-{{ $aceite->id }}')">
                                    Reabrir aceite
                                </button>
                                <button type="button" role="menuitem"
                                        class="block w-full px-4 py-2 text-start text-sm leading-5 text-red-700 transition hover:bg-red-50 focus:bg-red-50 focus:outline-none dark:text-red-300 dark:hover:bg-red-900/30 dark:focus:bg-red-900/30"
                                        x-on:click="open = false; $dispatch('open-modal', 'cancelar-aceite-{{ $aceite->id }}')">
                                    Cancelar convite
                                </button>
                            @endif
                        </x-table-actions-menu>
                    @endif

                    <a href="{{ route('secretaria.aceites.index', ['periodo_id' => $inscricao->periodo_id]) }}"
                       class="text-sm font-semibold text-blue-700 dark:text-blue-400 hover:underline">
                        Ver todos os aceites
                    </a>
                </div>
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

            @endif
        </div>
    </div>
    @if ($aceite && auth()->user()?->isAdmin())
        @php
            $errosReabrirItem = $errors->getBag('reabrir-aceite-'.$aceite->id);
            $errosCancelarItem = $errors->getBag('cancelar-aceite-'.$aceite->id);
        @endphp
        <x-modal name="reabrir-aceite-{{ $aceite->id }}" maxWidth="lg" :show="$errosReabrirItem->any()">
            <form method="POST" action="{{ route('secretaria.aceites.reabrir', $aceite) }}" class="p-6 space-y-4">
                @csrf
                @if ($errosReabrirItem->any())
                    <div class="rounded-md bg-red-50 dark:bg-red-900/30 p-4 text-sm text-red-800 dark:text-red-200 space-y-1">
                        @foreach ($errosReabrirItem->all() as $erro)
                            <p>{{ $erro }}</p>
                        @endforeach
                    </div>
                @endif
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                        Reabrir aceite de {{ $inscricao->nome_completo }}
                    </h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        A reabertura apaga as decisões salvas e volta o aceite para pendente. Informe o novo prazo.
                    </p>
                </div>

                <div>
                    <x-input-label for="novo_prazo_{{ $aceite->id }}" value="Novo prazo" />
                    <input id="novo_prazo_{{ $aceite->id }}"
                           type="date"
                           name="novo_prazo"
                           required
                           min="{{ now()->toDateString() }}"
                           value="{{ $errosReabrirItem->any() ? old('novo_prazo') : '' }}"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                </div>

                <div>
                    <x-input-label for="motivo_reabertura_{{ $aceite->id }}" value="Motivo (opcional)" />
                    <input id="motivo_reabertura_{{ $aceite->id }}"
                           type="text"
                           name="motivo"
                           maxlength="2000"
                           value="{{ $errosReabrirItem->any() ? old('motivo') : '' }}"
                           placeholder="Ex.: prorrogação solicitada pelo candidato"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                </div>

                <div class="flex flex-wrap justify-end gap-3 pt-2">
                    <x-secondary-button type="button"
                                        x-on:click="$dispatch('close-modal', 'reabrir-aceite-{{ $aceite->id }}')">
                        Cancelar
                    </x-secondary-button>
                    <button type="submit"
                            class="inline-flex items-center rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-2">
                        Confirmar reabertura
                    </button>
                </div>
            </form>
        </x-modal>

        <x-modal name="cancelar-aceite-{{ $aceite->id }}" maxWidth="lg" :show="$errosCancelarItem->any()">
            <form method="POST" action="{{ route('secretaria.aceites.cancelar', $aceite) }}" class="p-6 space-y-4">
                @csrf
                @if ($errosCancelarItem->any())
                    <div class="rounded-md bg-red-50 dark:bg-red-900/30 p-4 text-sm text-red-800 dark:text-red-200 space-y-1">
                        @foreach ($errosCancelarItem->all() as $erro)
                            <p>{{ $erro }}</p>
                        @endforeach
                    </div>
                @endif
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                        Cancelar convite de {{ $inscricao->nome_completo }}
                    </h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        Esta ação marca o convite como cancelado. O candidato não poderá responder enquanto ele estiver cancelado.
                    </p>
                </div>

                <div>
                    <x-input-label for="motivo_cancelamento_{{ $aceite->id }}" value="Motivo (opcional)" />
                    <input id="motivo_cancelamento_{{ $aceite->id }}"
                           type="text"
                           name="motivo"
                           maxlength="2000"
                           value="{{ $errosCancelarItem->any() ? old('motivo') : '' }}"
                           placeholder="Ex.: convite emitido indevidamente"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                </div>

                <div class="flex flex-wrap justify-end gap-3 pt-2">
                    <x-secondary-button type="button"
                                        x-on:click="$dispatch('close-modal', 'cancelar-aceite-{{ $aceite->id }}')">
                        Voltar
                    </x-secondary-button>
                    <button type="submit"
                            class="inline-flex items-center rounded-md bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-500 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2">
                        Confirmar cancelamento
                    </button>
                </div>
            </form>
        </x-modal>
    @endif
@endif
