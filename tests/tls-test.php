<?php
// Proves the server certificate check of the EPP connection (Connection::connect()) against a local
// TLS server: a throwaway self-signed certificate on localhost (openssl s_server) must be refused by
// the module's connection and by Client itself, and accepted only once that certificate is trusted.
// Needs the openssl command; contacts nothing but localhost. Usage: php tests/tls-test.php
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use NicSk\Epp\Client;
use NicSk\Epp\Connection;

if (($argv[1] ?? '') === '--connect') {
    // Child process: open the module's connection the way Client configures it, print whether the
    // TLS handshake succeeded. The trust store comes from -d openssl.cafile=... of the parent.
    [, , $host, $port, $dir] = $argv;
    $connection = new Connection();
    $connection->setHostname($host);
    $connection->setPort((int) $port);
    $connection->setTimeout(2);
    $connection->enableCertification("$dir/cli.crt", '', false, "$dir/cli.key");
    set_error_handler(function () { return true; });
    try {
        // true once the TLS stream is open (the greeting read then times out: s_server sends none)
        $ok = $connection->connect();
    } catch (\Throwable $e) {
        $ok = false;
    }
    echo $ok ? 'CONNECTED' : 'REFUSED';
    exit(0);
}

if (trim((string) shell_exec('command -v openssl')) === '') {
    echo "SKIP  openssl is not installed\n";
    exit(0);
}

$dir = sys_get_temp_dir() . '/nicsk-tls-' . getmypid();
@mkdir($dir, 0700);
$port = 20000 + getmypid() % 20000;
$fail = 0;
$check = function ($name, $cond) use (&$fail) { echo ($cond ? 'OK    ' : 'FAIL  ') . "$name\n"; if (!$cond) $fail++; };

foreach (['srv' => '/CN=localhost', 'cli' => '/CN=nicsk-test-client'] as $name => $subject) {
    exec('openssl req -x509 -newkey rsa:2048 -nodes -days 1 -keyout ' . escapeshellarg("$dir/$name.key") . ' -out ' . escapeshellarg("$dir/$name.crt")
        . ' -subj ' . escapeshellarg($subject) . ($name === 'srv' ? ' -addext subjectAltName=DNS:localhost' : '') . ' 2>/dev/null', $out, $rc);
    if ($rc !== 0) {
        echo "SKIP  could not create a test certificate with openssl\n";
        exit(0);
    }
}

$server = proc_open(['openssl', 's_server', '-accept', (string) $port, '-cert', "$dir/srv.crt", '-key', "$dir/srv.key", '-quiet'],
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}

// The module's Connection in a child process, with an optional trusted CA file.
$connect = function (string $host, ?string $cafile = null) use ($port, $dir) {
    $cmd = escapeshellarg(PHP_BINARY) . ($cafile ? ' -d openssl.cafile=' . escapeshellarg($cafile) : '')
        . ' ' . escapeshellarg(__FILE__) . ' --connect ' . escapeshellarg($host) . ' ' . $port . ' ' . escapeshellarg($dir);
    return trim((string) shell_exec($cmd)) === 'CONNECTED';
};

$check('module connection refuses the self-signed server', !$connect('ssl://localhost'));

// What upstream eppConnection::connect() built after enableCertification($cert, $pw, false): verify_peer off.
$old = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => true, 'allow_self_signed' => false, 'local_cert' => "$dir/cli.crt", 'local_pk' => "$dir/cli.key"]]);
$s = @stream_socket_client("ssl://localhost:$port", $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $old);
$check('upstream context with enableCertification(..., false) accepts it (the bug)', is_resource($s));
if (is_resource($s)) {
    fclose($s);
}

$check('module connection accepts it once the certificate is trusted (openssl.cafile)', $connect('ssl://localhost', "$dir/srv.crt"));
$check('trusted certificate under another host name (127.0.0.1) is refused', !$connect('ssl://127.0.0.1', "$dir/srv.crt"));

$client = new Client(['hostname' => 'ssl://localhost', 'port' => $port, 'username' => 'u', 'password' => 'p', 'timeout' => 3,
    'certFile' => "$dir/cli.crt", 'keyFile' => "$dir/cli.key"]);
$refused = false;
set_error_handler(function () { return true; });
try {
    $client->hello();
} catch (RuntimeException $e) {
    $refused = strpos($e->getMessage(), 'Could not connect') === 0;
}
restore_error_handler();
$check('Client refuses the self-signed server (no login sent)', $refused);
unset($client);

proc_terminate($server);
proc_close($server);
array_map('unlink', glob("$dir/*"));
@rmdir($dir);

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
