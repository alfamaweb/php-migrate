<?php
/**
 * lint.php: roda `php -l` em todos os arquivos PHP de uma pasta usando um binário específico.
 * Compatível com PHP 5.3+.
 *
 * Uso:
 *   php lint.php --php=C:\php83\php.exe <pasta-ou-arquivo> [--all]
 *
 * --php  binário da versão-alvo (padrão: o mesmo PHP que executa este script)
 * --all  inclui vendor/ e node_modules/
 *
 * Código de saída: 0 sem erros, 1 se algum arquivo falhou.
 */

$php = PHP_BINARY;
$all = false;
$paths = array();
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--php=') === 0) { $php = substr($arg, 6); }
    elseif ($arg === '--all') { $all = true; }
    else { $paths[] = $arg; }
}
if (!$paths) { fwrite(STDERR, "Uso: php lint.php --php=<binario> <pasta> [--all]\n"); exit(2); }

$ver = trim((string)shell_exec(escapeshellarg($php) . ' -r "echo PHP_VERSION;"'));
if ($ver === '') { fwrite(STDERR, "Não foi possível executar o binário: $php\n"); exit(2); }

$exts = array('php', 'inc', 'phtml', 'php3', 'php4', 'php5', 'module', 'class');
$skip = array('vendor', 'node_modules', '.git', '.svn');
$files = array();
foreach ($paths as $p) {
    if (is_file($p)) { $files[] = $p; continue; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$all && array_intersect(preg_split('#[\\\\/]#', $f->getPathname()), $skip)) { continue; }
        if (in_array(strtolower($f->getExtension()), $exts)) { $files[] = $f->getPathname(); }
    }
}
sort($files);

echo "# Lint com PHP $ver\n\nBinário: `$php`\nArquivos: " . count($files) . "\n\n";
$fail = 0;
$deprec = 0;
foreach ($files as $f) {
    $out = array();
    $code = 0;
    exec(escapeshellarg($php) . ' -d display_errors=1 -d error_reporting=-1 -l ' . escapeshellarg($f) . ' 2>&1', $out, $code);
    $text = trim(implode("\n", $out));
    if ($code !== 0) {
        $fail++;
        echo "- ❌ `" . str_replace('\\', '/', $f) . "`\n  ```\n  " . str_replace("\n", "\n  ", $text) . "\n  ```\n";
    } elseif (stripos($text, 'Deprecated') !== false || stripos($text, 'Warning') !== false) {
        $deprec++;
        echo "- ⚠️ `" . str_replace('\\', '/', $f) . "`\n  ```\n  " . str_replace("\n", "\n  ", $text) . "\n  ```\n";
    }
}
echo "\n**Resultado:** " . (count($files) - $fail) . "/" . count($files) . " sem erro de sintaxe; $fail com erro; $deprec com avisos em tempo de compilação.\n";
echo "\n> `php -l` só valida sintaxe e alguns avisos de compilação. Não detecta funções removidas chamadas em runtime, TypeErrors nem mudanças de comportamento.\n";
exit($fail ? 1 : 0);
