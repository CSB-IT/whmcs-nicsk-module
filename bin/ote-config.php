<?php
/**
 * Loads certs/ote-config.php (see certs/ote-config.example.php) into the NICSK_OTE_* environment
 * variables the OT&E scripts read. A variable already set in the environment wins. A value that is
 * a 1Password secret reference (op://vault/item/field) is read with the 1Password CLI (`op read`)
 * at run time, so the secret itself is not stored in the file.
 */

(function () {
    $root = dirname(__DIR__);
    $file = $root . '/certs/ote-config.php';
    if (!is_file($file)) {
        return;
    }
    if (fileperms($file) & 0077) {
        fwrite(STDERR, "Warning: $file is readable by others; chmod 600 it.\n");
    }
    $config = require $file;
    if (!is_array($config)) {
        return;
    }

    $path = function ($value) use ($root) {
        $value = (string) $value;
        return ($value === '' || $value[0] === '/') ? $value : $root . '/' . $value;
    };
    $op = function (string $ref): string {
        $proc = proc_open(['op', 'read', '--no-newline', $ref], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            fwrite(STDERR, "Cannot run the 1Password CLI (op) for $ref.\n");
            exit(2);
        }
        $value = stream_get_contents($pipes[1]);
        $error = trim(stream_get_contents($pipes[2]));
        if (proc_close($proc) !== 0 || $value === '') {
            fwrite(STDERR, "1Password: cannot read $ref" . ($error !== '' ? ": $error" : '') . "\n");
            exit(2);
        }
        return $value;
    };
    $set = function (string $name, $value) use ($op) {
        $value = (string) $value;
        if ($value === '' || getenv($name) !== false) {
            return;
        }
        putenv($name . '=' . (strpos($value, 'op://') === 0 ? $op($value) : $value));
    };

    foreach (['main' => '', 'second' => '2'] as $account => $n) {
        $a = $config[$account] ?? [];
        $set("NICSK_OTE_USER$n", $a['user'] ?? '');
        $set("NICSK_OTE_PASS$n", $a['pass'] ?? '');
        $set("NICSK_OTE_CLID$n", $a['clid'] ?? '');
        $set("NICSK_OTE_CERT$n", $path($a['cert'] ?? ''));
        $set("NICSK_OTE_KEY$n", $path($a['key'] ?? ''));
        $set("NICSK_OTE_KEYPASS$n", $a['keypass'] ?? '');
    }
    $set('NICSK_OTE_LOG', $config['log'] ?? '');
})();
