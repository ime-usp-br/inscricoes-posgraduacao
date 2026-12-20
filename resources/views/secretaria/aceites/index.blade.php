<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                Aceites de disciplinas
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('secretaria.aceites.relatorio') }}" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="periodo_id" value="{{ $todosPeriodos ? '' : $periodoId }}">
                    <input type="hidden" name="q" value="{{ $search }}">
                    <input type="hidden" name="status" value="{{ $status }}">
                    <input type="hidden" name="notificacao_status" value="{{ $notificacaoStatus }}">
                    <input type="hidden" name="disciplina_id" value="{{ $disciplinaId > 0 ? $disciplinaId : '' }}">
                    <button type="submit" name="aba" value="aceites"
                            class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 hover:cursor-pointer">
                        Exportar aceites (XLSX)
                    </button>
                    <button type="submit" name="aba" value="situacao"
                            class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 hover:cursor-pointer">
                        Exportar situação geral (XLSX)
                    </button>
                </form>
                <x-back-link :href="route('secretaria')" label="Voltar à Secretaria" />
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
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
                    <form method="GET" action="{{ route('secretaria.aceites.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-3">
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Busca</label>
                            <input type="search" name="q" value="{{ $search }}" placeholder="Nome ou e-mail..."
                                   class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm focus:border-blue-500 focus:ring-blue-500" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Período</label>
                            <select name="periodo_id" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm">
                                <option value="" @selected($todosPeriodos)>Todos</option>
                                @foreach ($periodos as $p)
                                    <option value="{{ $p->id }}" @selected(! $todosPeriodos && (int) $periodoId === (int) $p->id)>
                                        {{ $p->nomeExibicao() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Situação</label>
                            <select name="status" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm">
                                <option value="">Todas</option>
                                <option value="nao_notificado" @selected($status === 'nao_notificado')>Não notificado</option>
                                <option value="pendente" @selected($status === 'pendente')>Aguardando aceite</option>
                                <option value="respondido" @selected($status === 'respondido')>Respondido</option>
                                <option value="respondido_com_pendencias" @selected($status === 'respondido_com_pendencias')>Respondido com pendências</option>
                                <option value="expirado" @selected($status === 'expirado')>Expirado</option>
                                <option value="cancelado" @selected($status === 'cancelado')>Cancelado</option>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Situação da notificação</label>
                            <select name="notificacao_status" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm">
                                <option value="">Todas</option>
                                <option value="nao_enviada" @selected($notificacaoStatus === 'nao_enviada')>Não enviada</option>
                                <option value="agendada" @selected($notificacaoStatus === 'agendada')>Agendada</option>
                                <option value="enviada" @selected($notificacaoStatus === 'enviada')>Enviada</option>
                                <option value="falhou" @selected($notificacaoStatus === 'falhou')>Falhou</option>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Disciplina</label>
                            <select name="disciplina_id" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 shadow-sm">
                                <option value="">Todas</option>
                                @foreach ($disciplinas as $d)
                                    <option value="{{ $d->id }}" @selected((int) $disciplinaId === (int) $d->id)>
                                        {{ $d->codigo_completo }} — {{ $d->nome }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="md:col-span-2 flex items-end gap-2">
                            <button type="submit" class="inline-flex w-full justify-center rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-gray-800 dark:bg-gray-200 dark:text-gray-900 dark:hover:bg-white">
                                Filtrar
                            </button>
                            @if ($limparFiltros)
                                <a href="{{ route('secretaria.aceites.index') }}"
                                   class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                                    Limpar
                                </a>
                            @endif
                        </div>
                    </form>

                    <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-6 gap-3">
                        @foreach ([
                            ['label' => 'Elegíveis', 'valor' => $resumo['elegiveis'], 'classe' => 'text-blue-700 dark:text-blue-300'],
                            ['label' => 'Notificados', 'valor' => $resumo['notificados'], 'classe' => 'text-indigo-700 dark:text-indigo-300'],
                            ['label' => 'Respondidos', 'valor' => $resumo['respondidos'], 'classe' => 'text-green-700 dark:text-green-300'],
                            ['label' => 'Com pendências', 'valor' => $resumo['com_pendencias'], 'classe' => 'text-amber-700 dark:text-amber-300'],
                            ['label' => 'Aceitaram', 'valor' => $resumo['aceitaram'], 'classe' => 'text-emerald-700 dark:text-emerald-300'],
                            ['label' => 'Nenhuma aceita', 'valor' => $resumo['sem_nenhuma'], 'classe' => 'text-gray-700 dark:text-gray-300'],
                            ['label' => 'Aguardando', 'valor' => $resumo['pendentes'], 'classe' => 'text-blue-700 dark:text-blue-300'],
                            ['label' => 'Expirados', 'valor' => $resumo['expirados'], 'classe' => 'text-red-700 dark:text-red-300'],
                            ['label' => 'Falhas de envio', 'valor' => $resumo['falhas'], 'classe' => 'text-red-700 dark:text-red-300'],
                            ['label' => 'Sem e-mail', 'valor' => $resumo['sem_email'], 'classe' => 'text-amber-700 dark:text-amber-300'],
                            ['label' => 'Análise incompleta', 'valor' => $resumo['analise_incompleta'], 'classe' => 'text-amber-700 dark:text-amber-300'],
                            ['label' => 'Convites criados', 'valor' => $resumo['total_aceites'], 'classe' => 'text-gray-700 dark:text-gray-300'],
                        ] as $card)
                            <div class="rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                                <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $card['label'] }}</p>
                                <p class="mt-1 text-xl font-semibold {{ $card['classe'] }}">{{ $card['valor'] }}</p>
                            </div>
                        @endforeach
                    </div>

                    @if (! $todosPeriodos && $periodoSelecionado)
                        @php
                            $errosLote = $errors->getBag('reabrir-aceite-lote');
                        @endphp
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <div id="periodo-aceite" class="scroll-mt-24 rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="text-sm text-gray-600 dark:text-gray-400">
                                        <p class="font-medium text-gray-800 dark:text-gray-200">Período de aceite</p>
                                        <p>Data final para os candidatos responderem ao aceite, independente do envio do e-mail.</p>
                                        <p class="mt-1 font-medium text-gray-800 dark:text-gray-200">
                                            Período atual:
                                            {{ $periodoSelecionado->data_inicio_aceite?->format('d/m/Y H:i') ?? 'não definido' }}
                                            até
                                            {{ $periodoSelecionado->data_fim_aceite?->format('d/m/Y H:i') ?? 'não definido' }}
                                        </p>
                                        @if ($ultimaSincronizacao)
                                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                                Última verificação de envios: {{ \Illuminate\Support\Carbon::parse($ultimaSincronizacao['em'])->format('d/m/Y H:i') }}
                                                @if (($ultimaSincronizacao['origem'] ?? null) === 'automatica')
                                                    (automática)
                                                @elseif (! empty($ultimaSincronizacao['por']))
                                                    por {{ $ultimaSincronizacao['por'] }}
                                                @endif
                                            </p>
                                        @endif
                                    </div>

                                    <button type="button"
                                            x-data
                                            x-on:click="$dispatch('open-modal', 'reabrir-aceite-lote')"
                                            class="inline-flex items-center rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-amber-500 hover:cursor-pointer">
                                        Alterar data final
                                    </button>
                                </div>
                            </div>

                            <div id="convites-pendentes" class="scroll-mt-24 rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="text-sm text-gray-600 dark:text-gray-400">
                                        <p class="font-medium text-gray-800 dark:text-gray-200">Convites pendentes</p>
                                        <p>Reenvia apenas convites já existentes e pendentes, respeitando o intervalo mínimo entre reenvios.</p>
                                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                            <span class="font-medium text-gray-700 dark:text-gray-300">{{ $resumoConvitesPendentes['pendentes'] }}</span> convite(s) pendente(s) no período. Cooldown de reenvio: {{ $resumoConvitesPendentes['cooldown_horas'] }}h.
                                        </p>
                                        @if ($resumoConvitesPendentes['em_cooldown'] > 0 && $resumoConvitesPendentes['proximo_reenvio_em'])
                                            <p class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-300">
                                                Cooldown ativo: {{ $resumoConvitesPendentes['em_cooldown'] }} convite(s) em espera; faltam {{ $resumoConvitesPendentes['tempo_restante'] }}
                                                (próximo reenvio em {{ $resumoConvitesPendentes['proximo_reenvio_em']->format('d/m/Y H:i') }}).
                                            </p>
                                        @elseif ($resumoConvitesPendentes['pendentes'] > 0)
                                            <p class="mt-1 text-xs font-medium text-green-700 dark:text-green-300">
                                                Reenvio disponível agora.
                                            </p>
                                        @endif
                                    </div>

                                    <form method="POST"
                                          action="{{ route('secretaria.aceites.reenviar-lote') }}"
                                          onsubmit="return confirm('Reenviar os convites de aceite pendentes do período selecionado? O intervalo mínimo entre reenvios é respeitado.');">
                                        @csrf
                                        <input type="hidden" name="periodo_id" value="{{ $periodoId }}">
                                        <button type="submit"
                                                class="inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 hover:cursor-pointer">
                                            Reenviar convites pendentes
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <x-modal name="reabrir-aceite-lote" maxWidth="lg" :show="$errosLote->any()">
                            <form method="POST" action="{{ route('secretaria.aceites.reabrir-lote') }}" class="p-6 space-y-4">
                                @csrf
                                <input type="hidden" name="periodo_id" value="{{ $periodoSelecionado->id }}">

                                @if ($errosLote->any())
                                    <div class="rounded-md bg-red-50 dark:bg-red-900/30 p-4 text-sm text-red-800 dark:text-red-200 space-y-1">
                                        @foreach ($errosLote->all() as $erro)
                                            <p>{{ $erro }}</p>
                                        @endforeach
                                    </div>
                                @endif

                                <div>
                                    <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                                        Alterar data final do aceite
                                    </h2>
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                        Atualiza a data final do período e reabre em lote os aceites expirados. Os candidatos reabertos serão notificados por e-mail com o novo link. Informe a nova data final.
                                    </p>
                                </div>

                                <div>
                                    <x-input-label for="novo_prazo_lote" value="Nova data final" />
                                    <input id="novo_prazo_lote"
                                           type="date"
                                           name="novo_prazo"
                                           required
                                           min="{{ now()->toDateString() }}"
                                           value="{{ $errosLote->any() ? old('novo_prazo', $periodoSelecionado->data_fim_aceite?->format('Y-m-d')) : $periodoSelecionado->data_fim_aceite?->format('Y-m-d') }}"
                                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                                </div>

                                <div>
                                    <x-input-label for="motivo_lote" value="Motivo (opcional)" />
                                    <input id="motivo_lote"
                                           type="text"
                                           name="motivo"
                                           maxlength="2000"
                                           value="{{ $errosLote->any() ? old('motivo') : '' }}"
                                           placeholder="Ex.: prorrogação do prazo"
                                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                                </div>

                                <div class="flex flex-wrap justify-end gap-3 pt-2">
                                    <x-secondary-button type="button"
                                                        x-on:click="$dispatch('close-modal', 'reabrir-aceite-lote')">
                                        Cancelar
                                    </x-secondary-button>
                                    <button type="submit"
                                            class="inline-flex items-center rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-2">
                                        Salvar data final e reabrir em lote
                                    </button>
                                </div>
                            </form>
                        </x-modal>
                    @endif

                    @if (auth()->user()?->isAdmin())
                        <div id="reprocessamento-envios" class="scroll-mt-24 rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50/60 dark:bg-amber-900/20 px-4 py-3">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="text-sm text-gray-600 dark:text-gray-400">
                                    <p class="font-medium text-gray-800 dark:text-gray-200">Reprocessar envios pendentes</p>
                                    <p>Ação administrativa de contingência. No fluxo normal, os convites são enviados automaticamente no início do período de aceite e quando o professor conclui a análise. Use apenas para criar convites faltantes ou reprocessar notificações não enviadas/falhas.</p>
                                </div>

                                @if (! $todosPeriodos && $periodoId > 0)
                                    <form method="POST"
                                          action="{{ route('secretaria.aceites.reprocessar') }}"
                                          onsubmit="return confirm('Reprocessar os envios pendentes do período selecionado? Serão criados convites faltantes e enfileiradas notificações iniciais ainda não enviadas ou com falha.');">
                                        @csrf
                                        <input type="hidden" name="periodo_id" value="{{ $periodoId }}">
                                        <button type="submit"
                                                class="inline-flex items-center rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-amber-500">
                                            Reprocessar envios pendentes
                                        </button>
                                    </form>
                                @else
                                    <span class="text-sm text-gray-500 dark:text-gray-400">Selecione um período para reprocessar.</span>
                                @endif
                            </div>
                        </div>
                    @endif

                    <x-data-table caption="Aceites de disciplinas">
                        <thead>
                            <tr class="text-left text-gray-600 dark:text-gray-400">
                                <th class="px-4 py-3 font-semibold">Candidato</th>
                                <th class="px-4 py-3 font-semibold">Notificação</th>
                                <th class="px-4 py-3 font-semibold">Lembrete</th>
                                <th class="px-4 py-3 font-semibold">Prazo</th>
                                <th class="px-4 py-3 font-semibold">Situação</th>
                                <th class="px-4 py-3 font-semibold">Disciplinas aceitas</th>
                                <th class="px-4 py-3 font-semibold text-right">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($inscricoes as $inscricao)
                                @php
                                    $aceite = $inscricao->aceiteInscricao;
                                    $ofertadas = collect($inscricao->disciplinasElegiveisParaAceite())->keyBy('slot');
                                    $decisoes = $aceite?->disciplinas->keyBy('slot') ?? collect();
                                    $aceitas = [];
                                    $novas = false;
                                    $recusadas = 0;
                                    $revogadas = 0;

                                    foreach ($ofertadas as $slot => $item) {
                                        $decisao = $decisoes->get($slot)?->decisao;

                                        if ($decisao === \App\Enums\AceiteDisciplinaDecisao::Aceita) {
                                            $aceitas[] = $item['disciplina'];
                                        } elseif ($decisao === \App\Enums\AceiteDisciplinaDecisao::Recusada) {
                                            $recusadas++;
                                        } elseif ($decisao === \App\Enums\AceiteDisciplinaDecisao::Revogada) {
                                            $revogadas++;
                                            $novas = true;
                                        } else {
                                            $novas = true;
                                        }
                                    }

                                    $statusLabel = $aceite?->status->label() ?? 'Não notificado';
                                    $statusClasses = match ($aceite?->status) {
                                        \App\Enums\AceiteInscricaoStatus::Respondido => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
                                        \App\Enums\AceiteInscricaoStatus::Expirado => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
                                        \App\Enums\AceiteInscricaoStatus::Cancelado => 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
                                        \App\Enums\AceiteInscricaoStatus::Pendente => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                                        default => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
                                    };
                                    $urlAceite = $aceite?->prazo_aceite_em !== null
                                        ? \Illuminate\Support\Facades\URL::temporarySignedRoute('inscricao.aceite.show', $aceite->prazo_aceite_em, ['inscricao' => $inscricao->id])
                                        : null;
                                @endphp

                                <tr class="bg-white dark:bg-gray-900 shadow-sm ring-1 ring-gray-200 dark:ring-gray-700 align-top">
                                    <td class="px-4 py-4 rounded-l-lg">
                                        <a href="{{ route('inscricoes.show', $inscricao) }}" class="font-medium text-blue-700 dark:text-blue-400 hover:underline">
                                            {{ $inscricao->nome_completo }}
                                        </a>
                                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $inscricao->email ?: 'sem e-mail' }}</p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $inscricao->periodo?->nomeExibicao() ?? '—' }}</p>
                                    </td>
                                    <td class="px-4 py-4 text-sm text-gray-700 dark:text-gray-300">
                                        @if ($aceite)
                                            <p class="font-medium">{{ $aceite->notificacao_status->label() }}</p>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                                {{ $aceite->notificacao_enviada_em?->format('d/m/Y H:i') ?? '—' }}
                                            </p>
                                            @if ($aceite->notificacao_erro)
                                                <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $aceite->notificacao_erro }}</p>
                                            @endif
                                        @else
                                            <span class="text-gray-500 dark:text-gray-400">Ainda não notificado</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 text-sm text-gray-700 dark:text-gray-300">
                                        @if ($aceite)
                                            <p class="font-medium">{{ $aceite->lembrete_status->label() }}</p>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                                {{ $aceite->lembrete_enviado_em?->format('d/m/Y H:i') ?? '—' }}
                                            </p>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 text-sm text-gray-700 dark:text-gray-300">
                                        {{ $aceite?->prazo_aceite_em?->format('d/m/Y H:i') ?? '—' }}
                                    </td>
                                    <td class="px-4 py-4">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClasses }}">
                                            {{ $statusLabel }}
                                        </span>
                                        @if ($novas)
                                            <span class="mt-1 block text-xs font-semibold text-amber-700 dark:text-amber-300">Nova disciplina</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 text-sm text-gray-700 dark:text-gray-300">
                                        @if ($aceitas !== [])
                                            <div class="flex flex-wrap gap-1">
                                                @foreach ($aceitas as $disciplina)
                                                    <span class="inline-flex items-center rounded-full bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-800 dark:bg-green-900/40 dark:text-green-300">
                                                        {{ $disciplina->codigo_completo }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-gray-500 dark:text-gray-400">Nenhuma</span>
                                        @endif
                                        @if ($recusadas > 0)
                                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $recusadas }} recusada(s)</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 text-right rounded-r-lg text-sm">
                                        <div class="inline-flex justify-end">
                                            @if ($aceite)
                                                @php
                                                    $menuItemClass = 'block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 transition hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:text-gray-300 dark:hover:bg-gray-800 dark:focus:bg-gray-800';
                                                    $temAcoesMenu = $urlAceite !== null
                                                        || $aceite->status === \App\Enums\AceiteInscricaoStatus::Pendente
                                                        || auth()->user()?->isAdmin();
                                                @endphp

                                                @if ($temAcoesMenu)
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
                                                @else
                                                    <span class="text-gray-400 dark:text-gray-500">—</span>
                                                @endif
                                            @else
                                                <span class="text-gray-400 dark:text-gray-500">—</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-8 text-center text-gray-600 dark:text-gray-400">
                                        Nenhuma inscrição encontrada para os filtros selecionados.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </x-data-table>

                    @if (auth()->user()?->isAdmin())
                        @foreach ($inscricoes as $inscricao)
                            @php
                                $aceiteModal = $inscricao->aceiteInscricao;
                            @endphp
                            @if ($aceiteModal)
                                @php
                                    $errosReabrirItem = $errors->getBag('reabrir-aceite-'.$aceiteModal->id);
                                    $errosCancelarItem = $errors->getBag('cancelar-aceite-'.$aceiteModal->id);
                                @endphp
                                <x-modal name="reabrir-aceite-{{ $aceiteModal->id }}" maxWidth="lg" :show="$errosReabrirItem->any()">
                                    <form method="POST" action="{{ route('secretaria.aceites.reabrir', $aceiteModal) }}" class="p-6 space-y-4">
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
                                                A reabertura apaga as decisões salvas, volta o aceite para pendente e envia novo e-mail com o link ao candidato. Informe o novo prazo.
                                            </p>
                                        </div>

                                        <div>
                                            <x-input-label for="novo_prazo_{{ $aceiteModal->id }}" value="Novo prazo" />
                                            <input id="novo_prazo_{{ $aceiteModal->id }}"
                                                   type="date"
                                                   name="novo_prazo"
                                                   required
                                                   min="{{ now()->toDateString() }}"
                                                   value="{{ $errosReabrirItem->any() ? old('novo_prazo') : '' }}"
                                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                                        </div>

                                        <div>
                                            <x-input-label for="motivo_reabertura_{{ $aceiteModal->id }}" value="Motivo (opcional)" />
                                            <input id="motivo_reabertura_{{ $aceiteModal->id }}"
                                                   type="text"
                                                   name="motivo"
                                                   maxlength="2000"
                                                   value="{{ $errosReabrirItem->any() ? old('motivo') : '' }}"
                                                   placeholder="Ex.: prorrogação solicitada pelo candidato"
                                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                                        </div>

                                        <div class="flex flex-wrap justify-end gap-3 pt-2">
                                            <x-secondary-button type="button"
                                                                x-on:click="$dispatch('close-modal', 'reabrir-aceite-{{ $aceiteModal->id }}')">
                                                Cancelar
                                            </x-secondary-button>
                                            <button type="submit"
                                                    class="inline-flex items-center rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-2">
                                                Confirmar reabertura
                                            </button>
                                        </div>
                                    </form>
                                </x-modal>

                                <x-modal name="cancelar-aceite-{{ $aceiteModal->id }}" maxWidth="lg" :show="$errosCancelarItem->any()">
                                    <form method="POST" action="{{ route('secretaria.aceites.cancelar', $aceiteModal) }}" class="p-6 space-y-4">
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
                                            <x-input-label for="motivo_cancelamento_{{ $aceiteModal->id }}" value="Motivo (opcional)" />
                                            <input id="motivo_cancelamento_{{ $aceiteModal->id }}"
                                                   type="text"
                                                   name="motivo"
                                                   maxlength="2000"
                                                   value="{{ $errosCancelarItem->any() ? old('motivo') : '' }}"
                                                   placeholder="Ex.: convite emitido indevidamente"
                                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                                        </div>

                                        <div class="flex flex-wrap justify-end gap-3 pt-2">
                                            <x-secondary-button type="button"
                                                                x-on:click="$dispatch('close-modal', 'cancelar-aceite-{{ $aceiteModal->id }}')">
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
                        @endforeach
                    @endif

                    <div>{{ $inscricoes->links() }}</div>
                </div>
            </div>

            @if ($resumoDisciplinas !== [])
                <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-4">
                        <h3 class="text-lg font-semibold">Resumo por disciplina</h3>
                        <x-data-table caption="Resumo por disciplina">
                            <thead>
                                <tr class="text-left text-gray-600 dark:text-gray-400">
                                    <th class="px-4 py-3 font-semibold">Disciplina</th>
                                    <th class="px-4 py-3 font-semibold">Aprovados</th>
                                    <th class="px-4 py-3 font-semibold">Aceitos</th>
                                    <th class="px-4 py-3 font-semibold">Recusados</th>
                                    <th class="px-4 py-3 font-semibold">Revogados</th>
                                    <th class="px-4 py-3 font-semibold">Pendentes</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($resumoDisciplinas as $item)
                                    <tr class="bg-white dark:bg-gray-900 shadow-sm ring-1 ring-gray-200 dark:ring-gray-700">
                                        <td class="px-4 py-3 rounded-l-lg">
                                            <p class="font-medium">{{ $item['codigo'] }}</p>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $item['nome'] }} — {{ $item['departamento'] }}</p>
                                        </td>
                                        <td class="px-4 py-3">{{ $item['aprovados'] }}</td>
                                        <td class="px-4 py-3">{{ $item['aceitos'] }}</td>
                                        <td class="px-4 py-3">{{ $item['recusados'] }}</td>
                                        <td class="px-4 py-3">{{ $item['revogados'] }}</td>
                                        <td class="px-4 py-3 rounded-r-lg">{{ $item['pendentes'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </x-data-table>
                    </div>
                </div>
            @endif

            @if ($pendenciasConvite !== [])
                <div id="pendencias-convite" class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-4">
                        <div class="rounded-md border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/30 p-4 text-sm text-amber-800 dark:text-amber-200">
                            Há {{ count($pendenciasConvite) }} inscrição(ões) com disciplina aprovada pela Secretaria aguardando avaliação do professor.
                            Elas ainda não podem ser notificadas.
                        </div>

                        <h3 class="text-lg font-semibold">Pendências para convite</h3>
                        <x-data-table caption="Pendências para convite">
                            <thead>
                                <tr class="text-left text-gray-600 dark:text-gray-400">
                                    <th class="px-4 py-3 font-semibold">Candidato</th>
                                    <th class="px-4 py-3 font-semibold">Período</th>
                                    <th class="px-4 py-3 font-semibold">Disciplinas aguardando professor</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($pendenciasConvite as $pendencia)
                                    @php
                                        $inscricaoPendente = $pendencia['inscricao'];
                                    @endphp
                                    <tr class="bg-white dark:bg-gray-900 shadow-sm ring-1 ring-gray-200 dark:ring-gray-700 align-top">
                                        <td class="px-4 py-3 rounded-l-lg">
                                            <a href="{{ route('inscricoes.show', $inscricaoPendente) }}" class="font-medium text-blue-700 dark:text-blue-400 hover:underline">
                                                {{ $inscricaoPendente->nome_completo }}
                                            </a>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $inscricaoPendente->email ?: 'sem e-mail' }}</p>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-700 dark:text-gray-300">
                                            {{ $inscricaoPendente->periodo?->nomeExibicao() ?? '—' }}
                                        </td>
                                        <td class="px-4 py-3 rounded-r-lg text-sm text-gray-700 dark:text-gray-300">
                                            <div class="flex flex-wrap gap-1">
                                                @foreach ($pendencia['disciplinas'] as $disciplinaPendente)
                                                    <span class="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
                                                        {{ $disciplinaPendente['slot'] }} · {{ $disciplinaPendente['codigo'] }} — {{ $disciplinaPendente['nome'] }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </x-data-table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
