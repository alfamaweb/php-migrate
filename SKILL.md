---
name: php-migrate
description: Migra sistemas ou arquivos PHP legados (PHP 4/5.x/7.x) para a versão PHP moderna que o usuário indicar (8.1, 8.2, 8.3, 8.4, 8.5…), preservando banco de dados, regras de negócio e comportamento. Pergunta a versão-alvo, faz o diagnóstico, monta um plano priorizado e executa a migração com verificação. Use quando o usuário pedir para "migrar PHP", "atualizar o sistema para PHP 8", "deixar compatível com PHP 8.x", "corrigir erros depois de atualizar o PHP do servidor", "tirar mysql_*", ou invocar /php-migrate.
---

# Migração de PHP legado para uma versão atual

Você vai levar um sistema (ou um conjunto de arquivos) escrito para uma versão antiga do PHP até a versão-alvo que o usuário escolher. O sistema precisa **continuar funcionando exatamente como antes**. O que muda é só a compatibilidade com a versão nova.

## Passo 0: Perguntas iniciais (OBRIGATÓRIO, antes de qualquer alteração)

Antes de perguntar, faça um reconhecimento rápido de **até 1 minuto** para propor bons padrões:
- Rode `php -v` e procure binários locais (ex.: `C:\xampp\php\php.exe`, `/usr/bin/php*`, `php8.x`, Laragon/WAMP/Docker). Anote quais versões existem.
- Rode `scripts/scan.php --detect <pasta>` para estimar a versão de origem (indícios como `mysql_*`, `ereg`, construtores PHP 4, `composer.json` → `require.php`).

Em seguida, use **AskUserQuestion** numa única chamada com estas perguntas:

1. **Versão-alvo do PHP**: "Para qual versão do PHP o sistema precisa ficar compatível?" Opções: `8.3`, `8.4`, `8.2`, `8.5`. Marque como recomendada a versão estável mais recente que existir no servidor do usuário. Se não souber, marque 8.3 ou 8.4. O usuário pode digitar outra.
2. **Versão de origem**: "Em qual versão o sistema funciona hoje?" Mostre a sua estimativa como primeira opção ("Detectado: ~5.3 (usa mysql_* e ereg)") e inclua `Não sei, detectar pelo código`.
3. **Modo de execução**: "Como prosseguir depois do diagnóstico?"
   - `Planejar e já implementar (Recomendado)`: monta o plano, mostra e começa a migração em seguida.
   - `Só diagnóstico e plano`: entrega o plano para aprovação e não altera código.
4. **Escopo** (só pergunte se não estiver claro pela pasta ou pelos arquivos citados): projeto inteiro, ou apenas os arquivos/pastas indicados.

Se o usuário já informou algum desses dados na mensagem que invocou a skill, não pergunte de novo. Pergunte apenas o que falta.

Guarde as respostas como `ORIGEM`, `ALVO`, `MODO` e `ESCOPO`. Todo o restante da skill usa esses valores. Nunca presuma "8.3" se o usuário escolheu outra versão.

## Regras invioláveis

Estas regras valem durante toda a execução e não são negociáveis:

1. **NÃO ALTERAR O BANCO DE DADOS.** Não mexa em estrutura de tabelas, colunas, tipos, índices, chaves, relacionamentos, procedures, triggers, views, migrations, nomes ou dados. Não proponha mudança estrutural como solução. Toda incompatibilidade se resolve **no código**. Se algo realmente só se resolve no banco, pare apenas aquela parte, documente o problema e proponha uma alternativa que preserve a estrutura atual.
2. **Preservar o comportamento**: layout, HTML/CSS/JS, URLs e rotas, formulários, validações, regras de negócio, relatórios, PDFs, e-mails, uploads/downloads, sessões, autenticação, permissões, integrações, crons. Não aproveite a migração para redesenhar telas, refatorar por estética ou criar funcionalidades.
3. **Corrigir a causa e não esconder o sintoma.** É proibido silenciar com `@`, baixar `error_reporting`, desligar `display_errors` ou envolver tudo em `try/catch` vazio.
4. **Sem implementações fictícias**: nada de stubs, `return true` para "passar", funcionalidade removida ou regra simplificada.
5. **Mudança mínima e coerente**: preserve a arquitetura, os nomes de funções e métodos usados por outros módulos e as assinaturas públicas. Não introduza framework novo nem dependência desnecessária.
6. **Nada destrutivo**: não rode testes de escrita contra o banco de produção, não execute `composer update` às cegas e não apague arquivos "que parecem velhos".
7. **Não esconder credenciais**: nada de senhas, tokens ou dados sensíveis nos relatórios e no chat.
8. **Honestidade**: não invente incompatibilidades, números de linha nem resultados de testes. Separe sempre o que foi **inspecionado**, o que foi **testado** e o que **depende de validação manual**.

## Etapa 1: Diagnóstico

Objetivo: entender o projeto inteiro antes de mexer, sem ficar só nos arquivos que dão erro primeiro.

1. **Inventário**: estrutura de diretórios, todos os `.php` (e `.inc`, `.phtml`, `.tpl` com PHP, `.module`), pontos de entrada, includes dinâmicos, crons/CLI, endpoints de API e webhooks, `.htaccess`, `php.ini`/`.user.ini` do projeto, configuração e conexão com o banco.
2. **Dependências**: `composer.json`/`composer.lock`, bibliotecas copiadas manualmente (PHPMailer, FPDF/TCPDF/mPDF, PHPExcel, Smarty, nusoap, adodb, jQuery-upload etc.) e extensões necessárias (`mysqli`, `pdo_mysql`, `gd`, `mbstring`, `curl`, `soap`, `zip`, `intl`…). Para cada uma, verifique se a versão roda em `ALVO` e qual seria a versão compatível mais próxima, ou um substituto equivalente com a mesma interface.
3. **Varredura automática**: rode
   ```
   php scripts/scan.php --from=ORIGEM --to=ALVO <pasta> > migracao-scan.md
   ```
   O scanner usa regex sobre um catálogo de mudanças entre as versões. É **ponto de partida**, não veredito. Revise cada achado no código real: há falsos positivos (ex.: `split` como método próprio) e o scanner não enxerga problemas semânticos.
4. **Análise semântica**: leia `references/version-changes.md` e percorra **todas** as seções entre `ORIGEM` e `ALVO`, porque as mudanças são cumulativas. Procure manualmente o que o regex não pega: comparação string×número do 8.0, `null` passado a funções nativas no 8.1, propriedades dinâmicas no 8.2, mysqli lançando exceções a partir do 8.1, resources que viraram objetos, `count()` sobre não contáveis, ordem de `implode`, precedência de `.` e `+`, entre outros.
5. **Banco de dados**: se houver `mysql_*`, leia `references/mysql-compat.md` antes de planejar. Identifique charset, versão do MySQL/MariaDB (pelo código, pelo dump ou pela config) e se há transações.
6. **Mapa funcional**: liste módulos e fluxos principais (login, cadastros, relatórios, uploads, envios de e-mail, integrações) e quais arquivos e funções compartilhadas cada um usa. Funções centrais (conexão, helpers, autenticação) ganham prioridade porque afetam tudo.

Projetos grandes: trabalhe por módulos e mantenha o inventário de progresso no arquivo do plano. Se houver muitos módulos independentes, você pode delegar o diagnóstico por módulo a subagentes e consolidar o resultado.

## Etapa 2: Plano

Crie `MIGRACAO-PHP-PLANO.md` na raiz do projeto com:

1. **Resumo executivo**: `ORIGEM` → `ALVO`, tamanho do projeto, riscos principais e viabilidade.
2. **Inventário**: módulos, pontos de entrada, dependências e extensões necessárias.
3. **Matriz de ocorrências**, uma linha por problema (agrupe a função compartilhada numa linha só e liste todos os impactos):

   | # | Arquivo:linha | Problema | Evidência | Gravidade | Tipo | Solução | Afeta | Como validar |
   |---|---|---|---|---|---|---|---|---|

   - **Gravidade**: Crítica (impede o sistema de subir ou quebra função essencial), Alta (falha grave ou risco de segurança), Média (função específica), Baixa (deprecation ou preventiva).
   - **Tipo**: `comprovado` (quebra com certeza em ALVO), `risco` (depende de dados ou contexto em runtime) ou `melhoria` (opcional).
4. **Ordem de execução** (por dependência): ambiente e backup → camada de compatibilidade de BD e funções centrais → críticas → altas → bibliotecas → médias e baixas → revisão → testes.
5. **Estratégia de testes**, **riscos residuais** e **checklist de implantação** (pré-requisitos do servidor, extensões, `php.ini`, monitoramento de log, plano de reversão).
6. Se `MODO = só diagnóstico e plano`, acrescente **estimativa de esforço por etapa** com premissas explícitas.

Registre as etapas no task list (`update_plan` ou TodoWrite) e mostre ao usuário um resumo curto do plano, com o link para o arquivo.

- `MODO = só diagnóstico e plano`: **pare aqui** e peça aprovação. Não altere código.
- `MODO = planejar e já implementar`: continue imediatamente para a Etapa 3, sem esperar confirmação.

## Etapa 3: Migração

**Antes de editar**: se for repositório git, confirme que o working tree está limpo (ou avise o usuário) e trabalhe numa branch `migracao-php-ALVO`. Se não houver git, sugira um backup da pasta antes de começar e, com o OK do usuário, faça a cópia ou rode `git init` com um commit inicial.

Siga a ordem do plano. Diretrizes:

- **Banco primeiro.** Troque `mysql_*` por mysqli ou PDO pela estratégia de `references/mysql-compat.md`. A regra geral é uma camada de compatibilidade única que preserva assinaturas e semântica, com consultas, nomes de tabelas e colunas intactos.
- **Uma correção por padrão, aplicada em todo o projeto.** Ao corrigir um tipo de problema, faça grep do mesmo padrão em todos os arquivos do escopo. Isso evita correção pontual.
- **Preservar semântica exata** na tradução de funções removidas:
  - `ereg`/`eregi` → `preg_match` com delimitador e escape corretos (`eregi` → flag `i`). Cuidado com o delimitador aparecendo no padrão e com classes POSIX.
  - `split` → `explode` se o padrão for literal; senão `preg_split`.
  - `each` → `foreach` ou `key()`+`current()`+`next()`, mantendo o ponteiro quando o código depende dele.
  - `create_function` → closure com as mesmas variáveis.
  - `preg_replace /e` → `preg_replace_callback`.
  - Construtor PHP 4 → `__construct`. Mantenha um método com o nome antigo que chama `__construct` se houver chamadas `parent::NomeClasse()` ou externas.
  - `magic_quotes`: remova as chamadas, mas **verifique se o código dependia do escape automático**. Se dependia, o escape tem de acontecer no ponto da query.
- **Null e tipos (8.0/8.1+)**: corrija na origem, inicializando variáveis e usando `?? ''` ou `?? null` quando o valor pode estar ausente, `isset()` antes de índices opcionais e casts explícitos onde o valor vem do banco ou do request. Não espalhe `(string)` às cegas: entenda o fluxo.
- **Propriedades dinâmicas (8.2+)**: prefira declarar as propriedades na classe. Use `#[\AllowDynamicProperties]` só em classes realmente dinâmicas (models genéricos, `stdClass`-like) e documente.
- **Interfaces internas (8.1+)**: adicione tipos de retorno compatíveis, ou `#[\ReturnTypeWillChange]` quando o código precisa continuar rodando também em versões antigas.
- **Bibliotecas de terceiros**: atualize para a versão compatível mais próxima, sem salto de major se não precisar. Se a API mudou, ajuste os pontos de chamada, ou mantenha um adaptador com a interface antiga. Nunca edite o `vendor/`: corrija via Composer ou com um patch documentado.
- **Não altere** encoding de arquivos, quebras de linha nem formatação de código não relacionado. Mantenha os diffs pequenos e legíveis.

Atualize a matriz do plano (coluna Status) à medida que avança.

## Etapa 4: Revisão

Faça uma segunda passada independente:
1. Rode o scanner de novo. Todo achado restante precisa estar corrigido ou justificado como falso positivo no plano.
2. Releia `references/version-changes.md` para os itens semânticos que regex não pega e confira os arquivos centrais.
3. Confirme que nenhuma assinatura pública, nome de função usado por outros módulos, URL ou nome de campo de formulário mudou sem necessidade.
4. Confirme que nenhuma consulta SQL mudou de resultado (escapes, charset, tipos retornados, `num_rows`, ordem de colunas em `fetch_array`).

Em projetos médios ou grandes, considere um subagente revisor que receba os diffs e o catálogo, **sem** as suas conclusões, para uma leitura não enviesada.

## Etapa 5: Testes

1. **Lint com o binário da versão-alvo** (obrigatório):
   ```
   php scripts/lint.php --php=<caminho-do-php-ALVO> <pasta>
   ```
   Se não houver binário de `ALVO` disponível, avise o usuário e use a versão mais próxima ≥ ALVO que existir. Diga explicitamente qual versão foi usada.
2. **Análise estática** (se disponível ou se o usuário permitir instalar): `phpcompatibility/php-compatibility` via PHPCS com `testVersion=ALVO-`, e PHPStan/Rector apenas em modo de **análise** (dry-run). Explique as limitações de cada ferramenta.
3. **Execução real**: se der para subir o sistema localmente na versão-alvo (`php -S`, XAMPP, Docker), abra os fluxos principais e acompanhe o log de erros com `error_reporting=E_ALL` e `display_errors` ligado **só no ambiente de teste**. Teste login e sessões, formulários principais, listagens, relatórios, PDFs, uploads e envios. Use um banco de **teste ou cópia**, nunca produção.
4. Lint ok **não** significa migração concluída. Tudo que não pôde ser executado entra em "pendente de validação manual".

## Etapa 6: Relatório

Crie `MIGRACAO-PHP-RELATORIO.md` com:
1. Versões (`ORIGEM` → `ALVO`) e binário usado nos testes.
2. Arquivos modificados, com um resumo do que mudou em cada um.
3. Funções e recursos obsoletos substituídos, no formato antigo → novo, com o motivo.
4. Problemas encontrados e soluções, com referência à matriz do plano.
5. Bibliotecas e extensões atualizadas, substituídas ou exigidas no servidor.
6. Testes executados e resultados **reais** (saída resumida do lint e do scanner).
7. Pendências e riscos residuais: o que depende de validação manual, o que não pôde ser inspecionado e situações que exigiriam mudar o banco (com a alternativa proposta).
8. Checklist de implantação: extensões, `php.ini` (`date.timezone`, `default_charset`, `session.*`, `upload_max_filesize`), crons e plano de reversão.

Termine no chat com um resumo curto (versões, quantidade de arquivos alterados, status do lint e principais pendências) e os links para o plano e o relatório.

## Arquivos desta skill

- `references/version-changes.md`: catálogo cumulativo de quebras e depreciações de 5.3 a 8.5. Leia as seções entre ORIGEM e ALVO.
- `references/mysql-compat.md`: estratégia para substituir `mysql_*` sem mudar consultas nem banco.
- `scripts/scan.php`: scanner de padrões por faixa de versão (`--from`, `--to`, `--detect`). Roda em PHP 5.3+.
- `scripts/lint.php`: `php -l` em todos os arquivos com o binário indicado.

Os scripts ficam no diretório desta skill. Chame-os pelo caminho absoluto, por exemplo `php "<dir-da-skill>/scripts/scan.php" ...`.

Quando houver dúvida sobre o comportamento de uma função numa versão específica, consulte o guia oficial de migração (`https://www.php.net/manual/en/migrationXY.php`, por exemplo `migration84`) e o `UPGRADING` da versão em vez de confiar na memória.
