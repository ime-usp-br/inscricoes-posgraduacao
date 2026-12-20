**Plano de Implementação — Aceite de Disciplinas pelos Candidatos**

**Versão:** 0.6.0<br>
**Data:** 2026-12-20

> Revisão 0.6.0 atualiza o plano para o fluxo vigente: envio automático por `aceites:sincronizar-abertos` e após a última decisão do professor, reprocessamento administrativo somente Admin, reenvio em lote com cooldown e relatório XLSX com filtros e abas separadas. O antigo botão operacional de sincronização foi removido da tela da Secretaria.
>
> Revisão 0.5.1 remove a pré-seleção automática de disciplinas no formulário de aceite: nenhuma disciplina vem marcada por padrão, apenas as decisões já salvas permanecem marcadas.
>
> A revisão 0.5.0 adiciona o limite de no máximo 2 disciplinas aceitas por candidato, mesmo quando há 3 disciplinas aprovadas. O servidor rejeita qualquer tentativa de aceitar mais de 2.
>
> A revisão 0.4.0 separa as janelas de inscrição, análise (Secretaria e professores) e aceite no período. As datas são obrigatórias para novos períodos e períodos existentes ficam com as novas datas nulas até edição manual. O aceite funciona durante sua própria janela, independentemente das inscrições, e as notificações iniciais são enviadas a partir do início do período de aceite.
>
> As análises da Secretaria e dos professores possuem janelas próprias e podem se sobrepor. Cada perfil só pode aprovar ou reprovar inscrições durante sua respectiva janela, e períodos existentes recebem as mesmas datas da análise anterior em ambas as janelas. Períodos diferentes não podem ter análises simultâneas, inclusive entre a análise da Secretaria de um período e a análise dos professores de outro.

## 1. Contexto e problema

Hoje, depois que a Secretaria e o professor aprovam a inscrição, o candidato precisa confirmar em quais disciplinas aprovadas deseja se matricular. Esse aceite é feito por um formulário Google externo, o que gera retrabalho, falta de rastreabilidade e dificuldade para a Secretaria consolidar os resultados e cadastrar os alunos especiais no sistema USP.

O sistema já possui:

- Inscrição com até três disciplinas (obrigatória, opcional 1 e opcional 2).
- Aprovação por disciplina em duas etapas: Secretaria e professor.
- Links assinados para isenção e pagamento (`URL::temporarySignedRoute` + middleware `signed`).
- Notificações por e-mail com fila e log (`EmailLog`).
- Tela `/secretaria` com atalhos para períodos, disciplinas e inscrições.
- Relatório XLSX de inscrições aprovadas por Secretaria e professor.

A feature deve substituir o formulário Google por um fluxo dentro do sistema, mantendo o volume de e-mails baixo: **um e-mail inicial por inscrição** e, no máximo, **um lembrete no último dia do prazo**.

## 2. Objetivos

1. Criar um formulário público, acessível por link assinado, em que o candidato:
   - Veja o resumo de todas as disciplinas que escolheu.
   - Veja a resolução de cada uma (Secretaria e professor).
   - Marque quais disciplinas aprovadas deseja aceitar.
   - Possa alterar a resposta até o fim do prazo.
   - Veja novas disciplinas aprovadas depois do primeiro envio.
2. Notificar o candidato por **um único e-mail inicial** quando todas as disciplinas aprovadas pela Secretaria já tiverem resolução do professor e houver ao menos uma disciplina aprovada por ambos.
3. Manter a página de aceite **sempre em sincronia com o banco de dados** até o fim do prazo.
4. Enviar **um lembrete no último dia do prazo** para candidatos com resposta pendente, com novas disciplinas aprovadas ou com alterações relevantes no aceite.
5. Permitir que a Secretaria:
   - Veja todos os convites/aceites do período.
   - Veja um resumo geral dos resultados.
   - Acompanhe os envios automáticos e trate exceções; o Admin dispõe da ação **Reprocessar envios pendentes** para contingência/backfill.
   - Reenvie convites e trate exceções.
   - Exporte os aceites para cadastro dos alunos especiais no sistema USP.
6. Manter o fluxo idempotente e auditável, evitando e-mails duplicados.

## 3. Não objetivos

- Integração automática com o sistema USP de alunos especiais. O sistema continuará entregando um relatório XLSX para operação manual.
- Envio de um e-mail por disciplina.
- Alteração das regras de pagamento/isenção existentes.
- Criação de conta ou login para o candidato aceitar. O acesso será exclusivamente pelo link assinado.
- Envio de e-mails para inscrições que ainda não tenham análise do professor completa ou sem disciplina aprovada por ambos; a contingência operacional fica restrita ao reprocessamento administrativo.
- Congelamento das aprovações depois do convite. A página de aceite reflete o estado atual do banco.

## 4. Decisões de produto confirmadas

| Tema | Decisão |
| :--- | :--- |
| Janela de aceite | **Data de início e data final definidas no período**, com fim do dia no fuso `America/Sao_Paulo`, independente da data de envio do e-mail. |
| Notificação inicial | Enviada a partir da data de início do período de aceite; se a inscrição ficar elegível antes, o convite aguarda o início da janela. |
| Reabertura | Atualização da data final do período com reabertura em lote dos aceites expirados, além da reabertura individual de um aceite. A data final pode ser alterada diretamente na tela de aceites, por meio de um modal com confirmação explícita. |
| Limite de aceites | No máximo **2 disciplinas aceitas** por candidato. O limite é validado no servidor e também no formulário. |
| Checkboxes iniciais | **Nenhuma disciplina vem marcada por padrão**. O candidato marca individualmente as que deseja, até o limite de 2. |
| Recusar todas | É permitido desmarcar todas as disciplinas. **Não haverá botão único de “recusar todas”.** |
| Novas aprovações | Se uma disciplina for aprovada depois do primeiro envio, ela aparece na página destacada como “Nova”, mas não vem marcada automaticamente. O candidato pode marcá-la se ainda houver espaço no limite de 2 aceites. |
| Edição da resposta | A resposta pode ser alterada até o fim do prazo. Cada envio sobrescreve as decisões atuais. |
| Página em sincronia | A página sempre lê o estado atual da inscrição, aprovações e decisões. Não há snapshot imutável controlando o formulário. |
| Congelamento de análises | Não haverá congelamento. Novas aprovações ou reprovações aparecem na página; alterações em disciplinas já decididas são reconciliadas. |
| Lembrete final | Um e-mail no último dia do prazo para candidatos com pendências de aceite. |
| Envio automático | Sim, após a última decisão do professor que tornar a inscrição elegível, controlado por `ACEITE_ENVIO_AUTOMATICO`, além do comando agendado `aceites:sincronizar-abertos` no início da janela de aceite. |
| Reprocessamento administrativo | Ação **Reprocessar envios pendentes**, exclusiva de Admin, na tela de aceites, para contingência/backfill de convites e notificações não enviadas/falhas. |
| Feature flag | `ACEITE_HABILITADO=false` por padrão. |
| Relatório | Sim, com aceites confirmados e situação geral. |

## 5. Fluxos

### 5.1 Fluxo do candidato

1. Candidato é aprovado pela Secretaria e pelo professor.
2. Sistema identifica que a inscrição está completa para convite.
3. Sistema cria o registro de aceite e enfileira **um e-mail inicial** com link assinado.
4. Candidato abre o link e vê:
   - Nome, período e prazo.
   - Todas as disciplinas escolhidas.
   - Resultado da Secretaria, resultado do professor e resultado final.
   - Checkboxes para as disciplinas aprovadas por ambos.
   - Nenhuma disciplina marcada por padrão, no primeiro preenchimento.
5. Candidato desmarca individualmente o que não deseja e salva.
6. Sistema grava/atualiza as decisões e mostra a confirmação.
7. O candidato pode voltar ao link e alterar a resposta até o fim do prazo.
8. Se uma nova disciplina for aprovada depois de uma resposta salva:
   - Ela aparece na página e com selo “Nova”.
   - Ela aparece como “Nova” e só é marcada se o candidato escolher.
   - As demais decisões permanecem como estavam.
   - O candidato pode aceitar a nova disciplina, desmarcando outra se necessário, e salvar novamente.
9. No último dia do prazo, se houver pendência, o candidato recebe um lembrete com o mesmo link.
10. Após o prazo, o link expira e a resposta fica valendo como definitiva.

### 5.2 Fluxo da Secretaria

1. Acessa `/secretaria` e clica no novo card **Aceites de disciplinas**.
2. Seleciona o período (padrão: período ativo ou o mais recente com dados).
3. Vê os indicadores gerais:
   - Elegíveis para convite.
   - Notificados.
   - Respondidos.
   - Com resposta e pendências de novas disciplinas.
   - Aceitaram ao menos uma disciplina.
   - Sem nenhuma disciplina aceita (podem ter desmarcado todas).
   - Aguardando resposta.
   - Expirados.
   - Falhas de envio.
   - Sem e-mail.
   - Análise do professor incompleta.
4. Vê a lista de candidatos com situação, prazo, disciplinas aceitas e ações.
5. Acompanha o envio automático:
   - O comando agendado `aceites:sincronizar-abertos` cria convites e enfileira e-mails no início da janela de aceite; novas aprovações disparam o envio após a última decisão do professor.
   - A ação é idempotente: não duplica convites nem notificações já enviadas/agendadas.
   - A tela exibe a data/hora e a origem da última verificação de envios.
   - Em contingência, o Admin pode usar **Reprocessar envios pendentes** para criar convites faltantes e reprocessar notificações não enviadas/falhas.
6. Pode copiar o link assinado de um candidato sem e-mail, reenviar convites em lote (respeitando cooldown) ou reenviar um convite individual.
7. Exporta o relatório XLSX para cadastrar os alunos especiais no sistema USP.

### 5.3 Ciclo de estados do aceite

| Estado | Significado |
| :--- | :--- |
| `pendente` | Convite criado, sem nenhum envio de resposta pelo candidato. |
| `respondido` | Candidato já salvou ao menos uma resposta. Continua editável até o fim do prazo. |
| `expirado` | Prazo venceu sem nenhuma resposta. |
| `cancelado` | Convite cancelado pela administração para correção/reabertura. |

Estados da notificação inicial:

| Estado | Significado |
| :--- | :--- |
| `nao_enviada` | Convite criado, mas e-mail ainda não solicitado. |
| `agendada` | Job de envio enfileirado. |
| `enviada` | E-mail enviado com sucesso. |
| `falhou` | Envio falhou após as tentativas. |

O lembrete tem campos próprios de status e data, seguindo o mesmo padrão.

## 6. Modelo de domínio

### 6.1 Nova tabela `aceites_inscricoes`

Uma linha por inscrição, com o ciclo de vida do convite, da notificação e da resposta.

| Campo | Tipo | Observação |
| :--- | :--- | :--- |
| `id` | bigint PK | |
| `inscricao_id` | FK unique, cascade | Uma inscrição tem no máximo um aceite. |
| `periodo_id` | FK index, cascade | Denormalizado para filtros e relatórios. |
| `status` | string(20), default `pendente` | Enum `AceiteInscricaoStatus`. |
| `prazo_aceite_em` | timestamp nullable | Fim do prazo. |
| `notificacao_status` | string(20), default `nao_enviada` | Enum `AceiteNotificacaoStatus`. |
| `notificacao_agendada_em` | timestamp nullable | Último enfileiramento. |
| `notificacao_enviada_em` | timestamp nullable | Último envio com sucesso. |
| `notificacao_falhou_em` | timestamp nullable | Última falha. |
| `notificacao_erro` | text nullable | Mensagem resumida da última falha. |
| `notificacao_tentativas` | unsignedSmallInteger, default 0 | Contador de envios. |
| `lembrete_status` | string(20), default `nao_enviada` | Enum `AceiteNotificacaoStatus`. |
| `lembrete_agendado_em` | timestamp nullable | |
| `lembrete_enviado_em` | timestamp nullable | |
| `lembrete_falhou_em` | timestamp nullable | |
| `lembrete_erro` | text nullable | |
| `lembrete_tentativas` | unsignedSmallInteger, default 0 | |
| `respondido_em` | timestamp nullable | Data/hora do último envio de resposta. |
| `ip_origem` | string(45) nullable | Auditoria. |
| `user_agent` | string(255) nullable | Auditoria. |
| `cancelado_em` | timestamp nullable | Cancelamento administrativo. |
| `motivo_cancelamento` | text nullable | Justificativa. |
| `timestamps` | | |

Índices sugeridos:

- `(periodo_id, status)`.
- `notificacao_status`.
- `prazo_aceite_em`.
- `respondido_em`.

### 6.2 Nova tabela `aceite_disciplinas`

Uma linha por disciplina sobre a qual o candidato já tomou uma decisão.

| Campo | Tipo | Observação |
| :--- | :--- | :--- |
| `id` | bigint PK | |
| `aceite_inscricao_id` | FK cascade | |
| `slot` | string(20) | `obrigatoria`, `opcional_1`, `opcional_2`. |
| `disciplina_ofertada_id` | FK nullable, nullOnDelete | |
| `decisao` | string(20) | Enum `AceiteDisciplinaDecisao`: `aceita`, `recusada`, `revogada`. |
| `timestamps` | | |

Restrição: `unique(aceite_inscricao_id, slot)`.

Regras:

- Disciplinas aprovadas por ambos e ainda não decididas **não têm linha**. Isso permite identificar novas aprovações.
- Ao salvar, o sistema cria/atualiza uma linha para **todas as disciplinas atualmente ofertadas**, com `aceita` ou `recusada`, rejeitando a operação se houver mais de 2 `aceita` selecionadas.
- Quando uma disciplina deixa de ser ofertada (por exemplo, professor muda para reprovado), a linha existente é marcada como `revogada`.
- Se a disciplina voltar a ser ofertada antes do prazo, a linha `revogada` é tratada como “nova” e o candidato pode decidir novamente.
- Disciplinas reprovadas pela Secretaria ou pelo professor não entram na tabela; são exibidas apenas na página, com o respectivo resultado.

### 6.3 Enums

- `App\Enums\AceiteInscricaoStatus`: `Pendente`, `Respondido`, `Expirado`, `Cancelado`.
- `App\Enums\AceiteNotificacaoStatus`: `NaoEnviada`, `Agendada`, `Enviada`, `Falhou`.
- `App\Enums\AceiteDisciplinaDecisao`: `Aceita`, `Recusada`, `Revogada`.

Cada enum deve ter `label()` em português, seguindo o padrão dos enums existentes.

### 6.4 Modelos

#### `App\Models\AceiteInscricao`

- Tabela explícita: `aceites_inscricoes`.
- Traits: `HasFactory`, `Notifiable`, `Auditable` (mesmo padrão de `SolicitacaoIsencao`).
- Relações:
  - `inscricao(): BelongsTo`.
  - `periodo(): BelongsTo`.
  - `disciplinas(): HasMany<AceiteDisciplina>`.
- `routeNotificationForMail()` retorna o e-mail da inscrição.
- Métodos:
  - `podeResponder(): bool` — status `pendente` ou `respondido`, prazo não vencido e feature habilitada.
  - `estaExpirado(): bool`.
  - `aceitouAlguma(): bool`.
  - `quantidadeAceita(): int`.
  - `decisaoNoSlot(string $slot): ?AceiteDisciplinaDecisao`.
  - `disciplinasPendentesDeDecisao(): array` — disciplinas atualmente ofertadas sem linha de decisão ou com `revogada`.
  - `possuiAceiteRevogado(): bool` — decisões `revogada` que representam alteração relevante.
  - `possuiPendenciasDeAceite(): bool` — sem resposta, com disciplina nova/revogada ou com alteração relevante.
  - `precisaLembrete(): bool` — regra do lembrete do último dia.
  - `resumo(): array`.
  - Scopes: `doPeriodo`, `pendentes`, `respondidos`, `expirados`, `comPendenciasDeAceite`.

#### `App\Models\AceiteDisciplina`

- Tabela explícita: `aceite_disciplinas`.
- Relações: `aceiteInscricao()`, `disciplinaOfertada()`.
- Cast de `decisao` para o enum.

#### `App\Models\Inscricao` — novos métodos

- `aceiteInscricao(): HasOne`.
- `temResolucaoProfessorCompleta(): bool` — para cada slot com disciplina aprovada pela Secretaria, existe aprovação/reprovação do professor. Slots não aprovados pela Secretaria não exigem avaliação do professor.
- `disciplinasComResolucaoFinal(): array` — todos os slots com disciplina, com:
  - `slot`, `disciplina`, `aprovacao_secretaria`, `aprovacao_professor`, `resultado`.
  - `resultado` possível: `aprovada`, `reprovada_secretaria`, `reprovada_professor`, `em_analise`.
- `disciplinasElegiveisParaAceite(): array` — apenas `resultado === aprovada`.
- `podeReceberConviteAceite(): bool` — etapa concluída, resolução do professor completa e ao menos uma disciplina aprovada por ambos.
- Scope `elegivelParaConviteAceite` — espelha `podeReceberConviteAceite()` em SQL, para a sincronização em lote.

Não haverá método de congelamento. As aprovações continuam permitidas após o convite.

## 7. Backend

### 7.1 Configuração

Criar `config/aceite.php`:

```php
return [
    'habilitado' => (bool) env('ACEITE_HABILITADO', false),
    'envio_automatico' => (bool) env('ACEITE_ENVIO_AUTOMATICO', true),
    'reenvio_cooldown_horas' => (int) env('ACEITE_REENVIO_COOLDOWN_HORAS', 24),
];
```

Adicionar as variáveis ao `.env.example`.

A flag `habilitado` deve:

- Fazer as rotas públicas responderem `404` quando desligada.
- Esconder o card da Secretaria e bloquear a tela/ações.
- Impedir o envio automático.

### 7.2 Rotas públicas

```php
Route::get('/inscricao/{inscricao}/aceite', [InscricaoAceiteController::class, 'show'])
    ->middleware('signed')
    ->name('inscricao.aceite.show');

Route::post('/inscricao/{inscricao}/aceite', [InscricaoAceiteController::class, 'store'])
    ->middleware('signed')
    ->name('inscricao.aceite.store');
```

- O link é gerado com `URL::temporarySignedRoute('inscricao.aceite.show', $aceite->prazo_aceite_em, ['inscricao' => $inscricao->id])`.
- O `POST` usa a mesma URL assinada no `action` do formulário, preservando a assinatura.
- Não exigir login.
- Adicionar tratamento amigável para `InvalidSignatureException` quando o caminho for de aceite, renderizando `inscricao.aceite.link-expirado` com status 403.
- A página é sempre renderizada a partir do estado atual do banco. Não há snapshot.

### 7.3 Rotas da Secretaria

Dentro do grupo `auth`, `verified`, `role.any:Admin,Secretario`:

```php
Route::get('/secretaria/aceites', [SecretariaAceiteController::class, 'index'])
    ->name('secretaria.aceites.index');

Route::post('/secretaria/aceites/reprocessar-envios', [SecretariaAceiteController::class, 'reprocessar'])
    ->middleware('admin')
    ->name('secretaria.aceites.reprocessar');

Route::get('/secretaria/aceites/relatorio', [SecretariaAceiteController::class, 'relatorio'])
    ->name('secretaria.aceites.relatorio');

Route::post('/secretaria/aceites/{aceite}/reenviar', [SecretariaAceiteController::class, 'reenviar'])
    ->name('secretaria.aceites.reenviar');

Route::post('/secretaria/aceites/{aceite}/reabrir', [SecretariaAceiteController::class, 'reabrir'])
    ->middleware('admin')
    ->name('secretaria.aceites.reabrir');

Route::post('/secretaria/aceites/{aceite}/cancelar', [SecretariaAceiteController::class, 'cancelar'])
    ->middleware('admin')
    ->name('secretaria.aceites.cancelar');
```

Definir `relatorio` antes de qualquer rota com `{aceite}` para evitar conflito de binding.

### 7.4 Controllers e Form Requests

#### `InscricaoAceiteController`

- `show(Inscricao $inscricao)`:
  - Valida flag.
  - Carrega `aceiteInscricao`, `periodo`, disciplinas.
  - Se não existir aceite ou notificação não tiver sido solicitada: 404.
  - Se status `expirado` ou prazo vencido: exibe tela de prazo encerrado.
  - Se `pendente` ou `respondido` e prazo válido: exibe o formulário com os dados atuais.
  - Passa ao formulário a URL assinada de `store`, com a mesma expiração.
  - Calcula as disciplinas ofertadas em tempo real e as decisões já salvas.
- `store(ResponderAceiteRequest $request, Inscricao $inscricao)`:
  - Valida flag.
  - Chama `AceiteInscricaoService::responder(...)`.
  - Em sucesso, redireciona de volta ao `show` com mensagem de confirmação.
  - Em erro de prazo/estado, redireciona com erro amigável.
  - Registra IP e user agent.

#### `ResponderAceiteRequest`

- `aceites`: array opcional; cada item em `Inscricao::SLOTS_DISCIPLINA`.
- Não haverá campo `recusar_todas`.
- `termo`: `accepted` se houver declaração de ciência.
- Regras:
  - `aceites` pode ser vazio; isso significa que o candidato não deseja nenhuma disciplina.
  - Se houver itens, todos devem estar entre os slots atualmente ofertados.
- Mensagens em português, no padrão atual do projeto.

#### `SecretariaAceiteController`

- `index(Request $request)`:
  - Resolve período padrão (ativo ou o mais recente com dados).
  - Aplica filtros: `periodo_id`, `q`, `status`, `disciplina_id`.
  - Carrega inscrições elegíveis e/ou com aceite.
  - Calcula indicadores e resumo por disciplina.
  - Passa para a view.
- `reprocessar(Request $request, AceiteInscricaoService $service)`:
  - Somente Admin; ação administrativa de contingência.
  - Valida `periodo_id`.
  - Executa a sincronização de convites faltantes e notificações não enviadas/falhas.
  - Retorna com resumo: criados, enfileirados, já notificados, respondidos, sem e-mail, análise incompleta, falhas.
  - Registra data/hora, origem e resultado da última verificação de envios (cache por período).
- `relatorio(Request $request)`:
  - Gera XLSX com os aceites do período/filtros.
- `reenviar(AceiteInscricao $aceite, AceiteInscricaoService $service)`:
  - Verifica cooldown.
  - Reenfileira o e-mail inicial.
- `reabrir(AceiteInscricao $aceite, ReabrirAceiteRequest $request, AceiteInscricaoService $service)`:
  - Somente Admin.
  - Exige novo prazo e motivo.
  - Limpa as decisões, volta status para `pendente` e registra auditoria.
  - Usado somente em casos excepcionais, já que o fluxo normal é editável até o prazo.
- `cancelar(AceiteInscricao $aceite, ...)`:
  - Somente Admin.
  - Marca `cancelado` e registra motivo.

### 7.5 Service `AceiteInscricaoService`

Responsável por toda a regra de negócio, mantendo os controllers finos.

#### `criarConvite(Inscricao $inscricao): AceiteInscricao`

1. Recarrega a inscrição com período e disciplinas.
2. Valida `podeReceberConviteAceite()`; se não, lança exceção de domínio.
3. Exige as datas de início e fim do período de aceite definidas no período.
4. Valida e-mail; se ausente, cria o registro com `notificacao_status = nao_enviada`, para a Secretaria poder copiar o link.
5. Em transação:
   - Cria ou atualiza o `AceiteInscricao` pendente.
   - Define `prazo_aceite_em` a partir da data final de aceite do período (`periodos.data_fim_aceite`).
   - Grava `periodo_id`.
6. Agenda o job de envio somente quando a janela de aceite já tiver começado; antes disso o convite permanece com `notificacao_status = nao_enviada`.
7. Retorna o aceite.

O e-mail inicial é montado a partir dos dados atuais no momento do envio. Não há snapshot persistido.

#### `sincronizar(Periodo $periodo, bool $dryRun = false, bool $reenviar = false): array`

1. Consulta inscrições do período com `elegivelParaConviteAceite()`.
2. Processa em `chunkById`.
3. Para cada inscrição:
   - Se não tem aceite: cria e agenda.
   - Se tem aceite `expirado`/`cancelado`: ignora, salvo reenvio explícito.
   - Se tem aceite `pendente` e notificação `enviada`: ignora, salvo `reenviar`.
   - Se tem aceite `respondido`: não reenvia o e-mail inicial; a página já está atualizada. O lembrete final cobre novas aprovações.
   - Se tem aceite `pendente` e notificação `falhou`: reagenda.
   - Se não tem e-mail: cria registro, não agenda, contabiliza.
   - Se já existe job agendado: não duplica.
4. Em `dryRun`, apenas calcula e retorna as contagens, sem persistir nem enfileirar.
5. Retorna contadores para o flash/CLI.
6. Registra a última sincronização do período.

A sincronização é automática pelo comando agendado `aceites:sincronizar-abertos` e pelo envio após a última decisão do professor; a ação administrativa **Reprocessar envios pendentes** fica disponível apenas para Admin como contingência/backfill. Inscrições com análise incompleta são contabilizadas e não notificadas.

#### `responder(AceiteInscricao $aceite, array $slots, ?string $ip, ?string $userAgent): AceiteInscricao`

1. Em transação com `lockForUpdate`.
2. Valida status `pendente` ou `respondido` e prazo.
3. Carrega as disciplinas **atualmente ofertadas** (aprovadas por Secretaria e professor).
4. Valida que todos os slots selecionados estão entre as disciplinas ofertadas.
5. Para cada disciplina ofertada:
   - Se o slot está em `$slots`, grava `aceita`.
   - Caso contrário, grava `recusada`.
6. Atualiza o aceite para `respondido`, grava `respondido_em`, IP e user agent.
7. Retorna o aceite atualizado.

Não há validação contra snapshot. A fonte de verdade é o estado atual da inscrição. A operação é um upsert por slot, permitindo alterações sucessivas até o prazo.

#### `sincronizarDecisoesComAprovacoes(Inscricao $inscricao): void`

Chamado após qualquer alteração de aprovação de Secretaria ou professor, inclusive em bloco:

1. Para cada `AceiteDisciplina` existente cujo slot não está mais ofertado, marca `decisao = revogada`.
2. Se uma disciplina voltar a ser ofertada, a linha `revogada` é preservada e será tratada como nova no próximo acesso.
3. Se a inscrição se tornar elegível e ainda não houver aceite, dispara o convite automático.
4. Se já houver aceite, não envia novo e-mail inicial; a página reflete a mudança e o lembrete final cobre a pendência.

#### `reabrir(...)`

1. Somente Admin (validado no controller/policy).
2. Em transação:
   - Remove as decisões anteriores.
   - Define novo prazo individual do aceite.
   - Volta status para `pendente`, limpa `respondido_em` e os dados de notificação.
   - Mantém o histórico de auditoria.
3. Enfileira automaticamente um novo convite com o novo link e prazo para o candidato.
4. Não altera a data final do período; serve para exceções individuais.

#### `reabrirEmLote(...)`

1. Disponível para Admin e Secretário.
2. Atualiza `periodos.data_fim_aceite` para a nova data final.
3. Atualiza `prazo_aceite_em` dos aceites não cancelados do período.
4. Se a nova data estiver no futuro, reabre os aceites `expirado` como `pendente`, limpando decisões anteriores e permitindo nova resposta.
5. Preserva respostas de aceites `respondido` e mantém aceites `cancelado` como estão.
6. Reinicia os dados de lembrete para que o lembrete final ocorra na nova data.
7. Enfileira automaticamente um novo convite para os aceites expirados efetivamente reabertos.

#### `reenviar(...)`

- Permitido somente para `pendente`.
- Não altera o prazo de aceite; para reabrir um convite expirado, use a reabertura individual ou em lote.
- Aplica cooldown de `ACEITE_REENVIO_COOLDOWN_HORAS`, salvo `force` administrativo.
- Gera a URL assinada no momento do envio.
- Incrementa tentativas e atualiza status da notificação.

#### `reenviarEmLote(...)`

- Reenvia os convites pendentes do período em lote.
- Respeita o cooldown de reenvio, ignorando convites recentes, não pendentes ou sem e-mail.
- Retorna contadores de avaliados, reenviados, ignorados, sem e-mail e falhas.

#### `enviarLembretes(Periodo $periodo, bool $dryRun = false): array`

1. Busca aceites do período com `prazo_aceite_em` no dia atual (fuso de Brasília), status diferente de `cancelado`/`expirado`, `lembrete_enviado_em` nulo e `precisaLembrete() == true`.
2. Ignora quem recebeu o e-mail inicial no mesmo dia, para não enviar dois e-mails seguidos.
3. Para cada aceite:
   - Agenda `EnviarLembreteAceiteJob`.
   - Atualiza `lembrete_status = agendada`.
4. Em `dryRun`, apenas lista.
5. Retorna contadores.

`precisaLembrete()` deve ser verdadeiro quando:

- Não há resposta salva (`status = pendente`), ou
- Existe disciplina atualmente ofertada sem decisão salva, ou
- Existe decisão `revogada` (disciplina removida ou reofertada), ou
- Houve mudança relevante no conjunto de disciplinas aceitas desde o último envio.

Se o candidato já respondeu, não há novas disciplinas e nenhuma decisão foi revogada, **não enviar lembrete**.

### 7.6 Notificações e jobs

#### `App\Notifications\ConviteAceiteDisciplinasNotification`

- Implementa `ShouldQueue`, usa `Queueable` e `WithEmailLogging`.
- Recebe `AceiteInscricao`.
- Assunto: “Aceite das disciplinas aprovadas — {período}”.
- Corpo:
  - Saudação com o nome do candidato.
  - Explica que ele foi aprovado e que deve escolher as disciplinas que deseja cursar.
  - Lista resumida das disciplinas e resultados no momento do envio.
  - Link assinado com ação “Escolher disciplinas”.
  - Prazo final.
  - Aviso de que o resumo no link é atualizado automaticamente.
  - Aviso de que o link é pessoal e intransferível.
- Não enviar anexos.

#### `App\Notifications\LembreteAceiteDisciplinasNotification`

- Mesmo padrão da notificação inicial.
- Assunto: “Último dia para confirmar seu aceite — {período}”.
- Corpo:
  - Informa que o prazo termina hoje.
  - Lista as disciplinas que ainda precisam de confirmação (novas ou revogadas), se houver.
  - Se o candidato nunca respondeu, reforça que ele deve escolher as disciplinas.
  - Link assinado.
- Não enviar anexos.

#### `App\Jobs\EnviarConviteAceiteJob`

- Implementa `ShouldQueue`, `ShouldBeUnique` (chave: `aceite->id`).
- `$tries = 3`, com backoff progressivo.
- `handle()`:
  - Recarrega o aceite.
  - Se status não for `pendente` ou notificação não estiver `agendada`, retorna.
  - Envia com `Notification::sendNow($aceite, new ConviteAceiteDisciplinasNotification($aceite))`.
  - Atualiza `notificacao_status = enviada`, `notificacao_enviada_em`, limpa erro, incrementa tentativas.
- `failed(Throwable $e)`:
  - Atualiza `notificacao_status = falhou`, `notificacao_falhou_em`, `notificacao_erro`.
  - Registra log.
- Usar `afterCommit()` ao despachar.

#### `App\Jobs\EnviarLembreteAceiteJob`

- Mesmo padrão, com `ShouldBeUnique` por `aceite->id` (ou chave própria para não conflitar com o job inicial).
- Atualiza os campos `lembrete_*`.
- Não envia se o aceite já estiver `cancelado`/`expirado` ou se o prazo não for mais hoje.

### 7.7 Comandos e agendamento

Criar `SincronizarAceitesCommand`:

```bash
php artisan aceites:sincronizar --periodo=123 --dry-run
php artisan aceites:sincronizar --periodo=123 --reenviar
```

- Sem `--periodo`, usa o período ativo ou o mais recente com dados.
- Reaproveita `AceiteInscricaoService::sincronizar()`.
- Exibe contadores no terminal.
- Serve para operação, backfill/reprocessamento administrativo e validação via `--dry-run`.

Criar `ExpirarAceitesCommand`:

```bash
php artisan aceites:expirar
```

- Marca como `expirado` os aceites `pendentes` com `prazo_aceite_em < now()`; o prazo efetivo de cada aceite é copiado da data final de aceite do período, podendo ser alterado individualmente por reabertura.
- O comando `aceites:sincronizar-abertos` percorre os períodos com aceite aberto e enfileira os convites pendentes no início da janela de aceite.
- Agendar diariamente em `routes/console.php`, por exemplo `Schedule::command('aceites:expirar')->dailyAt('00:10')->timezone('America/Sao_Paulo');`.
- O controller também verifica o prazo em tempo real.

Criar `EnviarLembretesAceiteCommand`:

```bash
php artisan aceites:enviar-lembretes --periodo=123 --dry-run
```

- Reaproveita `AceiteInscricaoService::enviarLembretes()`.
- Agendar diariamente, por exemplo `Schedule::command('aceites:enviar-lembretes')->dailyAt('08:00')->timezone('America/Sao_Paulo');`.
- Envia no máximo um lembrete por aceite.
- Não envia para quem já confirmou tudo, nem para quem recebeu o e-mail inicial no mesmo dia.

### 7.8 Reconcilição com novas aprovações

Como não há congelamento, o sistema precisa manter a página e as decisões coerentes:

1. Após aprovar/reprovar pela Secretaria ou pelo professor, chamar `AceiteInscricaoService::sincronizarDecisoesComAprovacoes($inscricao)`.
2. Aplicar também no fluxo de aprovação em bloco da Secretaria.
3. A página de aceite sempre recalcula as disciplinas ofertadas e cruza com as decisões salvas.
4. Se uma disciplina for removida, a decisão fica `revogada` e deixa de contar no relatório.
5. Se uma disciplina for reofertada, a decisão `revogada` é tratada como nova e o candidato pode decidir novamente.
6. Não enviar e-mail inicial adicional para quem já foi convidado. O lembrete final cobre a novidade.

## 8. Frontend

### 8.1 Card em `/secretaria`

Alterar `resources/views/secretaria/index.blade.php`:

- Grid responsivo: `grid-cols-1 md:grid-cols-2 xl:grid-cols-4`.
- Novo card “Aceites de disciplinas”, com descrição:
  - “Acompanhe as confirmações dos candidatos e gere o relatório de aceites.”
- Botões:
  - “Ver aceites” → `secretaria.aceites.index`.
  - “Gerar relatório” → `secretaria.aceites.relatorio` (exporta o XLSX).
- O card só aparece se `config('aceite.habilitado')` for verdadeiro.

### 8.2 Tela `resources/views/secretaria/aceites/index.blade.php`

Estrutura:

1. Cabeçalho com título, link de volta para `/secretaria` e botão de exportação.
2. Filtros:
   - Período (com opção “Todos”).
   - Busca por nome/e-mail.
   - Situação do aceite (`nao_notificado`, `pendente`, `respondido`, `respondido_com_pendencias`, `expirado`, `cancelado`). O filtro `respondido_com_pendencias` considera respostas com decisão revogada ou disciplina aprovada sem decisão salva (scope `AceiteInscricao::comPendenciasDeAceite()`).
   - Situação da notificação (`nao_enviada`, `agendada`, `enviada`, `falhou`).
   - Disciplina.
3. Cards de resumo:
   - Elegíveis.
   - Notificados.
   - Respondidos.
   - Com pendências de novas disciplinas.
   - Aceitaram ao menos uma.
   - Sem nenhuma aceita.
   - Aguardando.
   - Expirados.
   - Falhas de envio.
   - Sem e-mail.
4. Ações e organização da tela:
   - “Exportar aceites (XLSX)” e “Exportar situação geral (XLSX)” no cabeçalho, enviando `aba=aceites` e `aba=situacao` respectivamente.
   - Cartão do período de aceite com “Alterar data final” e data/hora da última verificação de envios.
   - Cartão de convites pendentes com “Reenviar convites pendentes”, quantidade de pendentes, cooldown e tempo restante/próximo reenvio quando ativo.
   - Bloco administrativo separado, somente Admin, com “Reprocessar envios pendentes” para contingência/backfill.
5. Tabela principal:
   - Candidato (link para `inscricoes.show`).
   - E-mail.
   - Período.
   - Notificação (status + data).
   - Lembrete (status + data).
   - Prazo.
   - Situação do aceite.
   - Disciplinas aceitas (badges com código).
   - Pendências (badge “Nova disciplina” quando houver).
   - Ações agrupadas em menu dropdown: abrir aceite, copiar link, reenviar e-mail, reabrir (Admin, em modal) e cancelar (Admin, em modal).
6. Bloco “Pendências para convite”:
   - Inscrições com disciplinas aprovadas pela Secretaria aguardando resolução do professor, listadas em tabela com candidato, período, link para a inscrição e disciplinas (slot, código e nome).
   - Explica por que ainda não foram notificadas.
   - O filtro de situação da notificação (`nao_enviada`, `agendada`, `enviada`, `falhou`) é aplicado à listagem e também ao relatório XLSX.
7. Bloco “Resumo por disciplina”:
   - Disciplina, departamento, aprovados (Secretaria + professor), aceitos, recusados, revogados.
   - Ajuda a Secretaria a dimensionar turmas.

Paginação de 25 ou 50 registros, com `withQueryString()`.

### 8.3 Reprocessamento administrativo de envios

A tela da Secretaria não possui mais botão operacional de sincronização. O envio inicial ocorre automaticamente pelo comando agendado `aceites:sincronizar-abertos` no início da janela de aceite e pela notificação após a última decisão do professor.

Para contingência/backfill, o bloco administrativo separado, visível somente para Admin, oferece **Reprocessar envios pendentes**, com confirmação explícita. A ação:

- Cria convites faltantes para inscrições elegíveis do período selecionado.
- Enfileira notificações iniciais ainda não enviadas ou com falha.
- É idempotente: não duplica convites nem e-mails já enviados/agendados.
- Exibe, após a execução, o resumo com contadores e atualiza a data/hora, origem e resultado da última verificação de envios na tela.

### 8.4 Formulário público de aceite

Arquivo: `resources/views/inscricao/aceite/form.blade.php`.

Elementos:

- Cabeçalho com nome do candidato, período e prazo.
- Aviso: “Você foi aprovado nas disciplinas abaixo. Marque as que deseja cursar.”
- Tabela/lista com todas as disciplinas da inscrição:
  - Slot (Obrigatória, Opcional 1, Opcional 2).
  - Código e nome.
  - Departamento.
  - Professor.
  - Resultado da Secretaria.
  - Resultado do professor.
  - Resultado final.
  - Checkbox habilitado somente quando o resultado final for `aprovada`.
- Estado inicial:
  - No primeiro acesso, nenhuma disciplina vem marcada.
  - Em acessos posteriores, as decisões salvas são respeitadas (`aceita` marcada, `recusada` desmarcada), até o limite de 2 aceites.
  - Disciplinas novas ou `revogadas` aparecem com selo “Nova” e texto “Aprovada recentemente”, sem marcação automática.
  - O formulário impede marcar mais de 2 disciplinas e o servidor também rejeita mais de 2 aceites.
- Não haverá botão “Aceitar todas” nem “Recusar todas”.
- O candidato pode desmarcar todas as disciplinas e salvar; o sistema registra que nenhuma foi aceita.
- Botão “Salvar aceite”.
- Link de contato com a Secretaria em caso de dúvidas.

Regras de UX:

- Disciplinas reprovadas aparecem desabilitadas e com texto explicativo.
- Em mobile, a tabela deve virar cards ou ter rolagem horizontal.
- Não usar `disabled` em checkboxes que precisam ser enviados; usar `readonly`/visual e validação no servidor.
- Após salvar, exibir banner: “Aceite salvo. Você pode alterar sua resposta até {prazo}.”
- Se houver novas disciplinas, exibir alerta: “Há novas disciplinas aprovadas. Confirme se deseja cursá-las.”

### 8.5 Página de confirmação e link expirado

- `resources/views/inscricao/aceite/respondido.blade.php`:
  - Confirmação com data/hora do último salvamento.
  - Lista das disciplinas aceitas e recusadas.
  - Texto: “Sua resposta foi registrada. Você pode alterar até {prazo}.”
  - Se houver novas disciplinas, mostra o alerta e permite salvar novamente.
  - Após o prazo, o link expira; a Secretaria vê a resposta final.
- `resources/views/inscricao/aceite/link-expirado.blade.php`:
  - Mensagem de prazo encerrado.
  - Instrução para contatar a Secretaria.
  - Não exibir dados pessoais.

### 8.6 Seção na tela de inscrição da Secretaria

Adicionar `resources/views/inscricao/_aceite-secretaria.blade.php` e incluí-lo em `inscricao/admin/show.blade.php`, depois da seção de professor.

Conteúdo:

- Status do convite e da notificação.
- Status do lembrete.
- Datas de envio, prazo e última resposta.
- Lista de disciplinas com decisão atual (aceita/recusada/revogada/nova).
- Ações agrupadas em menu dropdown no cabeçalho do card:
  - Abrir aceite.
  - Copiar link assinado.
  - Reenviar e-mail (quando pendente).
  - Reabrir aceite (Admin, em modal).
  - Cancelar convite (Admin, em modal).

A seção também deve indicar quando a página do candidato tem novas disciplinas pendentes de confirmação.

## 9. Relatório para cadastro de alunos especiais

Criar um novo export em `SecretariaAceiteController::relatorio()`, usando `PhpSpreadsheet` como o relatório existente.

### 9.1 Escopo

- Filtros da tela de aceites: período, busca por nome/e-mail, situação do convite e, opcionalmente, disciplina.
- Aba “Aceites”: um registro por inscrição/aluno com convite, com resumo das disciplinas com decisão atual `aceita` e ainda ofertadas.
- Aba “Situação geral”: todas as inscrições concluídas no período/escopo, incluindo convites pendentes, respondidos, expirados, sem e-mail, falhas e inscrições sem convite (`Sem disciplina aprovada`, `Em análise`, `Aguardando análise do professor` ou `Convite não criado`).
- A aba “Aceites” mantém uma linha por inscrição/aluno; as disciplinas aceitas são consolidadas em uma única coluna de resumo.
- O formulário de exportação no cabeçalho da tela propaga os filtros ativos para o relatório.
- O endpoint aceita `aba=aceites` ou `aba=situacao` para exportar apenas uma das abas; sem o parâmetro, exporta as duas para compatibilidade.

### 9.2 Colunas sugeridas — aba “Aceites”

- ID da inscrição.
- Período.
- Nome completo.
- E-mail.
- Aluno USP (Sim/Não).
- Número USP.
- CPF.
- RG/RNE/RNM.
- Passaporte.
- Telefone.
- Unidade USP.
- Tipo de cadastro (rótulo do perfil efetivo).
- Disciplinas aceitas (resumo com código + nome e slot, separadas por `; `).
- Data/hora da última resposta.
- Status do aceite.
- Observação (motivo de cancelamento/reabertura registrado no convite, quando houver).

Reaproveitar a lógica de extração de `dados_etapa_2` já usada em `InscricaoAdminController::relatorio()`. Para evitar duplicação, extrair um presenter/service de dados do candidato ou, em uma primeira versão, reutilizar os mesmos helpers por meio de um trait/service pequeno.

### 9.3 Colunas sugeridas — aba “Situação geral”

- ID da inscrição.
- Nome.
- E-mail.
- Período.
- Status do aceite.
- Status da notificação inicial.
- Data de envio.
- Status do lembrete.
- Prazo.
- Última resposta.
- Disciplinas aprovadas (código e resultado).
- Disciplinas aceitas.
- Disciplinas recusadas.
- Disciplinas revogadas.
- Pendência de análise do professor (código, nome e slot das disciplinas aprovadas pela Secretaria sem decisão do professor).

### 9.4 Nome do arquivo

`relatorio-aceites-{periodo}-{Y-m-d-His}.xlsx`.

## 10. Estratégia de e-mail, idempotência e quotas

1. **Um e-mail inicial por inscrição**, nunca por disciplina.
2. **No máximo um lembrete por inscrição**, no último dia do prazo. Total máximo: 2 e-mails por inscrição.
3. O e-mail inicial só é enfileirado quando o resumo está completo e há ao menos uma disciplina aprovada por ambos.
4. A sincronização é idempotente:
   - `inscricao_id` é `unique`.
   - O service verifica o estado da notificação antes de enfileirar.
   - O job é `ShouldBeUnique` por `aceite->id`.
5. O reprocessamento administrativo exibe confirmação antes de executar e retorna o resumo dos contadores; a sincronização automática registra data/hora, origem e resultado da última verificação por período.
6. O envio é assíncrono, via fila, com 3 tentativas e backoff.
7. Falhas ficam visíveis na tela e podem ser reenviadas.
8. Não há e-mail de confirmação após cada salvamento; a confirmação é exibida na própria página.
9. Reenvios têm cooldown configurável para evitar cliques acidentais.
10. Candidatos sem e-mail são contabilizados separadamente; a Secretaria pode copiar o link assinado manualmente.
11. O lembrete final não é enviado para quem já confirmou tudo, nem para quem recebeu o e-mail inicial no mesmo dia.

## 11. Casos limite e regras de negócio

| Caso | Comportamento proposto |
| :--- | :--- |
| Inscrição sem e-mail | Cria o convite, não enfileira e mostra “sem e-mail” com opção de copiar link. |
| E-mail duplicado em mais de uma inscrição | Na sincronização, ignorar inscrições antigas marcadas como duplicata e exibir alerta; permitir envio manual. |
| Análise do professor incompleta | Não cria convite; aparece em “Pendências para convite”. |
| Todas as disciplinas reprovadas | Não cria convite; aparece na situação geral como “sem disciplina aprovada”. |
| Candidato desmarca todas | Salva `respondido` sem nenhuma disciplina aceita; a Secretaria vê “nenhuma aceita”. |
| Candidato altera a resposta | Permitido até o prazo; o sistema atualiza as decisões e `respondido_em`. |
| Nova disciplina aprovada após resposta salva | Aparece com selo “Nova”, sem marcação automática; o candidato pode marcá-la se ainda houver espaço no limite de 2 aceites. |
| Disciplina aceita deixa de ser ofertada | Decisão é marcada `revogada`, sai do relatório de aceites e o candidato é avisado no lembrete. |
| Disciplina revogada volta a ser ofertada | É tratada como nova; o candidato pode decidir novamente. |
| Candidato tenta aceitar disciplina reprovada | Validação rejeita e exibe mensagem. |
| Candidato salva duas vezes | Cada salvamento sobrescreve as decisões atuais; não há erro de dupla submissão. |
| Link adulterado | Middleware `signed` retorna 403. |
| Link expirado | Página amigável de prazo encerrado. |
| Prazo vence sem resposta | Comando diário marca `expirado`; a Secretaria pode reenviar/estender. |
| Professor altera decisão após o convite | Permitido; a página reflete a alteração e as decisões são reconciliadas. |
| Secretaria altera aprovação após o convite | Permitido; mesmo fluxo de reconciliação. |
| Secretaria precisa limpar uma resposta após o prazo | Admin reabre, limpa decisões e define novo prazo; auditoria registra. |
| Disciplina é excluída após o convite | A decisão mantém o vínculo nulo, mas o relatório usa os dados atuais da inscrição; decisão é marcada revogada. |
| Inscrição é excluída | Aceite e decisões são removidos em cascata. |
| Feature desabilitada | Rotas públicas 404, card e tela da Secretaria indisponíveis, envio automático bloqueado. |
| Fila indisponível | Convites ficam `agendados`; a tela mostra a situação e a operação pode reenviar após restabelecer o worker. |
| Lembrete no último dia | Enviado apenas se houver pendência real; no máximo uma vez. |

## 12. Testes

### 12.1 Unitários

- `Inscricao::temResolucaoProfessorCompleta()`:
  - Todos os slots aprovados pela Secretaria com resolução do professor.
  - Um slot pendente.
  - Slot reprovado pela Secretaria (não exige professor).
- `Inscricao::disciplinasComResolucaoFinal()` e `disciplinasElegiveisParaAceite()`.
- `Inscricao::podeReceberConviteAceite()`:
  - Ao menos uma aprovação dupla.
  - Nenhuma aprovação dupla.
  - Análise incompleta.
- `AceiteInscricao::podeResponder()`, `estaExpirado()`, `resumo()`, `possuiPendenciasDeAceite()`, `precisaLembrete()`.
- `AceiteInscricaoService`:
  - Cria convite apenas para elegíveis.
  - Idempotência da sincronização.
  - Dry-run não persiste.
  - Resposta com subconjunto, nenhuma disciplina, slot inválido, prazo expirado, alteração de resposta.
  - Reconciliação de disciplina revogada/reofertada.
  - Lembrete: envia apenas quando há pendência; não envia para quem confirmou tudo.
- Notificação:
  - URL assinada válida e expiração correta.
  - Um e-mail inicial por aceite.
  - Um lembrete por aceite.
  - Conteúdo contém o prazo e o link.

### 12.2 Feature

- Candidato acessa link assinado sem login e vê o formulário.
- Link adulterado/expirado retorna 403 ou página amigável.
- Formulário mostra todas as disciplinas e só permite marcar as aprovadas.
- No primeiro acesso, nenhuma disciplina vem marcada.
- Candidato desmarca individualmente e salva.
- Candidato desmarca todas e salva; nenhuma disciplina aceita.
- Candidato altera a resposta antes do prazo; sistema atualiza.
- Nova disciplina aprovada após resposta aparece marcada como “Nova”.
- Disciplina revogada sai das disciplinas ofertadas e é marcada como revogada.
- Feature flag desligada retorna 404.
- Secretaria/Admin acessam `/secretaria/aceites`; professor e usuário comum recebem 403.
- Card aparece em `/secretaria` apenas com a flag ligada.
- Filtros e indicadores da tela.
- Envio automático inicial:
  - O comando agendado cria convites faltantes e enfileira um job por inscrição elegível no início da janela de aceite.
  - Não duplica notificações já enviadas/agendadas.
  - Ignora respondidos, já notificados, sem e-mail e análise incompleta.
  - Registra data/hora, origem e resultado da última verificação de envios.
- Reprocessamento administrativo (Admin, contingência):
  - Cria convites faltantes e reprocessa notificações não enviadas/falhas.
- Envio automático:
  - Após a última decisão do professor, o job é despachado.
  - Não despacha se ainda houver pendência.
  - Não despacha se não houver aprovação dupla.
- Lembrete final:
  - Envia no último dia para pendentes.
  - Envia para quem tem nova disciplina.
  - Não envia para quem já confirmou tudo.
  - Não duplica.
- Reenvio/reabertura:
  - Reenvio respeita cooldown.
  - Reabertura apenas Admin.
  - Reabertura limpa decisões e permite nova resposta.
- Relatório:
  - Contém apenas disciplinas aceitas e atualmente ofertadas.
  - Exclui revogadas.
  - Respeita filtro de período.
  - Aba de situação geral contém pendentes/expirados.
- Comando de expiração:
  - Marca pendentes vencidos.
  - Não altera respondidos.

### 12.3 Testes existentes que precisam continuar passando

- `tests/Feature/InscricaoRelatorioSecretariaTest.php`.
- `tests/Feature/InscricaoAprovacaoProfessorTest.php` (especialmente o teste que garante que o card de professor não aparece na Secretaria).
- `tests/Feature/InscricaoAprovacaoSecretariaTest.php`.
- Testes de navegação e filtros da Secretaria.
- `tests/Unit/Notifications/WithEmailLoggingTest.php`.

## 13. Fases de implementação e critérios de aceite

### Fase 1 — Estrutura de dados e domínio

**Entrega:**

- Enums.
- Migrations `aceites_inscricoes` e `aceite_disciplinas`.
- Models, factories e relações.
- Métodos e scopes em `Inscricao` e `AceiteInscricao`.

**Critérios de aceite:**

- [ ] `php artisan migrate` executa em banco limpo.
- [ ] Factories criam cenários pendente/respondido/expirado.
- [ ] Testes unitários dos métodos de elegibilidade passam.
- [ ] Nenhuma alteração de comportamento nas telas existentes.

### Fase 2 — Serviço, notificações, jobs e comandos

**Entrega:**

- `config/aceite.php`.
- `AceiteInscricaoService`.
- Notificações inicial e de lembrete.
- Jobs `EnviarConviteAceiteJob` e `EnviarLembreteAceiteJob`.
- Comandos `aceites:sincronizar`, `aceites:expirar` e `aceites:enviar-lembretes`.
- Agendamentos.

**Critérios de aceite:**

- [ ] Service cria convite apenas para elegíveis.
- [ ] Sincronização é idempotente e suporta dry-run.
- [ ] Notificação inicial gera link assinado com expiração no prazo.
- [ ] Lembrete final respeita as regras de pendência e não duplica.
- [ ] Falhas de envio são registradas e visíveis.
- [ ] Comando de expiração marca apenas pendentes vencidos.
- [ ] Testes com `Notification::fake` e `Queue::fake` passam.

### Fase 3 — Formulário público de aceite

**Entrega:**

- Rotas públicas assinadas.
- `InscricaoAceiteController`.
- `ResponderAceiteRequest`.
- Views de formulário, confirmação e link expirado.
- Tratamento de `InvalidSignatureException`.

**Critérios de aceite:**

- [ ] Candidato acessa sem login por link assinado.
- [ ] Formulário exibe resumo completo e checkboxes apenas para aprovadas.
- [ ] No primeiro acesso, nenhuma disciplina vem marcada e o limite de 2 é aplicado no formulário e no servidor.
- [ ] Candidato desmarca individualmente e pode desmarcar todas.
- [ ] Resposta pode ser alterada até o prazo.
- [ ] Novas disciplinas aparecem como “Nova” e podem ser aceitas.
- [ ] Link expirado/adulterado tem tratamento amigável.
- [ ] Feature flag desligada retorna 404.
- [ ] Testes de feature cobrem os cenários principais.

### Fase 4 — Tela da Secretaria e sincronização

**Entrega:**

- Card em `/secretaria`.
- Rotas e `SecretariaAceiteController`.
- View de listagem com filtros, indicadores, resumo por disciplina e bloco administrativo de reprocessamento de envios.
- Sincronização automática idempotente, reprocessamento administrativo e registro da última verificação.

**Critérios de aceite:**

- [ ] Card aparece apenas com a flag ligada.
- [ ] Admin/Secretario acessam; demais recebem 403.
- [ ] Filtros e indicadores refletem o período.
- [ ] Sync cria convites e enfileira um e-mail por inscrição.
- [ ] Segundo clique não duplica.
- [ ] Candidatos sem e-mail e com análise incompleta são contabilizados.
- [ ] Tela mostra a data/hora da última sincronização.
- [ ] Testes de feature da tela e da sincronização passam.

### Fase 5 — Acompanhamento, reconciliação e lembrete

**Entrega:**

- Seção de aceite em `inscricoes.show`.
- Reenvio, reabertura e cancelamento.
- Reconcilição de decisões após novas aprovações/reprovações.
- Comando de lembrete final.

**Critérios de aceite:**

- [ ] Secretaria vê o detalhe do aceite na inscrição.
- [ ] Reenvio respeita cooldown e atualiza status.
- [ ] Reabertura/cancelamento apenas Admin e auditados.
- [ ] Novas aprovações aparecem na página do candidato.
- [ ] Novas reprovações marcam decisões como revogadas.
- [ ] Lembrete final é enviado apenas para quem tem pendência.
- [ ] Testes de regressão das aprovações passam.

### Fase 6 — Relatório para o sistema USP

**Entrega:**

- Export XLSX de aceites.
- Aba de situação geral.
- Botões na tela da Secretaria.

**Critérios de aceite:**

- [ ] Relatório contém apenas disciplinas aceitas e atualmente ofertadas.
- [ ] Disciplinas revogadas são excluídas.
- [ ] Dados pessoais e disciplinares necessários estão presentes.
- [ ] Filtro de período é respeitado.
- [ ] Aba de situação geral inclui pendentes, expirados e sem e-mail.
- [ ] Teste de leitura do XLSX com PhpSpreadsheet passa.

### Fase 7 — Documentação, rollout e observabilidade

**Entrega:**

- Atualização do `.env.example`.
- Atualização do `CHANGELOG.md`.
- Documentação operacional do envio automático, reprocessamento administrativo e lembrete.
- Checklist de rollout.
- Logs e mensagens de erro.

**Critérios de aceite:**

- [ ] Variáveis documentadas.
- [ ] CHANGELOG atualizado.
- [ ] Checklist de rollout validado.
- [ ] `vendor/bin/pint` e `vendor/bin/phpstan analyse` passam.
- [ ] Suíte de testes completa passa.

## 14. Rollout para o período atual

O período atual já está aberto e há candidatos aprovados antes da feature entrar em produção. O rollout deve ser controlado:

1. **Deploy com a flag desligada:** `ACEITE_HABILITADO=false`. Rodar migrations. Confirmar que nada aparece em `/secretaria`.
2. **Validar dados:** usar `php artisan aceites:sincronizar --periodo={id} --dry-run` para ver:
   - Quantos estão elegíveis.
   - Quantos já têm análise completa.
   - Quantos estão sem e-mail.
   - Quantos ainda têm professor pendente.
3. **Tratar pendências:** acionar professores com análise incompleta; corrigir e-mails ausentes. Como o envio é um por inscrição, não faz sentido notificar antes do resumo completo.
4. **Ligar a flag em produção:** `ACEITE_HABILITADO=true` (e `ACEITE_ENVIO_AUTOMATICO=true`, se for o caso).
5. **Habilitar o envio automático:** com `ACEITE_HABILITADO=true` e `ACEITE_ENVIO_AUTOMATICO=true`, o comando agendado `aceites:sincronizar-abertos` cria convites e enfileira e-mails no início da janela de aceite, e novas aprovações disparam o envio após a última decisão do professor. Para períodos já aprovados antes da feature, o Admin pode usar **Reprocessar envios pendentes** em `/secretaria/aceites` como contingência/backfill; a tela registra data/hora, origem e resultado da última verificação.
6. **Monitorar:**
   - `EmailLogResource` no Filament (`/admin/email-logs`).
   - Jobs falhados (`failed_jobs`) pelo card **Jobs Falhados** do painel admin (`/admin/failed-jobs`).
   - Indicadores “falhou” e “sem e-mail” na tela.
7. **Acompanhar respostas:** a página do candidato fica editável até o prazo. Novas aprovações/reprovações aparecem automaticamente.
8. **Lembrete final:** verificar o comando `aceites:enviar-lembretes` no último dia de cada prazo. Opcionalmente, rodar com `--dry-run` antes.
9. **Após o prazo:** rodar/verificar o comando de expiração, listar pendentes e decidir tratamento manual.
10. **Exportar:** gerar o XLSX de aceites para cadastro dos alunos especiais no sistema USP.

## 15. Riscos e pontos a confirmar

### 15.1 Riscos

| Risco | Mitigação |
| :--- | :--- |
| Quota de e-mail | Um e-mail inicial + no máximo um lembrete por inscrição, prévia antes do envio, idempotência, fila e reenvio controlado. |
| Análise do professor incompleta | Bloquear o convite e mostrar pendências na tela da Secretaria. |
| Novas aprovações após o envio | Página sempre atualizada; novas disciplinas destacadas; lembrete final. |
| Disciplinas revogadas após aceite | Decisão marcada como revogada, exclusão do relatório e aviso no lembrete. |
| Link expirado | Página amigável, reenvio com extensão de prazo e cópia manual do link. |
| E-mails duplicados | Unique por inscrição, `ShouldBeUnique` no job e verificação de estado. |
| Falha de fila | Retries, status `falhou`, visibilidade na tela e reenvio. |
| Dados pessoais no link | Link expira no prazo, não exibe CPF/documentos, não indexar, aviso de link pessoal. |
| Lembrete indevido | Regra de pendência bem definida, dry-run e no máximo um lembrete por aceite. |
| Relatório com dados parciais antes do prazo | Indicar que o relatório é uma fotografia do momento; após o prazo, é final. |
| Mudança de escopo para integração USP | Relatório XLSX desacopla a feature da integração externa. |
| Análise dos professores fora da janela configurada | Aprovações e reprovações ficam bloqueadas fora da janela de análise dos professores definida no período. |

### 15.2 Pontos a confirmar

1. **Colunas do relatório USP:** validar com a operação se os campos propostos atendem ao cadastro de alunos especiais.
2. **Quem pode reenviar:** a recomendação é Secretaria pode reenviar e Admin pode reabrir/cancelar.
3. **Termo de ciência:** incluir checkbox de declaração de ciência no formulário? A recomendação é incluir, com registro de data/hora.
4. **Candidatos sem nenhuma aprovação:** não recebem e-mail. Confirmar se a Secretaria precisa de algum aviso interno sobre esses casos.

## 16. Estimativa de esforço

| Fase | Estimativa |
| :--- | :--- |
| Estrutura de dados e domínio | 0,5–1 dia |
| Serviço, notificações, jobs e comandos | 1,5–2 dias |
| Formulário público | 1–1,5 dia |
| Tela da Secretaria e sincronização | 1,5–2 dias |
| Acompanhamento, reconciliação e lembrete | 1–1,5 dia |
| Relatório XLSX | 0,5–1 dia |
| Testes, documentação e rollout | 1–1,5 dia |
| **Total** | **7–10,5 dias** |

Itens opcionais que podem aumentar o escopo:

- Agrupamento de múltiplas inscrições do mesmo e-mail em um único envio.
- Página de acompanhamento público sem link assinado.
- Integração direta com o sistema USP.
- Dashboard com gráficos de aceite por disciplina.
- Histórico completo e detalhado de cada alteração de decisão (além da auditoria padrão).

## 17. Resumo da proposta

A feature será implementada como um novo domínio de **aceite de disciplinas**, com:

- Uma tabela de convite/aceite por inscrição, com ciclo de vida, notificação e lembrete.
- Uma tabela de decisões por disciplina, com `aceita`, `recusada` e `revogada`.
- Um link assinado, com expiração no prazo, para um formulário público.
- Formulário sempre sincronizado com o banco, editável até o prazo.
- Nenhuma disciplina marcada por padrão no primeiro acesso; seleção individual limitada a 2; nenhum botão de recusar todas.
- Novas aprovações destacadas como “Nova” e aceitáveis até o prazo.
- Um e-mail inicial por inscrição e, no máximo, um lembrete no último dia.
- Uma tela nova em `/secretaria` com indicadores, filtros, resumo por disciplina, exportação XLSX, reenvio/reabertura de convites e reprocessamento administrativo de envios.
- Relatório XLSX com os aceites para cadastro dos alunos especiais no sistema USP.
- Feature flag e rollout controlado para o período atual.
