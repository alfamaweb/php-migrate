# Catálogo cumulativo de mudanças incompatíveis no PHP (5.3 → 8.5)

Percorra **todas** as seções com versão maior que ORIGEM e menor ou igual a ALVO. Uma versão herda as remoções de todas as anteriores, e uma depreciação de uma versão costuma virar remoção ou Error numa versão seguinte.

Legenda: **[R]** removido ou erro fatal · **[C]** comportamento mudou em silêncio · **[D]** depreciado (gera aviso e tende a ser removido depois).

Este catálogo é um guia de trabalho. Em caso de dúvida, confirme em `https://www.php.net/manual/en/migrationXY.php` e no `UPGRADING` da versão.

---

## 5.4
- [R] `register_globals`: variáveis de request não viram mais globais. Procure variáveis usadas sem definição que tenham o nome de campos de `$_GET`/`$_POST`/`$_COOKIE`/`$_SESSION`. Substitua por leitura explícita de `$_REQUEST`/`$_POST`… **no mesmo ponto**, preservando a precedência (`variables_order`).
- [R] `magic_quotes_gpc`, `magic_quotes_runtime`, `safe_mode`: código que confiava no escape automático fica vulnerável ou quebra SQL com aspas. Mova o escape para o ponto da query.
- [R] Passagem por referência no momento da chamada (`foo(&$x)`) é erro fatal. Remova o `&` da chamada; a declaração da função é que define a referência.
- [R] `session_register()`, `session_unregister()`, `session_is_registered()` → `$_SESSION['x']`.
- [R] `break $n` / `continue $n` com variável.
- [R] `define_syslog_variables()`, `import_request_variables()`.
- [C] `htmlspecialchars()`/`htmlentities()` passam a usar **UTF-8** como charset padrão. Num sistema em ISO-8859-1, string com acento retorna `""`. Passe o charset explicitamente: `htmlspecialchars($s, ENT_COMPAT, 'ISO-8859-1')`.
- [C] Conversão de array para string gera notice ("Array to string conversion").
- [C] Palavras reservadas novas: `trait`, `callable`, `insteadof`.

## 5.5
- [D] Extensão `mysql` (removida no 7.0).
- [D] Modificador `/e` em `preg_replace` (removido no 7.0).
- [D] `mcrypt_cbc/cfb/ecb/ofb`.
- [C] `pack()`/`unpack()` com `a`/`A`/`Z` mudaram.

## 5.6
- [D] `$HTTP_RAW_POST_DATA` / `always_populate_raw_post_data` → `file_get_contents('php://input')`.
- [C] `json_decode` rejeita variantes não-minúsculas de `true`/`false`/`null`.
- [C] Verificação de certificado SSL/TLS ligada por padrão em streams (`file_get_contents('https://…')`, `fsockopen ssl://`). Integrações com certificado inválido passam a falhar, então documente o caso e **não** desligue a verificação sem decisão do usuário.

## 7.0
- [R] Funções `mysql_*` → mysqli ou PDO (ver `mysql-compat.md`).
- [R] `ereg`, `eregi`, `ereg_replace`, `eregi_replace`, `split`, `spliti`, `sql_regcase` → `preg_*`.
- [R] `preg_replace` com `/e` → `preg_replace_callback`.
- [R] `mssql_*`, `sybase_*` → `sqlsrv`/PDO_SQLSRV/PDO_DBLIB.
- [R] `call_user_method()`, `call_user_method_array()` → `call_user_func([$obj,'m'])`.
- [R] `set_magic_quotes_runtime()`, `magic_quotes_runtime()`, `set_socket_blocking()` → `stream_set_blocking()`, `dl()` em SAPI web, `datefmt_set_timezone_id()`, `mcrypt_generic_end()`, `mcrypt_ecb()` etc.
- [R] Tags ASP `<% %>` e `<script language="php">`.
- [R] `$x = &new Classe` é erro de parse.
- [R] Atribuir `new` por referência; `switch` com mais de um `default`; parâmetros com nome repetido.
- [R] `$HTTP_RAW_POST_DATA`.
- [C] **Sintaxe uniforme de variáveis**: `$$foo['bar']` agora é `($$foo)['bar']` (antes era `${$foo['bar']}`). `$obj->$prop['x']()` e `Classe::$m['x']()` também mudaram. Reescreva com chaves explícitas.
- [C] `list()` não atribui mais em ordem reversa, `list()` vazio é erro e `list()` não desempacota strings.
- [C] `foreach` não move mais o ponteiro interno do array e itera sobre uma cópia quando é por valor.
- [C] `global` aceita só variáveis simples (`global $$x` funciona, `global $$x->y` não).
- [C] Strings hexadecimais (`"0x1A"`) não são mais numéricas.
- [C] Deslocamento de bits negativo → `ArithmeticError`. `%` por zero → `DivisionByZeroError`.
- [C] `func_get_args()` retorna os valores **atuais** dos parâmetros.
- [C] Erros fatais viram `Error` (capturável por `Throwable`, mas não por `catch (Exception $e)`).
- [D] Construtores no estilo PHP 4 (método com o nome da classe).
- [D] Chamada estática de método não estático.
- [C] Palavras reservadas como nome de classe: `int`, `float`, `bool`, `string`, `true`, `false`, `null`, `resource`, `object`, `mixed`, `numeric`. Classes chamadas `String`, `Object` ou `Resource` quebram.

## 7.1
- [R] Chamar função **de usuário** com argumentos a menos lança `ArgumentCountError` (antes era warning).
- [R] Atribuir a `$this`; usar `[]` em string (`$s[] = 'x'`) é erro fatal.
- [C] Aritmética com string não numérica gera warning ("A non-numeric value"). Com string só parcialmente numérica, gera notice.
- [C] `rand()`/`srand()` viram alias de `mt_rand()`/`mt_srand()` (sequência diferente para a mesma semente).
- [C] `DateTime` inclui microssegundos, então `new DateTime() == new DateTime()` costuma ser falso.
- [D] Extensão `mcrypt` (removida no 7.2) → `openssl_*` ou `sodium_*`. **Atenção**: dado cifrado com mcrypt precisa de compatibilidade de algoritmo, modo e padding (mcrypt usa zero-padding, enquanto o openssl usa PKCS7 por padrão). Use `OPENSSL_ZERO_PADDING` com padding manual para conseguir ler dados antigos.
- [C] Palavras reservadas: `void`, `iterable`.

## 7.2
- [R] Extensão `mcrypt` removida do core.
- [C] `count()` sobre algo não contável (null, escalar, objeto sem `Countable`) gera warning. No 8.0 vira `TypeError`.
- [C] Constante indefinida (string sem aspas, como `$a[chave]`) gera warning. No 8.0 vira `Error`. Coloque aspas: `$a['chave']`.
- [C] `object` vira palavra reservada.
- [C] `get_class(null)` emite warning.
- [D] `create_function()` → closure.
- [D] `each()` → `foreach`.
- [D] `__autoload()` → `spl_autoload_register()`.
- [D] `parse_str()` sem o segundo argumento.
- [D] `assert()` com string, `$php_errormsg`, `(unset)`, `read_exif_data()`, `gmp_random()`, `mbstring.func_overload`.

## 7.3
- [C] `compact()` com variável indefinida gera notice.
- [C] `continue` dentro de `switch` gera warning ("did you mean break?").
- [C] Heredoc/nowdoc: o marcador de fechamento pode ser indentado, e conteúdo que tenha o marcador no meio de uma linha quebra.
- [D] Constantes case-insensitive (`define('X', 1, true)`).
- [D] Agulha não-string em `strpos`, `strstr`, `str_replace`…
- [D] `image2wbmp()`, `FILTER_FLAG_SCHEME_REQUIRED`, `FILTER_FLAG_HOST_REQUIRED`.
- [C] PCRE2: alguns padrões que o PCRE1 tolerava (como `-` ambíguo em classe `[\w-.]`) passam a ser erro. Teste os regex.

## 7.4
- [D] Acesso com chaves: `$str{0}` e `$arr{1}` (removido no 8.0) → `$str[0]`.
- [D] Ternário aninhado sem parênteses (`a ? b : c ? d : e`) (fatal no 8.0).
- [D] `(real)`, `is_real()`, `get_magic_quotes_gpc()`/`get_magic_quotes_runtime()` (removidos no 8.0), `array_key_exists()` sobre objeto, `money_format()`, `convert_cyr_string()`, `hebrevc()`, `restore_include_path()`, `ezmlm_send()`, `implode($array, $glue)` com ordem invertida, `allow_url_include`.
- [C] Acessar índice de `null`, `bool` ou `int` (`$x['a']` com `$x = null`) gera notice. No 8.0 vira warning.
- [C] `parent::` em classe sem pai é erro de compilação.

## 8.0 (a versão que mais quebra)
**Removido / Error:**
- Tudo que foi depreciado no 7.x: `create_function`, `each`, `__autoload`, `money_format`, `get_magic_quotes_*`, `convert_cyr_string`, `hebrevc`, `restore_include_path`, `ezmlm_send`, `(real)`, `(unset)`, `$php_errormsg`, `$str{0}`, ternário aninhado sem parênteses, `define(..., true)`, `image2wbmp`, `mbstring.func_overload`, `implode` com ordem legada, `array_key_exists` sobre objeto.
- Construtor PHP 4 **não é mais construtor**: o método vira um método comum e a classe fica sem inicialização (o bug é silencioso, não há erro).
- Constante indefinida → `Error`.
- Funções nativas com tipo de argumento inválido lançam `TypeError`/`ValueError` (antes retornavam null com warning). Exemplos: `strlen([])`, `count(null)`, `array_merge(null)`, `in_array('x', null)`, `implode(',', null)`, `array_keys(false)`.
- `count()` sobre não contável → `TypeError`. Use `is_countable($x) ? count($x) : 0` **quando** null for um valor esperado.
- Aritmética e operador bitwise sobre array, resource ou objeto → `TypeError`.
- `/` e `%` por zero → `DivisionByZeroError`.
- Parâmetro obrigatório depois de opcional é depreciado (`function f($a = 1, $b)`).
- Chamada estática de método não estático → `Error`.
- `@` não suprime mais erros fatais. Handlers com `if (error_reporting() == 0)` precisam ser revistos.

**Comportamento mudou em silêncio:**
- **Comparação string × número**: `0 == "abc"` agora é `false` (antes `true`), `"1" == "01"` continua `true` e `"abc" == 0` também é `false`. Revise `switch` com números e strings, `in_array`/`array_search` sem strict e comparações com campos vindos do banco ou de formulário.
- Strings numéricas com espaço no final agora são numéricas. `"123abc"` gera warning "A non-numeric value" em aritmética.
- Precedência: `"Total: " . $a + $b` agora é `"Total: " . ($a + $b)`.
- `error_reporting` padrão passa a `E_ALL` e `display_startup_errors` vem ligado. Notices aparecem onde antes não apareciam.
- Muitos notices viraram warnings: "Undefined variable", "Undefined array key", "Attempt to read property on null".
- **Resources viraram objetos**: `curl_init` (CurlHandle), `imagecreate*` (GdImage), `xml_parser_create`, `openssl_*`, `socket_create`, `msg_*`, `shmop`, `inflate/deflate`. Código com `is_resource($ch)` passa a dar `false`: troque por `$ch !== false` ou `instanceof`. `curl_close` e `imagedestroy` deixam de ter efeito prático.
- Ordenação estável (`sort`/`usort`). Callbacks de `usort` que retornam `bool` geram depreciação. Retorne `<=>`.
- `match`, `mixed`, `static` (como tipo de retorno) e `never` (8.1) viram reservadas. Funções ou constantes chamadas `match` quebram.
- Métodos privados não aplicam mais regras de herança. Assinaturas abstratas e de traits passam a ser verificadas.
- `libxml_disable_entity_loader` depreciado.
- `ReflectionParameter::getClass()` depreciado.
- Um `__toString()` sem tipo de retorno implementa `Stringable` automaticamente.

## 8.1
- [D] **Passar `null` para parâmetro não-nulável de função nativa**: `strlen(null)`, `trim(null)`, `str_replace(..., null)`, `htmlspecialchars(null)`, `strtotime(null)`, `explode(',', null)`, `number_format(null)` etc. É o deprecation mais frequente em sistemas legados. Corrija na origem (`?? ''`) ou garanta o tipo; não use `@`.
- [C] **mysqli lança exceções por padrão** (`MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT`). Código que fazia `if (!$res) { echo mysqli_error(); }` passa a receber `mysqli_sql_exception` não tratada. Decida conscientemente: ou mantenha o fluxo antigo com `mysqli_report(MYSQLI_REPORT_OFF)` **no ponto de conexão** (documente: isso preserva o tratamento original, não esconde erro), ou adapte o tratamento.
- [C] **PDO MySQL e SQLite** retornam `int`/`float` nativos para colunas numéricas, mesmo com prepares emulados. Comparações `=== '1'` e concatenações com casas decimais podem mudar. Para manter strings, use `PDO::ATTR_STRINGIFY_FETCHES => true`.
- [D] Métodos de interfaces internas sem tipo de retorno (`ArrayAccess::offsetGet`, `Iterator::current`, `Countable::count`, `JsonSerializable::jsonSerialize`, `IteratorAggregate::getIterator`) → adicione o tipo ou `#[\ReturnTypeWillChange]`.
- [D] `Serializable` sem `__serialize`/`__unserialize`.
- [D] Conversão implícita de float com parte fracionária para int (como chave de array ou em `%`).
- [D] Autovivificação de `false` (`$x = false; $x[] = 1;`).
- [D] `strftime()`/`gmstrftime()` → `IntlDateFormatter` ou `date()` com tabela de meses em português. Preserve o idioma de saída.
- [D] `date_sunrise`/`date_sunset`, `mhash*`, `odbc_result_all`, `FILTER_SANITIZE_STRING`/`FILTER_SANITIZE_STRIPPED` (substitua por `htmlspecialchars`/`strip_tags` conforme o uso real), `key()`/`current()`/`next()`/`reset()`/`end()` sobre objetos, `$GLOBALS` sendo sobrescrito inteiro.
- [C] `htmlspecialchars`/`htmlentities` passam a usar `ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401` por padrão: aspas simples agora são escapadas.
- [C] Resources viraram objetos também em `finfo`, `imap`, `ftp`, `ldap`, `pgsql`, `pspell`.
- [C] `$_FILES` ganha a chave `full_path`.
- [C] Palavras reservadas: `enum`, `readonly`, `never`.

## 8.2
- [D] **Propriedades dinâmicas** (atribuir propriedade não declarada) em classes que não são `stdClass`. Declare a propriedade ou use `#[\AllowDynamicProperties]`. Classes com `__get`/`__set` não são afetadas.
- [D] `utf8_encode()`/`utf8_decode()` → `mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1')` e o inverso. São equivalentes exatos para Latin-1.
- [D] Interpolação `"${var}"` e `"${expr}"` → `"{$var}"`.
- [D] Callables parcialmente suportados: `"self::metodo"`, `"parent::metodo"`, `"static::metodo"`, `["self", "m"]`, `[new X, "parent::m"]`.
- [D] mbstring com `QPrint`, `Base64`, `Uuencode` e `HTML-ENTITIES`.
- [C] `strtolower`, `strtoupper`, `lcfirst`, `ucfirst` e `ucwords` deixam de respeitar o locale e funcionam só em ASCII. Código com `setlocale` + `strtoupper` em acentos muda de resultado: use `mb_strtoupper`.
- [C] `str_split('')` retorna `[]` em vez de `['']`.
- [C] `ksort`/`krsort` com `SORT_REGULAR` comparam chaves numéricas como no PHP 8.
- [C] `var_export` de objetos usa o nome de classe totalmente qualificado.

## 8.3
- [D] `get_class()` e `get_parent_class()` sem argumentos → `static::class` / `get_parent_class($this)`.
- [D] `assert_options()` e as INIs `assert.*`.
- [D] `++`/`--` em string vazia ou não alfanumérica, e `--` em null (que não tem efeito). Use `str_increment()` quando o uso for intencional.
- [D] `mt_srand(…, MT_RAND_PHP)`, `ldap_connect` com 2 argumentos, `SQLite3` com warnings (prefira exceções).
- [C] `range()` lança `ValueError`/`TypeError` para passo inválido, e strings numéricas viram números.
- [C] `number_format()` aceita casas negativas. `unserialize()` emite `E_WARNING` em vez de `E_NOTICE` para dados inválidos.
- [C] Constantes de classe com tipo e `#[\Override]` disponíveis (sem quebra).
- [C] `proc_get_status()` repetido retorna o mesmo exit code.

## 8.4
- [D] **Tipo implicitamente nulável**: `function f(Tipo $x = null)` → `function f(?Tipo $x = null)`. Aparece muito em bibliotecas.
- [D] `trigger_error(..., E_USER_ERROR)` → lance uma exceção ou use `exit` após registrar o erro.
- [D] Constante `E_STRICT`. `error_reporting(E_ALL | E_STRICT)` continua funcionando, mas emite aviso.
- [D] `mysqli_ping()`, `mysqli_kill()`, `mysqli_refresh()` e o parâmetro `$mode` de `mysqli_store_result()`.
- [D] `session_set_save_handler()` com mais de 2 argumentos → passe um objeto `SessionHandlerInterface`. As INIs `session.sid_length` e `session.sid_bits_per_character` também foram depreciadas.
- [D] `lcg_value()` → `random_int`/`mt_rand`.
- [D] Confiar no valor padrão do parâmetro `$escape` de `fgetcsv`/`str_getcsv`/`fputcsv`/`SplFileObject::*csv` (passe-o explicitamente). Confirme no UPGRADING 8.4.
- [D] `_` como nome de classe. `CURLOPT_BINARYTRANSFER`, `DOMImplementation::getFeature()` (removido) e `xml_set_object()`.
- [R] Extensões **removidas do core e movidas para o PECL**: `imap`, `oci8`, `pdo_oci`, `pspell`. Se o sistema usa `imap_*`, o servidor precisa da extensão do PECL, ou o código precisa trocar para uma biblioteca (por exemplo webklex/php-imap).
- [C] `round()` valida o modo. `exit()`/`die()` passam a ser funções de verdade (`exit` com tipo inválido lança `TypeError`).
- [C] `DateTime::createFromFormat` e afins ficaram mais estritos em alguns formatos. Teste os parse de datas.

## 8.5
Versão recente: **confirme cada item no `UPGRADING` 8.5 e no guia de migração oficial antes de aplicar.**
- [D] Operador de crase `` `cmd` `` → `shell_exec()`.
- [D] Casts não canônicos: `(boolean)`, `(integer)`, `(double)`, `(binary)` → `(bool)`, `(int)`, `(float)`, `(string)`.
- [D] `case X;` (ponto e vírgula no lugar de dois-pontos em `switch`).
- [D] `null` como chave de array ou em `array_key_exists`. Use `''` explicitamente se for intencional.
- [D] `curl_close()`, `curl_share_close()`, `finfo_close()`, `imagedestroy()`, `xml_parser_free()` (já não tinham efeito desde 8.0) → basta remover a chamada.
- [D] `$http_response_header` → `http_get_last_response_headers()`.
- [D] `__sleep()`/`__wakeup()` (soft-deprecated) → `__serialize()`/`__unserialize()`.
- [C] A INI `disable_classes` foi removida. Verifique também outras INIs e constantes listadas como removidas no UPGRADING.

---

## Checklist semântico (o que o regex não pega)

Percorra estes pontos manualmente nos arquivos centrais e nos fluxos críticos:
- [ ] Variáveis que vinham de `register_globals` (≤5.3).
- [ ] Charset de `htmlspecialchars`/`htmlentities` num sistema que não é UTF-8 (5.4+).
- [ ] Construtores PHP 4 que deixaram de rodar e chamadas `parent::NomeDaClasse()` (8.0).
- [ ] `switch`, `in_array` e `==` misturando números e strings (8.0).
- [ ] Concatenação misturada com `+`/`-` sem parênteses (8.0).
- [ ] `is_resource()` sobre handles de curl, gd, xml ou socket (8.0+).
- [ ] `count()`, `implode()`, `array_*` e `in_array()` recebendo `null` vindo do banco ou de um request vazio (8.0).
- [ ] Funções nativas de string e data recebendo `null` (8.1).
- [ ] Tratamento de erro do mysqli e tipos de retorno do PDO (8.1).
- [ ] Classes atribuindo propriedades não declaradas (8.2).
- [ ] `strtoupper`/`ucfirst` com acentos (8.2).
- [ ] Parâmetros `Tipo $x = null` (8.4).
- [ ] `strftime` com locale pt_BR → saída equivalente em português (8.1+).
- [ ] Criptografia legada (mcrypt, `crypt` com salt antigo, `md5` de senha): **preserve a compatibilidade de verificação** das senhas e dos dados já gravados, nunca invalide os existentes.
