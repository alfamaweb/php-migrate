<?php
/**
 * scan.php: varredura heurística de incompatibilidades PHP entre duas versões.
 * Compatível com PHP 5.3+ (para rodar até em servidores antigos).
 *
 * Uso:
 *   php scan.php --from=5.3 --to=8.3 <pasta-ou-arquivo> [--all] [--max=50]
 *   php scan.php --detect <pasta>          (estima a versão de origem)
 *
 * Opções:
 *   --all      inclui vendor/, node_modules/ e afins (por padrão são ignorados)
 *   --max=N    máximo de ocorrências listadas por regra (padrão 50)
 *
 * Saída em Markdown. São CANDIDATOS: revise cada um no código real.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('memory_limit', '512M');

$opts = array('from' => null, 'to' => null, 'detect' => false, 'all' => false, 'max' => 50);
$paths = array();
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(from|to|max)=(.+)$/', $arg, $m)) { $opts[$m[1]] = $m[2]; }
    elseif ($arg === '--detect') { $opts['detect'] = true; }
    elseif ($arg === '--all') { $opts['all'] = true; }
    elseif ($arg === '-h' || $arg === '--help') { usage(0); }
    else { $paths[] = $arg; }
}
if (!$paths) { usage(1); }
if (!$opts['detect'] && (!$opts['from'] || !$opts['to'])) { usage(1); }

function usage($code) {
    fwrite(STDERR, "Uso: php scan.php --from=5.3 --to=8.3 <pasta> [--all] [--max=50]\n     php scan.php --detect <pasta>\n");
    exit($code);
}

// ---------------------------------------------------------------- arquivos
$exts = array('php', 'inc', 'phtml', 'php3', 'php4', 'php5', 'module', 'class');
$skipDirs = array('vendor', 'node_modules', '.git', '.svn', '.idea', 'bower_components');

function collect_files($paths, $exts, $skipDirs, $all) {
    $files = array();
    foreach ($paths as $p) {
        if (is_file($p)) { $files[] = $p; continue; }
        if (!is_dir($p)) { fwrite(STDERR, "Ignorado (não encontrado): $p\n"); continue; }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $f) {
            $path = $f->getPathname();
            if (!$all) {
                $parts = preg_split('#[\\\\/]#', $path);
                if (array_intersect($parts, $skipDirs)) { continue; }
            }
            if ($f->isFile() && in_array(strtolower($f->getExtension()), $exts)) { $files[] = $path; }
        }
    }
    sort($files);
    return $files;
}

$files = collect_files($paths, $exts, $skipDirs, $opts['all']);

/** Retorna as linhas do arquivo com comentários de bloco e de linha apagados (heurístico). */
function code_lines($file) {
    $src = @file_get_contents($file);
    if ($src === false) { return array(); }
    $lines = preg_split('/\r\n|\r|\n/', $src);
    $out = array();
    $inBlock = false;
    foreach ($lines as $i => $line) {
        $l = $line;
        if ($inBlock) {
            $end = strpos($l, '*/');
            if ($end === false) { $out[$i + 1] = ''; continue; }
            $l = substr($l, $end + 2);
            $inBlock = false;
        }
        // remove /* ... */ na mesma linha e detecta abertura de bloco
        $l = preg_replace('#/\*.*?\*/#', '', $l);
        $start = strpos($l, '/*');
        if ($start !== false && !preg_match('#[\'"][^\'"]*/\*#', $l)) {
            $l = substr($l, 0, $start);
            $inBlock = true;
        }
        if (preg_match('#^\s*(//|\#)#', $l)) { $l = ''; }
        $out[$i + 1] = $l;
    }
    return $out;
}

// ---------------------------------------------------------------- modo --detect
if ($opts['detect']) {
    $signals = array(
        'mysql_*'                      => array('/\bmysql_\w+\s*\(/i', '< 7.0'),
        'ereg/split'                   => array('/(?<![\w>:$])(eregi?|eregi?_replace|spliti?)\s*\(/i', '< 7.0'),
        'magic_quotes / register_glob' => array('/get_magic_quotes_gpc|register_globals|session_register\s*\(/i', '<= 5.3 (provável)'),
        'call-time pass-by-ref'        => array('/\b(?!array\b|list\b|use\b|function\b|foreach\b)\w+\s*\((?:[^()]*,\s*)?&\s*\$\w+/', '<= 5.3'),
        'array curto []'               => array('/=\s*\[\s*([\'"\]\d$])/', '>= 5.4'),
        'operador ??'                  => array('/\?\?(?!=)/', '>= 7.0'),
        'tipos escalares / retorno'    => array('/function\s+\w+\s*\([^)]*\b(int|string|bool|float)\s+\$|\)\s*:\s*\??(int|string|bool|array|void)\b/', '>= 7.0'),
        'nullsafe ?-> / match'         => array('/\?->|\bmatch\s*\(.*\)\s*\{/', '>= 8.0'),
        'enum / readonly'              => array('/^\s*enum\s+\w+|\breadonly\s+(public|protected|private|class)/', '>= 8.1'),
    );
    $counts = array();
    foreach ($signals as $k => $s) { $counts[$k] = 0; }
    $ctor = 0;
    foreach ($files as $f) {
        $lines = code_lines($f);
        $joined = implode("\n", $lines);
        foreach ($signals as $k => $s) { $counts[$k] += preg_match_all($s[0] . 'm', $joined, $mm); }
        if (preg_match_all('/\bclass\s+(\w+)/i', $joined, $cm)) {
            foreach ($cm[1] as $cls) {
                if (preg_match('/function\s+' . preg_quote($cls, '/') . '\s*\(/i', $joined)) { $ctor++; }
            }
        }
    }
    echo "# Detecção da versão de origem\n\nArquivos analisados: " . count($files) . "\n\n";
    foreach ($paths as $p) {
        $cj = rtrim($p, '/\\') . DIRECTORY_SEPARATOR . 'composer.json';
        if (is_file($cj)) {
            $j = json_decode(file_get_contents($cj), true);
            if (isset($j['require']['php'])) { echo "- composer.json `require.php`: **" . $j['require']['php'] . "**\n"; }
            if (isset($j['config']['platform']['php'])) { echo "- composer.json `config.platform.php`: **" . $j['config']['platform']['php'] . "**\n"; }
        }
    }
    echo "\n| Indício | Ocorrências | Sugere |\n|---|---|---|\n";
    foreach ($signals as $k => $s) { echo "| $k | {$counts[$k]} | {$s[1]} |\n"; }
    echo "| construtor estilo PHP 4 | $ctor | < 8.0 (provável 4/5.x) |\n";
    echo "\nUse os indícios para estimar a versão. Confirme com o usuário.\n";
    exit(0);
}

// ---------------------------------------------------------------- regras
// version: versão a partir da qual o item quebra/deprecia (incluído se from < version <= to)
// tipo: R = removido/erro, C = comportamento mudou, D = depreciado
$rules = array(
    // 5.4
    array('5.4', 'R', 'Passagem por referência na chamada (foo(&$x))', '/\b(?!array\b|list\b|use\b|function\b|foreach\b|fn\b)\w+\s*\((?:[^()]*,\s*)?&\s*\$\w+/', 'Remova o & da chamada; só a declaração define referência.'),
    array('5.4', 'R', 'session_register/unregister/is_registered', '/\bsession_(register|unregister|is_registered)\s*\(/i', 'Use $_SESSION[\'x\'].'),
    array('5.4', 'R', 'import_request_variables / define_syslog_variables', '/\b(import_request_variables|define_syslog_variables)\s*\(/i', 'Ler $_GET/$_POST explicitamente.'),
    array('5.4', 'C', 'htmlspecialchars/htmlentities sem charset (padrão virou UTF-8)', '/\bhtml(specialchars|entities)\s*\(\s*[^,()]+(\([^()]*\))?[^,()]*\)/i', 'Se o sistema não é UTF-8, passe flags e charset explícitos.'),
    array('5.4', 'R', 'magic_quotes / safe_mode / register_globals (ini)', '/\b(magic_quotes_gpc|magic_quotes_runtime|safe_mode|register_globals)\b/i', 'Remova a dependência; mova o escape para o ponto da query.'),
    // 5.6
    array('5.6', 'D', '$HTTP_RAW_POST_DATA', '/\$HTTP_RAW_POST_DATA\b/', 'file_get_contents(\'php://input\').'),
    // 7.0
    array('7.0', 'R', 'Extensão mysql_* removida', '/\bmysql_\w+\s*\(/i', 'mysqli/PDO via camada de compatibilidade (references/mysql-compat.md).'),
    array('7.0', 'R', 'ereg/eregi/split/spliti/sql_regcase removidos', '/(?<![\w>:$\\\\])(eregi?|eregi?_replace|spliti?|sql_regcase)\s*\(/i', 'preg_match/preg_replace/explode/preg_split com semântica equivalente.'),
    array('7.0', 'R', 'preg_replace com modificador /e', '/preg_replace\s*\(\s*([\'"])([^\w\s\\\\]).*?\2[imsxuUXJAD]*e[imsxuUXJAD]*\1/', 'preg_replace_callback.'),
    array('7.0', 'R', 'mssql_* / sybase_* removidos', '/\b(mssql|sybase)_\w+\s*\(/i', 'sqlsrv / PDO_SQLSRV / PDO_DBLIB.'),
    array('7.0', 'R', 'call_user_method / set_magic_quotes_runtime / set_socket_blocking', '/\b(call_user_method(_array)?|set_magic_quotes_runtime|magic_quotes_runtime|set_socket_blocking|datefmt_set_timezone_id)\s*\(/i', 'call_user_func / remover / stream_set_blocking.'),
    array('7.0', 'R', 'Tags ASP ou <script language="php">', '/^\s*<%|<script\s+language\s*=\s*["\']?php/i', 'Use <?php.'),
    array('7.0', 'R', 'Atribuição de new por referência (=& new)', '/=\s*&\s*new\b/i', 'Remova o &.'),
    array('7.0', 'C', 'Variável variável com índice ($$a[\'x\']) mudou de semântica', '/\$\$\w+\s*\[/', 'Use ${$a[\'x\']} ou ($$a)[\'x\'] conforme a intenção original.'),
    array('7.0', 'C', 'Classe com nome reservado (String, Object, Resource, Int…)', '/\b(class|interface|trait)\s+(String|Object|Resource|Int|Float|Bool|Mixed|Numeric|Iterable|Void|Null|True|False)\b/i', 'Renomeie a classe e todas as referências.'),
    array('7.0', 'C', 'list() — ordem de atribuição / list() em string', '/\blist\s*\(/i', 'Verifique se depende de ordem reversa ou de desempacotar string.'),
    // 7.1
    array('7.1', 'C', 'rand()/srand() agora alias de mt_rand (sequência diferente com semente)', '/(?<![\w>:])srand\s*\(/i', 'Verifique se o código depende de sequência reprodutível.'),
    // 7.2
    array('7.2', 'R', 'mcrypt_* removido', '/\bmcrypt_\w+\s*\(/i', 'openssl_* com compatibilidade de padding para dados existentes.'),
    array('7.2', 'D', 'create_function()', '/\bcreate_function\s*\(/i', 'Closure.'),
    array('7.2', 'D', 'each()', '/(?<![\w>:$\\\\])each\s*\(/i', 'foreach ou key()/current()/next().'),
    array('7.2', 'D', '__autoload()', '/function\s+__autoload\s*\(/i', 'spl_autoload_register.'),
    array('7.2', 'D', 'parse_str() sem 2º argumento', '/\bparse_str\s*\(\s*[^,()]+(\([^()]*\))?\s*\)/i', 'parse_str($s, $arr) e extrair as variáveis usadas.'),
    array('7.2', 'D', 'Cast (unset)', '/\(\s*unset\s*\)/i', 'Atribua null.'),
    array('7.2', 'C', 'Índice de array sem aspas (constante indefinida)', '/\$\w+\s*\[\s*(?!true\b|false\b|null\b)[a-z_][a-z0-9_]*\s*\]/', 'Coloque aspas: $a[\'chave\'] (Error no 8.0). Ignore se for constante definida.'),
    // 7.3
    array('7.3', 'D', 'define() case-insensitive', '/\bdefine\s*\([^;]*,\s*true\s*\)/i', 'Remova o 3º argumento e padronize o nome.'),
    array('7.3', 'C', 'continue dentro de switch', '/\bcontinue\s*;/', 'Se estiver dentro de switch, use break/continue 2 conforme intenção.'),
    // 7.4
    array('7.4', 'D', 'Acesso com chaves $str{0}', '/\$\w+(->\w+)*\{\s*(\$\w+|\d+|[\'"][^\'"]*[\'"])\s*\}/', '$str[0].'),
    array('7.4', 'D', 'get_magic_quotes_gpc/runtime', '/\bget_magic_quotes_(gpc|runtime)\s*\(/i', 'Remova (sempre false desde 5.4); confira se havia stripslashes condicional.'),
    array('7.4', 'D', 'money_format/convert_cyr_string/hebrevc/restore_include_path/ezmlm_send/is_real', '/\b(money_format|convert_cyr_string|hebrevc|restore_include_path|ezmlm_send|is_real)\s*\(/i', 'NumberFormatter / number_format; mb_convert_encoding; set_include_path; is_float.'),
    array('7.4', 'D', 'Cast (real)', '/\(\s*real\s*\)/i', '(float).'),
    array('7.4', 'D', 'Ternário aninhado sem parênteses', '/\?[^:;?()]+:[^;?()]+\?[^:;()]+:/', 'Adicione parênteses preservando a associatividade antiga (à esquerda).'),
    array('7.4', 'D', 'implode()/join() possivelmente com ordem invertida', '/\b(implode|join)\s*\(\s*\$\w+\s*,\s*[\'"]/i', 'implode($glue, $array).'),
    // 8.0
    array('8.0', 'C', 'is_resource() — curl/gd/xml/socket/openssl viraram objetos', '/\bis_resource\s*\(/i', 'Troque por !== false / instanceof quando o handle for de extensão convertida.'),
    array('8.0', 'C', 'Handler checando error_reporting() == 0 para detectar @', '/error_reporting\s*\(\s*\)\s*(===?|!==?)\s*0/', 'Use !(error_reporting() & $errno).'),
    array('8.0', 'C', 'Concatenação com +/- sem parênteses (precedência mudou)', '/[\'"]\s*\.\s*\$\w+(->\w+|\[[^\]]*\])*\s*[-+]\s*[\$\d]/', 'Adicione parênteses conforme intenção original.'),
    array('8.0', 'R', 'Função/constante chamada match', '/function\s+match\s*\(|define\s*\(\s*[\'"]match[\'"]/i', 'Renomeie.'),
    array('8.0', 'D', 'libxml_disable_entity_loader()', '/\blibxml_disable_entity_loader\s*\(/i', 'Remova (padrão já seguro com libxml >= 2.9).'),
    array('8.0', 'C', 'count()/sizeof() — TypeError se receber null/escalar', '/\b(count|sizeof)\s*\(\s*\$/i', 'Garanta array/Countable; trate null esperado com is_countable.'),
    array('8.0', 'C', 'Comparação frouxa com número/string (semântica 8.0)', '/(==|!=)\s*0\b(?!\.)|\b0\s*(==|!=)(?!=)/', 'Verifique se o operando pode ser string não numérica.'),
    // 8.1
    array('8.1', 'D', 'strftime()/gmstrftime()', '/\b(gm)?strftime\s*\(/i', 'IntlDateFormatter ou date() + tabela pt_BR preservando a saída.'),
    array('8.1', 'D', 'FILTER_SANITIZE_STRING / STRIPPED', '/FILTER_SANITIZE_(STRING|STRIPPED)\b/', 'htmlspecialchars/strip_tags conforme o uso real.'),
    array('8.1', 'D', 'mhash* / date_sunrise / date_sunset / odbc_result_all', '/\b(mhash\w*|date_sunrise|date_sunset|odbc_result_all)\s*\(/i', 'hash(); date_sun_info().'),
    array('8.1', 'D', 'Classe implementa interface interna (tipos de retorno)', '/\bimplements\s+[^{]*\b(ArrayAccess|Iterator|IteratorAggregate|Countable|JsonSerializable|Serializable)\b/i', 'Adicione tipos de retorno ou #[\ReturnTypeWillChange]; Serializable → __serialize.'),
    array('8.1', 'C', 'mysqli lança exceções por padrão', '/\b(mysqli_connect|new\s+mysqli)\b/i', 'Decida mysqli_report() na conexão (ver mysql-compat.md §4).'),
    array('8.1', 'C', 'PDO MySQL retorna int/float nativos', '/new\s+PDO\s*\(/i', 'Avalie PDO::ATTR_STRINGIFY_FETCHES para preservar strings.'),
    array('8.1', 'D', 'Funções de string/data que podem receber null', '/\b(strlen|trim|rtrim|ltrim|str_replace|htmlspecialchars|htmlentities|strtolower|strtoupper|explode|strpos|substr|strtotime|number_format|urlencode|json_decode|nl2br|addslashes|stripslashes|preg_match|preg_replace|mb_strlen|mb_substr|ucfirst|base64_decode)\s*\(\s*\$_(GET|POST|REQUEST|COOKIE|SESSION)\b/i', 'Valor do request pode faltar: use ?? \'\' na origem.'),
    // 8.2
    array('8.2', 'D', 'utf8_encode()/utf8_decode()', '/\butf8_(en|de)code\s*\(/i', 'mb_convert_encoding($s, \'UTF-8\', \'ISO-8859-1\') e inverso.'),
    array('8.2', 'D', 'Interpolação "${var}"', '/"[^"]*\$\{\w/', 'Use "{$var}".'),
    array('8.2', 'D', 'Callable parcial ("self::m", ["parent","m"])', '/[\'"](self|parent|static)::\w+[\'"]|(array\(|\[)\s*[\'"](self|parent|static)[\'"]\s*,/i', 'self::class . \'::m\' ou [$this, \'m\'] / static::class.'),
    array('8.2', 'D', 'mbstring HTML-ENTITIES/QPrint/Base64/Uuencode', '/[\'"](HTML-ENTITIES|Quoted-Printable|QPrint|BASE64|UUENCODE)[\'"]/i', 'htmlentities / quoted_printable_encode / base64_encode.'),
    array('8.2', 'C', 'setlocale + strtoupper/ucfirst deixam de tratar acentos', '/\bsetlocale\s*\(/i', 'Onde houver case-conversion com acento, use mb_strtoupper/mb_convert_case.'),
    // 8.3
    array('8.3', 'D', 'get_class()/get_parent_class() sem argumento', '/\bget_(parent_)?class\s*\(\s*\)/i', 'static::class / get_parent_class($this).'),
    array('8.3', 'D', 'assert_options()', '/\bassert_options\s*\(/i', 'Remova ou use ini_set controlado.'),
    array('8.3', 'D', 'MT_RAND_PHP', '/\bMT_RAND_PHP\b/', 'Remova o modo.'),
    // 8.4
    array('8.4', 'D', 'Tipo implicitamente nulável (Tipo $x = null)', '/(function\s*&?\s*\w*\s*\(|,)\s*(?!\?)(?!mixed\b)(?!null\b)([A-Za-z_\\\\][\w\\\\|]*)\s+&?(\.\.\.)?\$\w+\s*=\s*null\b/i', '?Tipo $x = null.'),
    array('8.4', 'D', 'trigger_error com E_USER_ERROR', '/\btrigger_error\s*\([^;]*E_USER_ERROR/', 'Lance exceção ou registre e encerre explicitamente.'),
    array('8.4', 'D', 'Constante E_STRICT', '/\bE_STRICT\b/', 'Remova (sem efeito desde 8.0).'),
    array('8.4', 'D', 'mysqli_ping/kill/refresh', '/\bmysqli_(ping|kill|refresh)\s*\(|->(ping|kill|refresh)\s*\(/i', 'Remova ou reconecte ao detectar erro.'),
    array('8.4', 'D', 'session_set_save_handler() com callbacks avulsos', '/\bsession_set_save_handler\s*\([^;]*,[^;]*,/i', 'Passe um objeto SessionHandlerInterface.'),
    array('8.4', 'D', 'lcg_value()', '/\blcg_value\s*\(/i', 'mt_rand()/mt_getrandmax() ou random_int.'),
    array('8.4', 'R', 'imap_/oci_/pspell_ (extensões saíram do core)', '/\b(imap|oci|pspell)_\w+\s*\(/i', 'Exigir extensão PECL no servidor ou trocar de biblioteca.'),
    array('8.4', 'D', 'fgetcsv/str_getcsv/fputcsv sem $escape explícito', '/\b(fgetcsv|str_getcsv|fputcsv)\s*\(/i', 'Passe $escape explicitamente (confirmar no UPGRADING 8.4).'),
    // 8.5
    array('8.5', 'D', 'Operador crase (shell)', '/[=(,]\s*`[^`]*`/', 'shell_exec().'),
    array('8.5', 'D', 'Cast não canônico (boolean)/(integer)/(double)/(binary)', '/\(\s*(boolean|integer|double|binary)\s*\)/i', '(bool)/(int)/(float)/(string).'),
    array('8.5', 'D', 'case terminado com ;', '/\bcase\s+[^:;?]+;\s*$/i', 'case X:'),
    array('8.5', 'D', 'curl_close/finfo_close/imagedestroy/xml_parser_free', '/\b(curl_close|curl_share_close|finfo_close|imagedestroy|xml_parser_free)\s*\(/i', 'Remova a chamada (sem efeito desde 8.0).'),
    array('8.5', 'D', '$http_response_header', '/\$http_response_header\b/', 'http_get_last_response_headers().'),
);

$from = $opts['from'];
$to = $opts['to'];
$active = array();
foreach ($rules as $r) {
    if (version_compare($r[0], $from, '>') && version_compare($r[0], $to . '.99', '<=')) { $active[] = $r; }
}
// versões X.Y: compara "8.3" <= "8.3.99" para incluir o próprio alvo
$hits = array();
foreach ($active as $idx => $r) { $hits[$idx] = array(); }
$ctorHits = array();
$checkCtor = version_compare($from, '8.0', '<') && version_compare($to . '.99', '7.0', '>=');
$unreadable = array();

foreach ($files as $f) {
    $lines = code_lines($f);
    if (!$lines) { $unreadable[] = $f; continue; }
    foreach ($lines as $n => $line) {
        if (trim($line) === '') { continue; }
        foreach ($active as $idx => $r) {
            if (preg_match($r[3], $line)) { $hits[$idx][] = array($f, $n, trim($line)); }
        }
    }
    if ($checkCtor) {
        $joined = implode("\n", $lines);
        if (preg_match_all('/\bclass\s+(\w+)/i', $joined, $cm)) {
            foreach ($cm[1] as $cls) {
                foreach ($lines as $n => $line) {
                    if (preg_match('/function\s+&?\s*' . preg_quote($cls, '/') . '\s*\(/i', $line)) {
                        $ctorHits[] = array($f, $n, trim($line));
                    }
                }
            }
        }
    }
}

// ---------------------------------------------------------------- saída
$max = (int)$opts['max'];
echo "# Varredura de compatibilidade PHP $from → $to\n\n";
echo "- Arquivos analisados: " . count($files) . ($opts['all'] ? " (incluindo vendor)" : " (vendor/node_modules ignorados; use --all para incluir)") . "\n";
echo "- Regras aplicadas: " . count($active) . ($checkCtor ? " + construtores PHP 4" : "") . "\n";
if ($unreadable) { echo "- Arquivos vazios/ilegíveis: " . count($unreadable) . "\n"; }
echo "\n> Heurística por regex: são **candidatos**. Confirme cada um no código e complemente com o checklist semântico de references/version-changes.md.\n\n";

echo "## Resumo\n\n| Versão | Tipo | Regra | Ocorrências |\n|---|---|---|---|\n";
$total = 0;
if ($checkCtor) { echo "| 7.0/8.0 | R | Construtor estilo PHP 4 (não é mais construtor no 8.0) | " . count($ctorHits) . " |\n"; $total += count($ctorHits); }
foreach ($active as $idx => $r) {
    $c = count($hits[$idx]);
    if ($c) { echo "| {$r[0]} | {$r[1]} | {$r[2]} | $c |\n"; $total += $c; }
}
echo "\n**Total de ocorrências candidatas: $total**\n\n";

function print_hits($title, $fix, $list, $max) {
    echo "### $title\n\nCorreção: $fix\n\n";
    $shown = 0;
    foreach ($list as $h) {
        if ($shown >= $max) { break; }
        $snip = strlen($h[2]) > 140 ? substr($h[2], 0, 137) . '...' : $h[2];
        echo "- `" . str_replace('\\', '/', $h[0]) . ":" . $h[1] . "` — `" . str_replace('`', "'", $snip) . "`\n";
        $shown++;
    }
    if (count($list) > $max) { echo "- … +" . (count($list) - $max) . " ocorrências (use --max=N)\n"; }
    echo "\n";
}

echo "## Detalhes\n\n";
if ($checkCtor && $ctorHits) {
    print_hits('[7.0/8.0 R] Construtor estilo PHP 4', 'Renomeie para __construct; mantenha método com nome antigo chamando __construct se houver chamadas parent::Nome() ou externas.', $ctorHits, $max);
}
foreach ($active as $idx => $r) {
    if ($hits[$idx]) { print_hits("[{$r[0]} {$r[1]}] {$r[2]}", $r[4], $hits[$idx], $max); }
}
if ($total === 0) { echo "Nenhum candidato encontrado pelas regras. Ainda assim faça a revisão semântica.\n"; }
