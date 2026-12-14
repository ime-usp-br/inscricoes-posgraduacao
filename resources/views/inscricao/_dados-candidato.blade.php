@props([
    'inscricao',
    'downloadRoute' => 'inscricoes.download',
    'visualizarRoute' => 'inscricoes.arquivo.visualizar',
    'ocultarDocumentosIdentidade' => false,
])

@php
    $pdfsIdentidadeOcultos = [
        'pdf_cpf',
        'pdf_rg_rne_rnm',
        'pdf_passaporte',
        'pdf_visto_estudante_mercosul',
    ];

    $rotulos = [
        'tipo' => 'Tipo de cadastro (etapa 2)',
        'unidade' => 'Unidade USP',
        'pos_graduacao_externo' => 'Pós-graduação externa à USP',
        'nome_programa_externo' => 'Nome do programa externo',
        'formado_graduacao_usp' => 'Formado na graduação USP',
        'curso_usp_anterior' => 'Curso na USP anteriormente',
        'data_nascimento' => 'Data de nascimento',
        'genero' => 'Gênero',
        'nome_mae' => 'Nome da mãe',
        'cpf' => 'CPF',
        'rg_rne_rnm' => 'RG / RNE / RNM',
        'visto_estudante_mercosul' => 'Visto Estudante ou Mercosul (texto)',
        'orgao_expedidor' => 'Órgão expedidor',
        'estado_expedicao' => 'Estado de expedição',
        'data_expedicao' => 'Data de expedição',
        'pais_nascimento' => 'País de nascimento',
        'estado_nascimento' => 'Estado de nascimento',
        'municipio_provincia' => 'Município / Província',
        'nacionalidade' => 'Nacionalidade',
        'endereco_completo' => 'Endereço completo',
        'cep' => 'CEP',
        'telefone' => 'Telefone / Celular',
        'estrangeiro' => 'Estrangeiro',
    ];
    $pdfRotulos = [
        'pdf_comprovante_matricula' => 'Comprovante de matrícula',
        'pdf_historico_escolar' => 'Histórico escolar',
        'pdf_diploma_graduacao' => 'Diploma de graduação',
        'pdf_historico_graduacao' => 'Histórico da graduação',
        'pdf_rg_rne_rnm' => 'RG / RNM / RNE (PDF)',
        'pdf_cpf' => 'CPF (PDF)',
        'pdf_passaporte' => 'Passaporte',
        'pdf_visto_estudante_mercosul' => 'Visto Estudante ou Mercosul (PDF)',
    ];

    $dados = is_array($inscricao->dados_etapa_2) ? $inscricao->dados_etapa_2 : [];
    $chavesPrincipais = [
        'tipo',
        'unidade',
        'pos_graduacao_externo',
        'nome_programa_externo',
        'formado_graduacao_usp',
        'curso_usp_anterior',
    ];
    $chavesComplementares = [
        'data_nascimento',
        'genero',
        'nome_mae',
        'cpf',
        'rg_rne_rnm',
        'visto_estudante_mercosul',
        'orgao_expedidor',
        'estado_expedicao',
        'data_expedicao',
        'pais_nascimento',
        'estado_nascimento',
        'municipio_provincia',
        'nacionalidade',
        'endereco_completo',
        'cep',
        'telefone',
        'estrangeiro',
    ];
    $camposPrincipais = collect($dados)
        ->only($chavesPrincipais)
        ->reject(fn (mixed $valor, string $chave): bool => $chave === 'nome_programa_externo' && blank($valor));
    $camposComplementares = collect($dados)->only($chavesComplementares);
    $camposNaoMapeados = collect($dados)
        ->reject(fn (mixed $valor, string $chave): bool => str_starts_with($chave, 'pdf_'))
        ->except(array_merge($chavesPrincipais, $chavesComplementares));

    $formatarValor = static function (string $chave, mixed $valor): string {
        if ($chave === 'tipo') {
            return match ($valor) {
                'usp' => 'Aluno USP',
                'nao_usp' => 'Não aluno USP',
                default => is_scalar($valor) ? (string) $valor : '',
            };
        }

        if (in_array($chave, ['pos_graduacao_externo', 'formado_graduacao_usp', 'curso_usp_anterior', 'estrangeiro'], true)) {
            return match ($valor) {
                true, 1, '1', 'sim' => 'Sim',
                false, 0, '0', 'nao', null => 'Não',
                default => is_scalar($valor) ? (string) $valor : '',
            };
        }

        if (is_bool($valor)) {
            return $valor ? 'Sim' : 'Não';
        }

        if (is_scalar($valor)) {
            return (string) $valor;
        }

        $json = json_encode($valor, JSON_UNESCAPED_UNICODE);

        return $json === false ? '' : $json;
    };
@endphp

<div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
    <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-5">
        <div>
            <h3 class="text-lg font-semibold">Etapa 1 — Identificação</h3>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Dados principais do candidato.</p>
        </div>
        <dl aria-label="Identificação do candidato" class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                <dt class="font-medium text-gray-600 dark:text-gray-400">Nome completo</dt>
                <dd class="mt-1 font-medium break-words">{{ $inscricao->nome_completo }}</dd>
            </div>
            <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                <dt class="font-medium text-gray-600 dark:text-gray-400">E-mail</dt>
                <dd class="mt-1 font-medium break-words">{{ $inscricao->email }}</dd>
            </div>
            <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                <dt class="font-medium text-gray-600 dark:text-gray-400">Perfil do candidato</dt>
                <dd class="mt-1 font-medium">{{ $inscricao->perfilEfetivo()->label() }}</dd>
            </div>
            <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                <dt class="font-medium text-gray-600 dark:text-gray-400">Aluno USP</dt>
                <dd class="mt-1 font-medium">{{ $inscricao->aluno_usp ? 'Sim' : 'Não' }}</dd>
            </div>
            @if ($inscricao->perfilEfetivo()->usaNumeroUsp() && $inscricao->numero_usp)
                <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                    <dt class="font-medium text-gray-600 dark:text-gray-400">Número USP</dt>
                    <dd class="mt-1 font-medium">{{ $inscricao->numero_usp }}</dd>
                </div>
            @endif
        </dl>
    </div>
</div>

<div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
    <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-5">
        <div>
            <h3 class="text-lg font-semibold">Etapa 2 — Dados complementares</h3>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                Informações acadêmicas em destaque e dados secundários sob demanda.
            </p>
        </div>

        @if ($dados === [])
            <p class="text-sm text-gray-600 dark:text-gray-400">Nenhum dado complementar registrado.</p>
        @else
            @if ($camposPrincipais->isNotEmpty())
                <section aria-labelledby="dados-academicos-candidato">
                    <h4 id="dados-academicos-candidato" class="text-sm font-semibold uppercase tracking-wide text-gray-700 dark:text-gray-300">
                        Dados acadêmicos
                    </h4>
                    <dl class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                        @foreach ($camposPrincipais as $chave => $valor)
                            <div class="rounded-lg border border-gray-200 dark:border-gray-600 px-4 py-3">
                                <dt class="font-medium text-gray-600 dark:text-gray-400">{{ $rotulos[$chave] ?? str_replace('_', ' ', $chave) }}</dt>
                                <dd class="mt-1 break-words">{{ $formatarValor($chave, $valor) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endif

            @if ($camposComplementares->isNotEmpty() || $camposNaoMapeados->isNotEmpty())
                <details class="rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-900/40">
                    <summary class="cursor-pointer px-4 py-3 text-sm font-medium text-gray-700 dark:text-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500 rounded-lg">
                        Exibir dados pessoais, contato e endereço
                        <span class="ml-1 text-xs font-normal text-gray-500 dark:text-gray-400">
                            ({{ $camposComplementares->count() + $camposNaoMapeados->count() }} campo(s))
                        </span>
                    </summary>
                    <div class="border-t border-gray-200 dark:border-gray-600 px-4 py-4 space-y-5">
                        @if ($camposComplementares->isNotEmpty())
                            <dl class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4 text-sm">
                                @foreach ($camposComplementares as $chave => $valor)
                                    <div>
                                        <dt class="font-medium text-gray-600 dark:text-gray-400">{{ $rotulos[$chave] ?? str_replace('_', ' ', $chave) }}</dt>
                                        <dd class="mt-1 break-words">{{ $formatarValor($chave, $valor) }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif

                        @if ($camposNaoMapeados->isNotEmpty())
                            <section aria-labelledby="outros-dados-candidato">
                                <h4 id="outros-dados-candidato" class="text-sm font-semibold text-gray-700 dark:text-gray-300">Outros dados</h4>
                                <dl class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4 text-sm">
                                    @foreach ($camposNaoMapeados as $chave => $valor)
                                        <div>
                                            <dt class="font-medium text-gray-600 dark:text-gray-400">{{ ucfirst(str_replace('_', ' ', $chave)) }}</dt>
                                            <dd class="mt-1 break-words">{{ $formatarValor($chave, $valor) }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </section>
                        @endif
                    </div>
                </details>
            @endif

            @php
                $pdfsVisiveis = collect($dados)->filter(function ($valor, $chave) use ($ocultarDocumentosIdentidade, $pdfsIdentidadeOcultos) {
                    if (! str_starts_with($chave, 'pdf_') || ! is_string($valor) || $valor === '') {
                        return false;
                    }
                    if ($ocultarDocumentosIdentidade && in_array($chave, $pdfsIdentidadeOcultos, true)) {
                        return false;
                    }

                    return true;
                });
            @endphp
            @if ($pdfsVisiveis->isNotEmpty())
                <section class="pt-5 border-t border-gray-200 dark:border-gray-600" aria-labelledby="documentos-candidato">
                    <h4 id="documentos-candidato" class="text-sm font-semibold uppercase tracking-wide text-gray-700 dark:text-gray-300">
                        Documentos (PDF)
                    </h4>
                    <ul class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm">
                        @foreach ($pdfsVisiveis as $chave => $valor)
                            <li class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 dark:border-gray-600 px-4 py-3">
                                <span class="min-w-0 break-words">{{ $pdfRotulos[$chave] ?? $chave }}</span>
                                <x-pdf-acoes
                                    :visualizar="route($visualizarRoute, [$inscricao, $chave])"
                                    :baixar="route($downloadRoute, [$inscricao, $chave])"
                                    :titulo="$pdfRotulos[$chave] ?? $chave"
                                />
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endif
    </div>
</div>

@php
    $disciplinasSelecionadas = collect([
        [
            'rotulo' => 'Disciplina obrigatória',
            'slot' => 'obrigatoria',
            'disciplina' => $inscricao->disciplinaObrigatoria,
            'justificativa' => $inscricao->justificativa_disciplina_obrigatoria,
        ],
        [
            'rotulo' => 'Opcional 1',
            'slot' => 'opcional_1',
            'disciplina' => $inscricao->disciplinaOpcional1,
            'justificativa' => $inscricao->justificativa_disciplina_opcional_1,
        ],
        [
            'rotulo' => 'Opcional 2',
            'slot' => 'opcional_2',
            'disciplina' => $inscricao->disciplinaOpcional2,
            'justificativa' => $inscricao->justificativa_disciplina_opcional_2,
        ],
    ])->filter(fn (array $item): bool => $item['disciplina'] !== null)->values();
@endphp

<div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
    <div class="p-6 lg:p-8 text-gray-900 dark:text-gray-100 space-y-6">
        <div>
            <h3 class="text-lg font-semibold">Resumo da inscrição</h3>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                Período, andamento e disciplinas selecionadas.
            </p>
        </div>

        <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
            <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                <dt class="font-medium text-gray-600 dark:text-gray-400">Período</dt>
                <dd class="mt-1 font-semibold">
                    {{ $inscricao->periodo ? $inscricao->periodo->ano.'/'.$inscricao->periodo->semestre : '—' }}
                </dd>
            </div>
            <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                <dt class="font-medium text-gray-600 dark:text-gray-400">Concluída em</dt>
                <dd class="mt-1 font-semibold">{{ optional($inscricao->concluido_em)->format('d/m/Y H:i') ?? '—' }}</dd>
            </div>
            <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                <dt class="font-medium text-gray-600 dark:text-gray-400">Secretaria</dt>
                <dd class="mt-2">
                    <x-inscricao-resumo-etapa-badge :resumo="$inscricao->resumoAprovacaoSecretaria()" etapa="secretaria" />
                </dd>
            </div>
            <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                <dt class="font-medium text-gray-600 dark:text-gray-400">Professor</dt>
                <dd class="mt-2">
                    <x-inscricao-resumo-etapa-badge :resumo="$inscricao->resumoAprovacaoProfessor()" etapa="professor" />
                </dd>
            </div>
        </dl>

        @if ($inscricao->pix_valor !== null)
            <section class="rounded-lg border border-gray-200 dark:border-gray-600 p-4" aria-labelledby="pagamento-pix-inscricao">
                <h4 id="pagamento-pix-inscricao" class="text-sm font-semibold uppercase tracking-wide text-gray-700 dark:text-gray-300">
                    Pagamento Pix
                </h4>
                <dl class="mt-3 grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm">
                    <div>
                        <dt class="font-medium text-gray-600 dark:text-gray-400">Valor</dt>
                        <dd class="mt-1">
                            R$ {{ number_format((float) $inscricao->pix_valor, 2, ',', '.') }}
                            @if ($inscricao->pix_quantidade_disciplinas)
                                ({{ $inscricao->pix_quantidade_disciplinas }} disciplina(s))
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium text-gray-600 dark:text-gray-400">Status</dt>
                        <dd class="mt-1">{{ $inscricao->pix_status ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-gray-600 dark:text-gray-400">Pago em</dt>
                        <dd class="mt-1">{{ $inscricao->pix_pago_em?->format('d/m/Y H:i') ?? '—' }}</dd>
                    </div>
                </dl>
            </section>
        @endif

        <section class="pt-5 border-t border-gray-200 dark:border-gray-600" aria-labelledby="disciplinas-inscricao">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h4 id="disciplinas-inscricao" class="text-sm font-semibold uppercase tracking-wide text-gray-700 dark:text-gray-300">
                    Disciplinas selecionadas
                </h4>
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    {{ $disciplinasSelecionadas->count() }} disciplina(s)
                </span>
            </div>

            @if ($disciplinasSelecionadas->isEmpty())
                <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">Nenhuma disciplina selecionada.</p>
            @else
                <div class="mt-4 space-y-4">
                    @foreach ($disciplinasSelecionadas as $item)
                        @php
                            $disciplina = $item['disciplina'];
                            $slot = $item['slot'];
                            $statusPagamento = $inscricao->statusPagamentoNoSlot($slot)
                                ?? ($inscricao->requerPagamentoNoSlot($slot) ? \App\Enums\PagamentoDisciplinaStatus::Pendente : null);
                            $resumoPagamento = match ($statusPagamento) {
                                \App\Enums\PagamentoDisciplinaStatus::Pago => \App\Enums\ResumoPagamentoInscricao::Pago,
                                \App\Enums\PagamentoDisciplinaStatus::Isento => \App\Enums\ResumoPagamentoInscricao::Isento,
                                \App\Enums\PagamentoDisciplinaStatus::AguardandoIsencao => \App\Enums\ResumoPagamentoInscricao::AguardandoIsencao,
                                \App\Enums\PagamentoDisciplinaStatus::Pendente => \App\Enums\ResumoPagamentoInscricao::NaoPago,
                                default => \App\Enums\ResumoPagamentoInscricao::NaoAplicavel,
                            };
                            $avaliacoesDisciplina = [
                                ['rotulo' => 'Secretaria', 'aprovacao' => $inscricao->aprovacaoSecretariaParaSlot($slot)],
                                ['rotulo' => 'Professor', 'aprovacao' => $inscricao->aprovacaoProfessorParaSlot($slot)],
                            ];
                        @endphp

                        <article class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-600"
                                 data-slot="{{ $slot }}"
                                 aria-labelledby="disciplina-{{ $slot }}-{{ $inscricao->id }}">
                            <header class="border-b border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                                <span class="text-xs font-semibold uppercase tracking-wide text-blue-700 dark:text-blue-400">
                                    {{ $item['rotulo'] }}
                                </span>
                                <h5 id="disciplina-{{ $slot }}-{{ $inscricao->id }}" class="mt-1 font-semibold text-gray-900 dark:text-gray-100">
                                    {{ $disciplina->codigo_completo }} — {{ $disciplina->nome }}
                                </h5>
                            </header>

                            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 p-4">
                                <div class="lg:col-span-2 rounded-lg bg-gray-50 dark:bg-gray-900/40 px-4 py-3">
                                    <h6 class="text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-400">
                                        Justificativa do candidato
                                    </h6>
                                    <p class="mt-2 text-sm whitespace-pre-line break-words">{{ $item['justificativa'] ?: '—' }}</p>
                                </div>

                                <dl class="space-y-3 text-sm">
                                    <div class="flex items-center justify-between gap-3">
                                        <dt class="font-medium text-gray-600 dark:text-gray-400">Pagamento:</dt>
                                        <dd class="shrink-0">
                                            <x-inscricao-resumo-pagamento-badge
                                                :resumo="$resumoPagamento"
                                                data-pagamento-slot="{{ $slot }}"
                                            />
                                        </dd>
                                    </div>
                                    @foreach ($avaliacoesDisciplina as $avaliacao)
                                        @php $statusAprovacao = $avaliacao['aprovacao']?->value ?? 'pendente'; @endphp
                                        <div class="flex items-center justify-between gap-3">
                                            <dt class="font-medium text-gray-600 dark:text-gray-400">{{ $avaliacao['rotulo'] }}:</dt>
                                            <dd class="shrink-0">
                                                <span @class([
                                                    'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1',
                                                    'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300 ring-green-200 dark:ring-green-800' => $statusAprovacao === 'aprovado',
                                                    'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300 ring-red-200 dark:ring-red-800' => $statusAprovacao === 'reprovado',
                                                    'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200 ring-gray-200 dark:ring-gray-600' => $statusAprovacao === 'pendente',
                                                ])>
                                                    {{ $avaliacao['aprovacao']?->label() ?? 'Pendente' }}
                                                </span>
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</div>
