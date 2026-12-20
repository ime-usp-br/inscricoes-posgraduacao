# Changelog

Todas as mudanças notáveis neste projeto serão documentadas neste arquivo.

O formato é baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/),
e este projeto adere ao [Versionamento Semântico](https://semver.org/lang/pt-BR/v2.0.0.html).

## [Não lançado]

### Adicionado

*   **Dashboard por perfil (Admin, Secretaria e Professor):**
    *   A rota `/dashboard` passou a usar o `DashboardController` e deixou de exibir apenas a mensagem genérica de login.
    *   **Administração:** cards com total de usuários, períodos cadastrados, jobs falhados e jobs pendentes na fila, além de atalhos para o painel administrativo, jobs falhados e logs do sistema.
    *   **Secretaria:** período em foco com status, indicadores de inscrições, pendências da Secretaria, aguardando professor, pagamentos em aberto e aceites pendentes (quando habilitados), com atalhos para inscrições, pagamentos, períodos, disciplinas ofertadas e aceites.
    *   **Professor:** período de análise dos professores em foco, indicadores de inscrições para avaliar, avaliações pendentes e disciplinas (ou disciplinas ofertadas para Admin), com atalhos para a Central do Professor e listagem de avaliação; quando não há período ativo, exibe aviso informativo.
    *   Usuários sem papéis administrativos/docentes recebem um estado vazio com atalhos para acompanhamento da inscrição e edição do perfil.
    *   Admin visualiza as três seções (Administração, Secretaria e Professor) por possuir acesso a todas as áreas.

*   **Observabilidade operacional da fila e jobs falhados:**
    *   Nova tela administrativa **Jobs Falhados** (`/admin/failed-jobs`), restrita a Admin, com listagem de `failed_jobs`, filtros por conexão e fila, visualização do payload formatado e do stack trace, além das ações **Reprocessar**, **Excluir** e **Reprocessar todos**.
    *   O reprocessamento usa `queue:retry` (individual ou `all`), reenviando o job à fila e removendo o registro de falha; a exclusão remove apenas o registro sem reprocessar.
    *   Novo card **Jobs Falhados** no painel administrativo exibindo a quantidade de falhas (destacada em vermelho quando houver) e o total de jobs aguardando processamento na fila (`jobs`), com acesso direto à tela de detalhes.
    *   Novo `FailedJob` (modelo), `FailedJobPolicy` (somente Admin) e `FilaOperacionalService` para centralizar o resumo da fila e as ações de reprocessamento.
    *   O widget de cards do painel administrativo passou a renderizar de forma imediata (`isLazy = false`).

*   **Rate limiting nas rotas públicas do candidato:**
    *   Novo rate limiter nomeado `candidato-publico`, aplicado aos endpoints públicos de inscrição, acompanhamento, pagamento, isenção e aceite de disciplinas.
    *   O limite é contabilizado por IP e rota, com padrão de **60 requisições por minuto**, configurável por `INSCRICAO_THROTTLE_PUBLICO_POR_MINUTO`.
    *   Exceder o limite retorna HTTP **429**; o webhook do WSPIX não é afetado pelo limiter.
    *   As rotas assinadas mantêm o middleware `signed` junto ao throttle.

*   **Verificação do WSPIX no comando de integrações:**
    *   O comando `usp:check-integrations` passa a verificar também `WSPIX_BASE_URL`, `WSPIX_USERNAME`, `WSPIX_PASSWORD` e `WSPIX_WEBHOOK_TOKEN`.
    *   Com `--testar-conexao`, realiza uma requisição HTTP à URL base do WSPIX enviando os cabeçalhos `X-Username`/`X-Password`, com timeout de 5 segundos, reportando sucesso ou falha de conexão/HTTP.

*   **Lacunas finais do plano de aceites:**
    *   Novo filtro **Respondido com pendências** (`respondido_com_pendencias`) na tela de aceites e no relatório XLSX, considerando respostas com decisão revogada ou disciplina aprovada sem decisão salva; nova scope `AceiteInscricao::comPendenciasDeAceite()`.
    *   A aba **Aceites** do XLSX ganhou a coluna **Observação**, preenchida com o motivo registrado no convite (cancelamento ou reabertura), quando houver.
    *   O cabeçalho da tela de aceites passou a oferecer os botões separados **Exportar aceites (XLSX)** e **Exportar situação geral (XLSX)**. O endpoint aceita `aba=aceites` ou `aba=situacao`; sem o parâmetro, mantém a exportação das duas abas para compatibilidade.

*   **Comando de verificação das integrações USP:**
    *   Novo comando `php artisan usp:check-integrations` verifica a configuração das integrações com Senha Única (`SENHAUNICA_KEY`, `SENHAUNICA_SECRET`, `SENHAUNICA_CALLBACK_ID`) e Replicado (`REPLICADO_HOST`, `REPLICADO_PORT`, `REPLICADO_DATABASE`, `REPLICADO_USERNAME`, `REPLICADO_PASSWORD`), exibindo uma tabela com status e detalhe de cada integração.
    *   Com a opção `--testar-conexao`, também testa o endpoint OAuth da Senha Única (`/request_token`) e realiza um ping no banco do Replicado via `dblib`, com timeout configurável por `REPLICADO_TIMEOUT_SEGUNDOS`.
    *   O comando retorna código de saída de falha quando alguma integração está incompleta ou indisponível, facilitando o uso em verificações de deploy e monitoramento.

*   **Filtro de notificação e pendências para convite nos aceites:**
    *   A tela de aceites ganhou o filtro **Situação da notificação** (`nao_enviada`, `agendada`, `enviada`, `falhou`), aplicado à listagem e propagado para o relatório XLSX.
    *   A situação da notificação também é aceita pelo endpoint do relatório de aceites (`notificacao_status`).
    *   O bloco **Pendências para convite** agora detalha as inscrições com disciplinas aprovadas pela Secretaria aguardando avaliação do professor, exibindo candidato, período, link para a inscrição e disciplinas com código, nome e slot.

*   **Relatório de aceites com situação geral e filtros:**
    *   A exportação XLSX de aceites passa a respeitar os filtros ativos da tela: período, busca por nome/e-mail, situação do convite e disciplina.
    *   A aba **Situação geral** passa a listar todas as inscrições concluídas no escopo, inclusive as que ainda não têm convite, exibindo `Sem disciplina aprovada`, `Em análise`, `Aguardando análise do professor` ou `Convite não criado` quando aplicável.
    *   A aba **Situação geral** ganhou a coluna **Pendência de análise do professor**, com as disciplinas aprovadas pela Secretaria que aguardam decisão do professor (código, nome e slot).
    *   A aba **Aceites** continua listando um registro por inscrição com convite e apenas disciplinas aceitas ainda ofertadas.

*   **Acompanhamento da inscrição pelo candidato:**
    *   Novo portal público por link assinado (`inscricao.acompanhar`) com protocolo, período, status da inscrição, situação de aprovação da Secretaria e dos professores, pagamento, disciplinas selecionadas e resultados da análise.
    *   Inscrições ainda em preenchimento dentro do período aberto podem ser retomadas pelo link `inscricao.acompanhar.retomar` sem depender da sessão do navegador.
    *   O portal disponibiliza links assinados para pagamento pendente, solicitação/acompanhamento de isenção e aceite de disciplinas quando aplicáveis.
    *   As notificações transacionais de inscrição enviada, pagamento confirmado e análise atualizada passam a incluir o link de acompanhamento da inscrição.
    *   Validade dos links configurável por `INSCRICAO_LINK_VALIDADE_DIAS` (padrão: 90 dias).

*   **Relatórios de inscrições com filtros:**
    *   O relatório XLSX de inscrições passa a aceitar filtros por período, situação (aprovados por Secretaria + professor, todos, em análise, aprovados/reprovados pela Secretaria ou professor) e busca por nome/e-mail.
    *   O relatório inclui a coluna **Status da inscrição** e passa a exportar também inscrições sem disciplina aprovada por ambos quando o filtro de situação não é o padrão de aprovados.
    *   A tela de inscrições da Secretaria exibe um formulário de exportação com período, situação e busca, mantendo compatibilidade com o relatório padrão de aprovados quando não há filtros.

*   **Automação e administração dos envios de aceite:**
    *   O botão **Sincronizar notificações** foi removido da tela operacional da Secretaria; o envio inicial dos convites é feito automaticamente pelo comando agendado `aceites:sincronizar-abertos` no início da janela de aceite e pela notificação após a última decisão do professor.
    *   A antiga sincronização ficou disponível somente para Admin como ação de contingência **Reprocessar envios pendentes** (`secretaria.aceites.reprocessar`, mantendo `secretaria.aceites.sincronizar` como alias administrativo), voltada a criar convites faltantes e reprocessar notificações não enviadas ou com falha.
    *   O comando automático e o reprocessamento manual registram data/hora, origem e resultado da última verificação de envios por período, exibida na tela de aceites.
    *   Tela de aceites reorganizada: exportação XLSX no cabeçalho, cartões separados para período de aceite e reenvio de convites pendentes, e bloco administrativo separado para reprocessamento de envios.
    *   O cartão de convites pendentes exibe a quantidade de convites pendentes do período, o cooldown configurado e, quando houver convites em espera, o tempo restante e a data/hora do próximo reenvio.

*   **Reabertura e reenvio em lote de aceites:**
    *   A reabertura individual de aceite limpa os dados de notificação e envia automaticamente um novo convite ao candidato com o novo link e prazo.
    *   A reabertura em lote notifica apenas os aceites expirados efetivamente reabertos, preservando respostas e convites cancelados.
    *   Nova ação **Reenviar convites pendentes** na tela de aceites, com reenvio em lote por período respeitando cooldown, ignorando convites não pendentes ou sem e-mail e exibindo os contadores do resultado.

*   **Tela de pagamentos e reconciliação da Secretaria:**
    *   Nova tela `/secretaria/pagamentos` com busca, filtros por período e situação (em aberto, pendentes, aguardando isenção, pagos, isentos, quitados, não aplicável e reprovados por pagamento), indicadores e atalho no card em `/secretaria`.
    *   Permite consultar novamente o status no WSPIX e confirmar manualmente pagamentos pendentes com motivo opcional, registro na auditoria da inscrição, log da operação e notificação ao candidato.
    *   Exportação XLSX do relatório financeiro respeitando os filtros selecionados, com dados do candidato, Pix, disciplinas com taxa, situação e datas.

*   **Notificações transacionais ao candidato:**
    *   Envio de e-mails enfileirados para confirmação da inscrição (com protocolo, disciplinas e orientação/link de pagamento), confirmação de pagamento e mudanças de status na análise da Secretaria e dos professores, incluindo reprovação automática por pagamento.
    *   As mensagens usam a inscrição como notificável, registram `EmailLog`, respeitam candidatos sem e-mail e podem ser desabilitadas por `NOTIFICACOES_CANDIDATO_HABILITADO`.
    *   Confirmações duplicadas de pagamento e ações repetidas sem mudança de status não reenviam notificações.

*   **Auditoria de modelos críticos:**
    *   Inscrições, períodos e disciplinas ofertadas passam a registrar criação, atualização e exclusão na auditoria.
    *   Dados pessoais da etapa 2, QR Code Pix e snapshot bruto de ministrantes são excluídos dos registros de auditoria.
    *   O registro de auditoria também é habilitado para operações executadas via console/comandos, podendo ser controlado por `AUDITING_CONSOLE`.

*   **Etapas do período (inscrição, análise e aceite):**
    *   Períodos passam a definir datas próprias de início e fim para inscrições, análise da Secretaria, análise dos professores e aceite.
    *   As janelas podem se sobrepor, inclusive entre as análises da Secretaria e dos professores de um mesmo período, mas devem respeitar a ordem das etapas.
    *   Períodos diferentes não podem ter análises simultâneas: qualquer janela de análise da Secretaria ou dos professores de um período não pode sobrepor as análises de outro período.
    *   O status do período passa a ser exibido como `Inscrições`, `Análise`, `Aceite` ou `Fechado`.
    *   A listagem e os detalhes de períodos exibem as janelas de inscrições, das análises da Secretaria e dos professores e de aceite, além do status atualizado.
    *   Inscrições ficam limitadas à janela de inscrições, e as aprovações e reprovações da Secretaria e dos professores ficam limitadas às suas próprias janelas de análise.
    *   Na separação das análises, períodos existentes recebem as mesmas datas da análise anterior nas janelas da Secretaria e dos professores; períodos sem datas de análise permanecem com as novas datas nulas até edição manual.

*   **Aceite de disciplinas pelos candidatos:**
    *   Fluxo público por link assinado para o candidato revisar as resoluções e confirmar quais disciplinas aprovadas deseja cursar.
    *   Formulário sincronizado com o banco até o fim do prazo, sem pré-seleção de disciplinas, com no máximo 2 disciplinas aceitas por candidato e edição da resposta permitida.
    *   Um e-mail inicial por inscrição e um lembrete no último dia para pendências de aceite.
    *   Convites automáticos são enviados somente a partir do início do período de aceite, que funciona mesmo com as inscrições encerradas.
    *   Data final de aceite definida no período, desvinculada do envio do e-mail, com possibilidade de reabertura em lote pela Secretaria ou administração e reabertura individual de um aceite.
    *   Tela da Secretaria em `/secretaria/aceites` com indicadores, filtros, resumo por disciplina, sincronização de notificações e menu de ações por candidato, com reenvio, ações administrativas e alteração da data final com reabertura em lote em modais que reabrem com os valores preservados em caso de erro de validação; o detalhe da inscrição usa o mesmo padrão de menu e modais no card de aceite.
    *   Exportação XLSX dos aceites confirmados e da situação geral para cadastro de alunos especiais, com uma linha por inscrição/aluno, resumo das disciplinas aceitas e tipo de cadastro com o rótulo do perfil efetivo na aba **Aceites**; o card de aceites em `/secretaria` oferece o atalho **Gerar relatório** para baixar o XLSX.
    *   Feature flag `ACEITE_HABILITADO` e envio automático controlado por configuração.

*   **Normalização dos nomes dos candidatos:**
    *   O nome completo e o nome da mãe passam a ser normalizados no envio das etapas 1 e 2, corrigindo nomes digitados totalmente em maiúsculas ou minúsculas.
    *   A normalização preserva partículas (`de`, `da`, `do`, `das`, `dos`, `e`), apóstrofos e hífens, e não altera nomes que já possuem capitalização intencional.
    *   Comando `nomes:normalizar` para corrigir registros existentes, com opção `--dry-run`.

*   **Países e estados em listas estáticas:**
    *   Os campos `pais_nascimento` e `nacionalidade` passam a usar uma lista de países previamente processada, sem consultas externas.
    *   O campo `estado_nascimento` só é exibido, exigido e persistido quando o país de nascimento é o Brasil.
    *   Os estados brasileiros também usam uma lista fixa das 27 unidades federativas.
    *   Registros antigos com valores em texto livre continuam sendo exibidos normalmente.

*   **Perfis de candidato e isenção da taxa:**
    *   A etapa 1 passa a distinguir aluno USP regular, ex-aluno USP regular e público externo.
    *   Somente o público externo é sujeito ao pagamento da taxa por disciplina.
    *   Alunos e ex-alunos USP regular seguem sem cobrança.
    *   A etapa 2 adapta os campos para ex-alunos, dispensando as perguntas de formação e curso USP anteriores.
    *   Registros antigos são migrados para o perfil correspondente e continuam funcionando.

*   **Tipos e nomes de período:**
    *   Períodos passam a ter tipo (`regular`, `verão`, `inverno` e `especial`) e nome opcional.
    *   O rótulo de períodos regulares antigos continua sendo exibido como `ano/semestre`; os demais tipos recebem um descritor, como `2026/1 — Verão`.
    *   A unicidade passa a considerar ano, semestre e tipo, permitindo mais de um período no mesmo semestre.
    *   Inscrições com janelas sobrepostas são rejeitadas, garantindo que dois períodos não fiquem abertos ao mesmo tempo.
    *   O cadastro, a edição, a listagem, os detalhes, os relatórios, as notificações e os comandos de aceite usam o novo rótulo do período.

*   **Reprovação automática por pagamento não identificado:**
    *   Apenas as disciplinas com taxa obrigatória e pagamento em aberto após o prazo efetivo de pagamento são reprovadas automaticamente pela Secretaria.
    *   Candidatos que não precisam pagar taxa (alunos e ex-alunos USP) e disciplinas sem taxa não são reprovados automaticamente.
    *   O prazo considera extensões concedidas por decisões de isenção.
    *   Inscrições com solicitação de isenção pendente são preservadas para decisão manual.
    *   Pagamentos tardios não revertem automaticamente a reprovação; a Secretaria decide.
    *   Comando `pagamentos:reprovar-vencidos`, com `--dry-run` e `--periodo`, agendado diariamente.

*   **Justificativa opcional na reprovação pela secretaria:**
    *   A secretaria pode registrar um motivo (opcional) ao reprovar uma inscrição individual na página de detalhe.
    *   Após a reprovação, o botão "Reprovar inscrição" passa a "Editar reprovação" (visual em vermelho claro, no estilo das badges) e permite alterar ou limpar o motivo.
    *   O motivo é exibido na própria tela e removido automaticamente quando a secretaria aprova a inscrição (individualmente ou em bloco).
    *   Restrito à reprovação individual pela secretaria; a área do professor não grava nem edita esse motivo.

### Alterado

*   **Consistência da documentação do projeto:**
    *   `README.md` atualizado com funcionalidades atuais, rotas principais, comandos operacionais, variáveis corretas de Senha Única/Replicado, fakes USP e links para a documentação local em `docs/`.
    *   `docs/plano_acao_alto_nivel.md` atualizado com o comando `usp:check-integrations`, Logs do Sistema, workflow de CI e documentação local; `docs/plano_aceite_disciplinas.md` revisado para 0.6.0 refletindo envio automático, reprocessamento administrativo, reenvio em lote e relatório XLSX atual.
    *   `docs/DEPLOYMENT.md` atualizado com o nome do projeto, diretório correto, health check `/up`, verificação das integrações USP e rotina de jobs falhados.
    *   `docs/QUEUE_SETUP.md`, guia de desenvolvimento, padrões de código, termo de abertura e versionamento alinhados ao nome e ao fluxo atual do sistema.
    *   `.env.example` e arquivos `.env.dusk.*` padronizados com locale `pt_BR`, URL/porta, banco e nome da aplicação do projeto.

*   **Validações restantes migradas para Form Requests:**
    *   `SecretariaAceiteController`: criadas `ReprocessarEnviosAceiteRequest`, `ReenviarConvitesAceiteLoteRequest`, `ReabrirAceiteRequest`, `ReabrirAceiteLoteRequest` e `CancelarAceiteRequest`, preservando regras de validação, autorização por perfil e os error bags dinâmicos/modal (`reabrir-aceite-{id}`, `cancelar-aceite-{id}` e `reabrir-aceite-lote`).
    *   `SecretariaPagamentoController`: confirmação manual agora usa `ConfirmarPagamentoManualRequest`.
    *   `DisciplinaOfertadaController`: atribuição manual de docente agora usa `AtribuirDocenteDisciplinaRequest`.
    *   Não restam chamadas inline de `$request->validate()`/`validateWithBag()` nos controllers, em conformidade com o guia de padrões de código.

### Corrigido

*   **Proteção contra reinício de inscrição:**
    *   A rota de reinício só apaga inscrições ainda em preenchimento (antes da etapa 3).
    *   Inscrições concluídas ou com pagamento, análise, isenção ou aceite iniciados são preservadas, assim como seus arquivos e a sessão do candidato.

*   **Lembretes de aprovação aos professores fora da janela de análise:**
    *   O comando `professor:enviar-lembretes-aprovacao` agora considera apenas inscrições de períodos com a análise dos professores aberta.
    *   Lembretes não são enviados antes da abertura nem depois do encerramento da janela de análise dos professores; a janela da Secretaria não interfere nessa regra.

*   **Idempotência e concorrência no pagamento Pix:**
    *   Operações de geração, consulta, verificação e confirmação do Pix agora bloqueiam a inscrição em transação e releem o estado persistido antes de agir, evitando cobranças duplicadas em requisições simultâneas ou com dados desatualizados.
    *   Confirmações duplicadas do webhook ou da verificação manual são idempotentes, preservam a data do primeiro pagamento e não revertem pagamentos já concluídos.

*   **Perfil do candidato no detalhe da inscrição:**
    *   A página de detalhe exibe todos os estados de perfil (`Aluno USP regular`, `Ex-aluno USP regular` e `Público externo`), inclusive no campo de tipo de cadastro da etapa 2.
    *   Inscrições antigas com o antigo campo booleano `aluno_usp` continuam sendo classificadas corretamente pelo perfil efetivo.

*   **Links assinados atrás de proxy HTTPS em produção:**
    *   O Nginx do container de produção agora informa `HTTPS on` ao PHP-FPM, garantindo que o Laravel valide URLs assinadas como HTTPS mesmo quando o tráfego interno chega via HTTP após o término do TLS nos proxies reversos.
    *   Corrige os links de aceite, pagamento e isenção que exibiam “Prazo encerrado” ou assinatura inválida em produção.

*   **Empilhamento do diálogo dos modais (`x-modal`) com Tailwind v4:**
    *   O painel do modal agora é posicionado explicitamente (`relative z-10`) acima do backdrop.
    *   No Tailwind v4 o utilitário `transform` é inócuo sem variáveis de transformação, então ao término da transição de entrada o painel perdia o contexto de empilhamento e ficava atrás do backdrop (o fundo escurecido parecia se aplicar ao próprio diálogo).

## [0.1.3] - 2025-10-17

### Adicionado

*   **Sistema de Filas Assíncronas Completo:**
    *   Configuração robusta de filas com driver `database`.
    *   Workers de fila configurados via Supervisor para ambientes de produção.
    *   Documentação completa em `README_QUEUES.md` sobre configuração e uso de filas.
    *   Testes automatizados para jobs em fila.
*   **Sistema de Logging e Verificação de Email:**
    *   Model `EmailLog` para rastreamento de todos os emails enviados.
    *   Migration para tabela `email_logs` com campos para rastreamento de status.
    *   `EmailLogger` listener para logging automático de eventos de email.
    *   Cache lock para prevenir notificações duplicadas de verificação de email.
    *   Testes automatizados para verificação de email e logging.
*   **Integração com Filament Admin:**
    *   Painel administrativo Filament instalado e configurado.
    *   Resource `EmailLogResource` para visualização de logs de email.
    *   Navegação e dashboard básico do Filament.
*   **Infraestrutura Docker para Produção:**
    *   Dockerfile otimizado para produção com multi-stage build.
    *   Configuração Docker Compose para produção (`docker-compose.prod.yml`).
    *   Scripts de deployment e setup (`deploy.sh`, `setup-prod.sh`).
    *   Configuração de workers de fila no container Docker.
    *   Documentação completa de deployment Docker.
*   **Melhorias de UI:**
    *   Nome da aplicação exibido no cabeçalho.
    *   Ajuste do tamanho do logo do IME.
    *   Refatoração da página welcome para usar layout da aplicação.

### Alterado

*   **Notificações:**
    *   Refatoração das classes de notificação para melhor organização e testes.
    *   Melhoria na robustez e type safety dos recursos de email.
*   **CI/CD:**
    *   Remoção de testes Dusk do workflow GitHub Actions (executados localmente).
    *   Configurações aprimoradas para ambiente de testes Dusk.
    *   Configuração de locale `pt_BR` para testes Dusk.

### Removido

### Adicionado (v0.1.2 e anteriores)

*   **Estrutura Base do Projeto:**
    *   Configuração inicial do projeto Laravel 12.
    *   Dependências padrão do Laravel via `composer.json` e `package.json`.
    *   Configuração do Vite com plugin Laravel e Tailwind CSS (`vite.config.js`, `resources/css/app.css`, `resources/js/app.js`).
    *   Estrutura de diretórios padrão do Laravel (`app`, `bootstrap`, `config`, `database`, `public`, `resources`, `routes`, `storage`, `tests`).
    *   Comando `artisan` funcional.
    *   Arquivo `README.md` inicial com visão geral, instalação e uso básico.
    *   Licença MIT (`LICENSE`).
    *   Arquivos de configuração base (`.env.example`, `.gitattributes`, `.gitignore`, `phpunit.xml`).
*   **Integrações USP:**
    *   Adicionada dependência `uspdev/senhaunica-socialite` via Composer.
    *   Adicionada dependência `uspdev/replicado` via Composer.
    *   Adicionado Trait `HasSenhaunica` ao Model `User`.
    *   Adicionada migration para incluir campo `codpes` na tabela `users`.
*   **Autenticação e Permissões:**
    *   Adicionado scaffolding de autenticação local via **Laravel Breeze (Stack Livewire/Volt)** (commit `00c6c06c`). Inclui telas para login, registro, reset de senha, verificação de email, confirmação de senha e gerenciamento de perfil.
    *   Adicionada dependência `spatie/laravel-permission` via Composer.
    *   Adicionado Trait `HasRoles` ao Model `User`.
    *   Adicionada configuration `config/permission.php`.
    *   Adicionada migration para criar tabelas do `spatie/laravel-permission`.
    *   Model `User` básico com Factory (`UserFactory.php`).
    *   Rota de login local movida para `/login/local` (`login.local`) para acomodar login Senha Única na rota `/login` (commit `feed175`).
    *   Adicionado botão "Login com Senha Única USP" na tela de login local (`login.blade.php`).
    *   Adicionado link "Register" na tela de login local (commit `7f1e7d6`).
    *   Ajustado link "Already registered?" na tela de registro para apontar para `login.local` (commit `7f1e7d6`).
*   **Qualidade de Código e Ferramentas:**
    *   Adicionado arquivo `.editorconfig` para padronização de estilo.
    *   Adicionada dependência `laravel/pint` para formatação PSR-12.
    *   Adicionada dependência `larastan/larastan` para análise estática (nível 10).
    *   Adicionado arquivo de configuração `phpstan.neon`.
    *   Adicionada dependência `nunomaduro/collision` para melhor tratamento de erros CLI.
    *   Adicionada dependência `laravel/tinker` para REPL.
    *   Adicionada dependência `laravel/sail` (opcional para ambiente Docker).
    *   Adicionada dependência `laravel/pail` para tail de logs via CLI.
*   **Banco de Dados e Infraestrutura:**
    *   Migrations padrão do Laravel para `users`, `password_reset_tokens`, `sessions`, `cache`, `jobs`, `job_batches`, `failed_jobs`.
    *   Seeder padrão `DatabaseSeeder.php` (cria usuário `test@example.com`).
    *   Configuração de Cache padrão para `database` (`config/cache.php`, `.env.example`).
    *   Configuração de Filas (Queue) padrão para `database` (`config/queue.php`, `.env.example`).
    *   Configuração de Sessão padrão para `database` (`config/session.php`, `.env.example`).
*   **Documentação e Processo de Desenvolvimento:**
    *   Adicionado `docs/termo_abertura_projeto.md` (v0.1.0) definindo escopo e objetivos.
    *   Adicionado `docs/guia_de_desenvolvimento.md` (v0.1.0) detalhando metodologia e fluxo de trabalho.
    *   Adicionado `docs/padroes_codigo_boas_praticas.md` (v0.1.0) definindo convenções.
    *   Adicionado `docs/versionamento_documentacao.md` (v0.1.0) definindo a estratégia de versionamento para arquivos `.md`.
    *   Adicionado ADR `docs/adr/001-criar-issues-script-challenges.md` (v0.1.0) sobre o script de automação.
    *   Criado `CHANGELOG.md` inicial.
*   **Localização:**
    *   Adicionado pacote `laravel-lang/common` e suas dependências para traduções padronizadas (commit `d097fb3`).
    *   Arquivos de tradução `pt_BR` e `en` para strings do framework e pacotes comuns.
    *   Atualização da view `login.blade.php` para usar `__()`.
*   **Layout:**
    *   Adicionado componente Blade `x-usp.header` para cabeçalho padrão USP (commit `87f46f7`).
    *   Integrado cabeçalho USP nos layouts `app.blade.php` e `guest.blade.php`, e na `welcome.blade.php` (commits `87f46f7`, `2695909`).
    *   Adicionado logo do IME à tela de login (`login.blade.php`) (commit `2695909`).

### Alterado
*   Nível de análise do PHPStan elevado para 10.
*   README.md atualizado para refletir o estado do projeto (v0.1.0).
*   Guias de desenvolvimento e ADRs movidos para o diretório `docs/`.
*   Cabeçalhos de versão/data adicionados aos documentos `.md` versionados.
*   View `welcome.blade.php` reformulada para usar o cabeçalho USP e fornecer links básicos.
*   View `login.blade.php` modificada para localização e adição de botões Senha Única/Registro.
*   Layout `guest.blade.php` modificado para usar o cabeçalho USP e remover logo de aplicação padrão.

### Removido

*   **[Chore][Breaking] Infraestrutura de automação Python completamente removida (#73):**
    *   Diretórios: `scripts/`, `tests/python/`, `planos/`, `templates/context_selectors/`, `templates/issue_bodies/`, `templates/meta-prompts/`, `templates/prompts/`
    *   Arquivos de configuração: `pytest.ini`, `conftest.py`, `requirements-dev.txt`, `.pytest_cache/`
    *   Steps Python removidos do workflow CI (`.github/workflows/laravel.yml`)
    *   Entradas Python removidas do `.gitignore`
    *   Referências removidas da documentação (README.md, guias)
    *   **Justificativa:** Ferramentas modernas de IA (Claude Code, GitHub Copilot, etc.) oferecem capacidades superiores para automação de desenvolvimento, eliminando a necessidade de manter scripts customizados Python
    *   **Migração:** Desenvolvedores devem adotar ferramentas modernas de IA para automação; Issues podem ser criadas via `gh` CLI
*   Conteúdo padrão do `README.md` do Laravel.
*   Logo `<x-application-logo />` do layout `guest.blade.php`.

[Não lançado]: https://github.com/ime-usp-br/laravel_12_starter_kit/compare/v0.1.3...HEAD
[0.1.3]: https://github.com/ime-usp-br/laravel_12_starter_kit/compare/v0.1.2...v0.1.3