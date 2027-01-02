<?php
// Checks the language files against each other and against the keys the template and the module use.
// Usage: php tests/lang-test.php
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__);

$fail = 0;
$check = function (string $name, array $problems) use (&$fail) {
    if (!$problems) { echo "OK    $name\n"; } else { $fail++; echo "FAIL  $name: " . implode(', ', $problems) . "\n"; }
};
// ['a' => ['b' => 'text']] => ['a.b' => 'text']
$flatten = function (array $strings, string $prefix = '') use (&$flatten): array {
    $flat = [];
    foreach ($strings as $key => $text) $flat += is_array($text) ? $flatten($text, "$prefix$key.") : [$prefix . $key => $text];
    return $flat;
};
$load = function (string $file) use ($flatten): array { $_LANG = []; ob_start(); require $file; ob_end_clean(); return $flatten($_LANG); };
// Laravel (:name), Smarty ({$name}), printf (%s, %1$s) and HTML tags
$placeholders = function (string $text): array {
    preg_match_all('/(?<!\w):[a-z_]+|\{\$?\w+\}|%(?:\d+\$)?[sd]|<[^>]+>/i', $text, $m);
    sort($m[0]);
    return $m[0];
};

$english = $load($root . '/lang/english.inc.php');
$files = glob($root . '/lang/*.inc.php');
$names = array_map(function ($file) { return basename($file, '.inc.php'); }, $files);
$check('english, german, hungarian, slovenian, spanish, polish, czech, romanian, chinese, slovak, croatian and italian exist', array_diff(['english', 'german', 'hungarian', 'slovenian', 'spanish', 'polish', 'czech', 'romanian', 'chinese', 'slovak', 'croatian', 'italian'], $names));

foreach ($files as $i => $file) {
    $strings = $load($file);
    $source = file_get_contents($file);
    // Anything before <?php or after a closing tag (a BOM, an empty line) would be sent before WHMCS's headers.
    $check("$names[$i]: no output", strpos($source, '<?php') === 0 && strpos($source, '?>') === false ? [] : ['text outside the PHP code']);
    preg_match_all('/^\$_LANG((?:\[\'\w+\'\])+)/m', $source, $m);
    $check("$names[$i]: no key twice", array_keys(array_filter(array_count_values($m[1]), function ($n) { return $n > 1; })));
    $check("$names[$i]: no key missing", array_keys(array_diff_key($english, $strings)));
    $check("$names[$i]: no key of its own", array_keys(array_diff_key($strings, $english)));
    $check("$names[$i]: no empty text", array_keys(array_filter($strings, function ($text) { return trim($text) === ''; })));
    $check("$names[$i]: same placeholders as english", array_keys(array_filter(array_intersect_key($strings, $english), function ($text, $key) use ($english, $placeholders) {
        return $placeholders($text) !== $placeholders($english[$key]);
    }, ARRAY_FILTER_USE_BOTH)));
}

// Every {lang} tag must have been read: a key the pattern misses would go unchecked.
$template = file_get_contents($root . '/dnssec.tpl');
preg_match_all('/\{lang\s+key=([\'"])(\w+)\1/', $template, $m);
$check('dnssec.tpl: every {lang} has a literal key', count($m[2]) > 0 && count($m[2]) === substr_count($template, '{lang') ? [] : [count($m[2]) . ' of ' . substr_count($template, '{lang')]);
$check('dnssec.tpl: every key exists', array_diff(array_unique($m[2]), array_keys($english)));
// The override of the client's language is all WHMCS looks at: without this {lang} would show the key itself.
preg_match_all('/\{lang key=\'(\w+)\' defaultValue=\'([^\']+)\'\}/', $template, $defaults, PREG_SET_ORDER);
$check('dnssec.tpl: every {lang} has the english text as its default', count($defaults) === count($m[2])
    ? array_column(array_filter($defaults, function ($tag) use ($english) { return ($english[$tag[1]] ?? null) !== $tag[2]; }), 1)
    : [count($defaults) . ' of ' . count($m[2])]);
$code = file_get_contents($root . '/nicsk.php') . file_get_contents($root . '/helpers.php');
preg_match_all('/nicsk_lang\(\s*\'(\w+)\'/', $code, $m);
$check('nicsk_lang(): every key exists', $m[1] ? array_diff(array_unique($m[1]), array_keys($english)) : ['no call found']);
preg_match_all('/nicsk_lang\(\s*\'(\w+)\',\s*\'([^\']+)\'/', $code, $m, PREG_SET_ORDER);
$check('nicsk_lang(): the fallbacks are the english texts', array_column(array_filter($m, function ($call) use ($english) { return ($english[$call[1]] ?? null) !== $call[2]; }), 1));

$fields = file_get_contents($root . '/additionaldomainfields.inc.php');
preg_match_all('/\'LangVar\' => \'(\w+)\'/', $fields, $m);
$check('additionaldomainfields.inc.php: every LangVar exists', $m[1] ? array_diff($m[1], array_keys($english)) : ['none found']);
preg_match_all('/\$_LANG((?:\[\'\w+\'\])+) \?\? \'([^\']+)\'/', $fields, $m, PREG_SET_ORDER);
$check('additionaldomainfields.inc.php: the fallbacks are the english texts', $m ? array_column(array_filter($m, function ($use) use ($english) {
    return ($english[str_replace(["']['", "['", "']"], ['.', '', ''], $use[1])] ?? null) !== $use[2];
}), 1) : ['none found']);

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
