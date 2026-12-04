# php-migrate

Skill do Claude Code para migrar sistemas ou arquivos PHP legados (PHP 4, 5.x ou 7.x) para a versão do PHP que o usuário indicar (8.1, 8.2, 8.3, 8.4, 8.5…). O banco de dados, as regras de negócio e o comportamento do sistema são preservados.

## Instalação

Clone o repositório na pasta de skills pessoais do Claude Code:

```powershell
git clone https://github.com/alfamaweb/php-migrate.git "$env:USERPROFILE\.claude\skills\php-migrate"
```

No macOS ou Linux:

```bash
git clone https://github.com/alfamaweb/php-migrate.git ~/.claude/skills/php-migrate
```

Para usar a skill num projeto específico, clone em `<projeto>/.claude/skills/php-migrate`.

## Uso

No Claude Code, dentro da pasta do sistema:

```
/php-migrate
```

ou, informando os dados de uma vez:

```
/php-migrate C:\xampp\htdocs\meu-sistema de PHP 5.3 para PHP 8.4
```

A skill pergunta o que faltar (versão-alvo, versão de origem, modo de execução e escopo) e segue estas etapas:

1. **Diagnóstico**: inventário do projeto, dependências e varredura automática.
2. **Plano**: cria `MIGRACAO-PHP-PLANO.md` com a matriz de problemas por gravidade.
3. **Migração**: implementa as correções. No modo "só diagnóstico e plano", para antes desta etapa e espera aprovação.
4. **Revisão**: segunda passada para pegar o que escapou.
5. **Testes**: `php -l` com o binário da versão-alvo e testes do sistema rodando, sempre em banco de teste.
6. **Relatório**: cria `MIGRACAO-PHP-RELATORIO.md`.

## Regras principais

- O banco de dados **não é alterado**: nem estrutura, nem dados, nem migrations.
- Funcionalidades, layout, rotas e regras de negócio são preservados.
- Os erros são corrigidos na causa. Nada de esconder com `@` ou desligando `display_errors`.
- Os relatórios separam o que foi inspecionado, o que foi testado e o que precisa de validação manual.

## Estrutura

| Arquivo | Função |
|---|---|
| `SKILL.md` | Instruções da skill |
| `references/version-changes.md` | Catálogo cumulativo de quebras e depreciações, de 5.4 a 8.5 |
| `references/mysql-compat.md` | Como substituir `mysql_*` por mysqli sem alterar consultas nem banco |
| `scripts/scan.php` | Varredura por faixa de versão (`--from`, `--to`) e detecção da versão de origem (`--detect`). Roda em PHP 5.3+ |
| `scripts/lint.php` | `php -l` em todos os arquivos com o binário PHP indicado |

Os scripts também funcionam sem o Claude:

```powershell
php scripts/scan.php --detect C:\caminho\do\sistema
php scripts/scan.php --from=5.3 --to=8.4 C:\caminho\do\sistema > scan.md
php scripts/lint.php --php=C:\xampp\php\php.exe C:\caminho\do\sistema
```

> Os itens do PHP 8.5 no catálogo devem ser confirmados no `UPGRADING` oficial da versão.
