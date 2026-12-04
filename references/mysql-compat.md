# Substituindo `mysql_*` sem mudar o banco nem as consultas

Objetivo: o sistema volta a rodar em PHP 7+ com **as mesmas consultas, as mesmas tabelas e colunas e os mesmos resultados**, e com o mínimo de arquivos tocados.

## 1. Escolha da estratégia

| Situação | Estratégia recomendada |
|---|---|
| Muitas chamadas `mysql_*` espalhadas (caso típico) | **Camada de compatibilidade**: um arquivo `includes/mysql_compat.php` que define funções com nomes próprios (`db_query`, `db_fetch_assoc`…) sobre mysqli. Depois, troque as chamadas com busca e substituição mecânica. |
| Pouquíssimas chamadas, ou uma classe de BD já centralizada | Converter direto para mysqli dentro da classe ou função central. |
| O sistema já tem PDO em parte | Manter o padrão dominante do projeto. Não misture sem motivo. |

**Não declare funções com o nome `mysql_*`** (ex.: `function mysql_query()`) como atalho. Funciona, mas esconde a migração, conflita se alguém instalar a extensão do PECL e confunde a manutenção. Se o usuário pedir explicitamente esse shim (para tocar zero arquivos), aceite: envolva cada declaração em `if (!function_exists('mysql_query'))` e documente no relatório.

Prefira **mysqli procedural ou OO** para manter a semântica (`num_rows`, `fetch_array` com `MYSQLI_BOTH`, `insert_id`, `affected_rows`). O PDO muda mais coisas: tipos retornados (8.1+), `rowCount` em SELECT e cursores.

## 2. Equivalências e armadilhas

| mysql_* | mysqli | Atenção |
|---|---|---|
| `mysql_connect($h,$u,$p)` | `mysqli_connect($h,$u,$p)` | O 4º parâmetro de mysql (`new_link`) **não** é o 4º de mysqli (`dbname`). Host com porta `"host:3306"` precisa ser separado no parâmetro `port`. Socket `"localhost:/tmp/mysql.sock"` vai no 6º parâmetro. |
| `mysql_pconnect` | `mysqli_connect('p:'.$h, …)` | |
| `mysql_select_db($db, $l)` | `mysqli_select_db($l, $db)` | **Ordem dos argumentos invertida em quase todas as funções**: o link vem primeiro no mysqli. |
| `mysql_query($sql, $l)` | `mysqli_query($l, $sql)` | Em mysql o link era opcional e usava a última conexão. Em mysqli ele é obrigatório. A camada deve guardar o último link (`$GLOBALS['__db_link']`) para manter o comportamento. |
| `mysql_fetch_array($r, MYSQL_ASSOC)` | `mysqli_fetch_array($r, MYSQLI_ASSOC)` | Mapeie as constantes `MYSQL_ASSOC`/`MYSQL_NUM`/`MYSQL_BOTH` para as `MYSQLI_*`. |
| `mysql_fetch_assoc/row/object` | `mysqli_fetch_assoc/row/object` | Ao fim dos resultados, mysqli retorna `null` e mysql retornava `false`. Laços `while ($x = …)` funcionam, mas `=== false` não. |
| `mysql_num_rows($r)` | `mysqli_num_rows($r)` | Se `$r` for `false` (query falhou), PHP 8 lança `TypeError`. Mantenha o fluxo antigo verificando antes. |
| `mysql_result($r, $row, $field)` | **Não existe**: emule | `mysqli_data_seek($r,$row)` + `fetch_array` + índice `$field` (aceita número ou nome, inclusive `tabela.coluna`). Depois do seek, restaure a posição se o código continuar iterando. |
| `mysql_real_escape_string($s, $l)` / `mysql_escape_string` | `mysqli_real_escape_string($l, $s)` | Exige link e um charset correto (ver §3). Se `$s` for `null`, converta para `''` (comportamento antigo). |
| `mysql_insert_id`, `mysql_affected_rows` | `mysqli_insert_id($l)`, `mysqli_affected_rows($l)` | |
| `mysql_error`, `mysql_errno` | `mysqli_error($l)`, `mysqli_errno($l)` | Se a **conexão** falhou, use `mysqli_connect_error()`/`mysqli_connect_errno()`. |
| `mysql_num_fields`, `mysql_field_name`, `mysql_field_type`, `mysql_field_len`, `mysql_fetch_field` | `mysqli_num_fields`, `mysqli_fetch_field_direct($r,$i)->name` / `->type` / `->length` | `field_type` retorna um número no mysqli e uma string no mysql. Mapeie se o código compara com `'string'`, `'int'` etc. |
| `mysql_free_result`, `mysql_close`, `mysql_data_seek`, `mysql_ping` | equivalentes mysqli | `mysqli_ping` é depreciado no 8.4: em ALVO ≥ 8.4, remova ou reconecte em caso de erro. |
| `mysql_list_tables`, `mysql_list_fields`, `mysql_db_query`, `mysql_tablename` | `SHOW TABLES` / `SHOW COLUMNS` / `select_db` + query | São só consultas de leitura de metadados e não alteram o banco. |
| `mysql_unbuffered_query` | `mysqli_query($l,$sql,MYSQLI_USE_RESULT)` | |
| `mysql_set_charset($c,$l)` | `mysqli_set_charset($l,$c)` | |

## 3. Charset (a maior fonte de "acentos quebrados")

- A extensão `mysql` não definia charset por padrão. A conexão usava o default do servidor (frequentemente `latin1`), mesmo quando os dados eram UTF-8 gravados "dentro" de colunas latin1.
- **Não chame `set_charset('utf8mb4')` por reflexo.** Primeiro descubra o que o código antigo fazia: procure `SET NAMES`, `mysql_set_charset` e `mysql_query("SET CHARACTER SET …")`. Reproduza exatamente:
  - Se havia `SET NAMES utf8` → `mysqli_set_charset($l, 'utf8')` (ou `utf8mb4` se as colunas forem utf8mb4).
  - Se não havia nada → descubra o charset efetivo com `SHOW VARIABLES LIKE 'character_set_client'` (consulta de leitura) num ambiente de teste e fixe esse mesmo valor. O motivo é que a configuração padrão do cliente mysqlnd pode diferir da antiga libmysql.
- Valide com uma página que exibe acentos gravados **antes** da migração e com um insert de teste em banco de teste.

## 4. Tratamento de erros (PHP 8.1+)

A partir do 8.1 o mysqli lança `mysqli_sql_exception`. Para **preservar o comportamento antigo** (query falha → `false` → o código testa e mostra ou loga o erro), chame na camada de conexão:

```php
mysqli_report(MYSQLI_REPORT_OFF); // preserva o contrato antigo: falha retorna false
```

Documente no relatório que isso **não oculta erros**: o código continua checando o retorno como antes. Se o código antigo não checava nada, avalie ligar exceções e tratá-las num handler global, e registre a decisão no plano.

## 5. Esqueleto da camada (adapte ao projeto, não copie cegamente)

```php
<?php
// includes/db_compat.php: substitui a antiga extensão mysql_* sobre mysqli.
// Não altera consultas nem o banco: apenas traduz as chamadas.

mysqli_report(MYSQLI_REPORT_OFF);

function db_link($link = null) {
    if ($link !== null) { return $link; }
    if (!isset($GLOBALS['__db_link'])) {
        trigger_error('Sem conexão com o banco', E_USER_WARNING);
        return null;
    }
    return $GLOBALS['__db_link'];
}

function db_connect($host, $user, $pass) {
    $port = null; $socket = null;
    if (strpos($host, ':') !== false) {
        list($host, $extra) = explode(':', $host, 2);
        if (ctype_digit($extra)) { $port = (int)$extra; } else { $socket = $extra; }
    }
    $link = mysqli_connect($host, $user, $pass, '', $port, $socket);
    if ($link) { $GLOBALS['__db_link'] = $link; }
    return $link;
}

function db_query($sql, $link = null)          { return mysqli_query(db_link($link), $sql); }
function db_escape($s, $link = null)           { return mysqli_real_escape_string(db_link($link), (string)$s); }
function db_num_rows($r)                       { return $r instanceof mysqli_result ? mysqli_num_rows($r) : false; }
function db_fetch_array($r, $t = MYSQLI_BOTH)  { return $r instanceof mysqli_result ? (mysqli_fetch_array($r, $t) ?? false) : false; }
function db_fetch_assoc($r)                    { return $r instanceof mysqli_result ? (mysqli_fetch_assoc($r) ?? false) : false; }
function db_result($r, $row, $field = 0) {
    if (!($r instanceof mysqli_result) || !mysqli_data_seek($r, $row)) { return false; }
    $data = mysqli_fetch_array($r, MYSQLI_BOTH);
    if (!$data) { return false; }
    if (is_string($field) && strpos($field, '.') !== false) { $field = substr($field, strrpos($field, '.') + 1); }
    return isset($data[$field]) ? $data[$field] : false;
}
// … insert_id, affected_rows, error, errno, num_fields, field_name, free_result, close
```

Observações:
- `?? false` preserva o `false` no fim do resultado, como a extensão mysql fazia. Exige PHP 7+, o que já é o caso aqui.
- Se o projeto rodar em PHP < 7 durante a transição, troque `??` por `isset()`/ternário.
- Faça a substituição mecânica com cuidado com a **ordem de argumentos** (`mysql_query($sql, $link)` → `db_query($sql, $link)` mantém a ordem antiga porque a camada é sua).

## 6. Segurança

Não "aproveite" para reescrever todas as queries com prepared statements: isso muda o código em centenas de pontos e foge do escopo. Porém:
- Se o sistema dependia de `magic_quotes_gpc` para escapar entrada, **o escape sumiu** com a migração. Nesses pontos, aplique `db_escape()` na concatenação existente (a consulta continua a mesma) e liste-os no relatório.
- Registre como **recomendação futura** (não implementada) a adoção de prepared statements.
