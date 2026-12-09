<?php
// OT&E accounts for bin/ote-smoke.php and bin/ote-module-test.php.
// Copy to certs/ote-config.php (git-ignored, keep it mode 600) and set the passwords.
// Environment variables (NICSK_OTE_USER, NICSK_OTE_PASS, ... and the ...2 variants) override it.
// Any value may be a 1Password secret reference (op://vault/item/field): read with `op read` at run
// time (1Password CLI, signed in or with the desktop app integration), so no secret is in the file.
// Relative paths are relative to the module folder.
return [
    // Main account: the one that registers. 'clid' only when 'user' is a separate EPP user.
    'main' => [
        'user' => 'example_epp_user',
        'pass' => '', // or e.g. 'op://Vault/Item/EPP'
        'clid' => 'PRU-1234567',
        'cert' => 'certs/nicsk-ote-pru1234567-client.crt',
        'key' => 'certs/nicsk-ote-pru1234567-client.key',
        'keypass' => '',
    ],
    // Second account: transfer tests (leave 'pass' empty to skip them).
    'second' => [
        'user' => 'H1234567-OTE',
        'pass' => '', // or e.g. 'op://Vault/Item/EPP'
        'clid' => '',
        'cert' => 'certs/nicsk-ote-client.crt',
        'key' => 'certs/nicsk-ote-client.key',
        'keypass' => '',
    ],
    // Optional raw EPP log file (absolute path), e.g. /tmp/nicsk-ote.log
    'log' => '',
];
