<?php

declare(strict_types=1);

/**
 * Controle des traductions : liste les textes passes a t() (et aux listes
 * I18n::js / $plural) qui n'ont pas de traduction dans lang/en.php, et les
 * traductions devenues inutiles.
 *
 *   php scripts/i18n-check.php           rapport
 *   php scripts/i18n-check.php --missing liste PHP des textes manquants
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$files = [];

foreach (['public', 'src', 'templates'] as $dir) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if ($file->getExtension() === 'php' && !str_contains($file->getPathname(), '/vendor/')) {
            $files[] = $file->getPathname();
        }
    }
}

$found = [];

foreach ($files as $file) {
    $tokens = token_get_all((string) file_get_contents($file));
    $count = count($tokens);

    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];

        if (!is_array($token)) {
            continue;
        }

        // t('...'), $plural(.., '...', '...'), I18n::js(['...', ...])
        $isCall = ($token[0] === T_STRING && in_array(strtolower($token[1]), ['t', 'js'], true))
            || ($token[0] === T_VARIABLE && $token[1] === '$plural');

        if (!$isCall) {
            continue;
        }

        // Arguments litteraux jusqu'a la parenthese fermante correspondante.
        $depth = 0;

        for ($j = $i + 1; $j < $count; $j++) {
            $t = $tokens[$j];

            if ($t === '(' || $t === '[') {
                $depth++;
            } elseif ($t === ')' || $t === ']') {
                $depth--;

                if ($depth <= 0) {
                    break;
                }
            } elseif (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING && $depth >= 1) {
                $string = eval('return ' . $t[1] . ';');

                // t() : seul le premier argument ; $plural : arguments directs ;
                // js() : elements de la liste.
                if ($token[1] === 't' && ($depth > 1 || isset($found[$file . ':' . $i]))) {
                    continue;
                }

                if ($token[1] === '$plural' && $depth > 1) {
                    continue;
                }

                if (preg_match('/[A-Za-zÀ-ÿ]/u', $string) === 1) {
                    $found[$string][] = basename($file);
                    $found[$file . ':' . $i] = true;
                }
            }
        }
    }
}

$found = array_filter($found, static fn ($k) => !str_contains((string) $k, '.php:'), ARRAY_FILTER_USE_KEY);
$en = require $root . '/lang/en.php';
$missing = array_diff_key($found, $en);
$unused = array_diff_key($en, $found);

if (in_array('--missing', $argv, true)) {
    foreach (array_keys($missing) as $text) {
        echo '    ' . var_export($text, true) . " => '',\n";
    }

    exit;
}

printf("%d textes, %d traduits, %d manquants, %d inutilises\n", count($found), count($found) - count($missing), count($missing), count($unused));

foreach ($missing as $text => $where) {
    echo '  MANQUANT  ' . $text . '  (' . implode(', ', array_unique($where)) . ")\n";
}

foreach (array_keys($unused) as $text) {
    echo '  INUTILE   ' . $text . "\n";
}

exit($missing === [] ? 0 : 1);
