#!/usr/bin/env php
<?php
/**
 * Runs the module's WHMCS functions (with the WHMCS stand-ins of tests/whmcs-stubs.php) against
 * SK-NIC OT&E: registration with the automatic registrar lock, TransferSync, and with a second
 * account a transfer (refused while locked, then done, locked and contacts replaced at the gainer).
 * Needs no WHMCS.
 *
 *   php bin/ote-module-test.php
 *
 * Accounts from certs/ote-config.php (see certs/ote-config.example.php) or the NICSK_OTE_*
 * environment variables of bin/ote-smoke.php. Leaves a test domain and contacts in OT&E.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

$root = dirname(__DIR__);
require $root . '/tests/whmcs-stubs.php';
require $root . '/nicsk.php';
require __DIR__ . '/ote-config.php';

use NicSk\Epp\Client;
use WHMCS\Database\Capsule;

$account = function (string $n) {
    $user = getenv("NICSK_OTE_USER$n");
    $pass = getenv("NICSK_OTE_PASS$n");
    if (!$user || $pass === false || $pass === '') {
        return null;
    }
    return new Client([
        'hostname' => getenv('NICSK_OTE_HOST') ?: Client::OTE_HOST,
        'username' => $user,
        'password' => $pass,
        'logFile' => getenv('NICSK_OTE_LOG') ?: null,
        'certFile' => getenv("NICSK_OTE_CERT$n") ?: null,
        'keyFile' => getenv("NICSK_OTE_KEY$n") ?: null,
        'certPassword' => getenv("NICSK_OTE_KEYPASS$n") ?: null,
        'registrarId' => getenv("NICSK_OTE_CLID$n") ?: null,
    ]);
};
$main = $account('');
$second = $account('2');
if (!$main) {
    fwrite(STDERR, "Fill in the main account in certs/ote-config.php (or set NICSK_OTE_USER / NICSK_OTE_PASS).\n");
    exit(2);
}

$suffix = substr(bin2hex(random_bytes(4)), 0, 8);
$sld = "nicsk-mod-$suffix";
$domain = "$sld.sk";
Capsule::$data = [
    'tblregistrars' => [],
    'mod_nicsk_contacts' => [],
    'tbldomains' => [['id' => 1, 'domain' => $domain, 'registrar' => 'nicsk', 'status' => 'Active', 'userid' => 5]],
];
foreach (['TestMode' => 'on', 'ClientCert' => 'set', 'TechContact' => '', 'ContactPrefix' => 'OTE'] as $k => $v) {
    Capsule::$data['tblregistrars'][] = ['registrar' => 'nicsk', 'setting' => $k, 'value' => $v];
}

$fail = 0;
$check = function (string $name, bool $cond, string $info = '') use (&$fail) {
    echo ($cond ? 'OK    ' : 'FAIL  ') . $name . ($info !== '' ? "  ($info)" : '') . "\n";
    if (!$cond) {
        $fail++;
    }
    return $cond;
};
$statuses = function (Client $client) use ($domain) {
    return implode(',', $client->domainInfo($domain)->getStatusNames());
};
$locked = function (Client $client) use ($domain) {
    return $client->domainInfo($domain)->hasStatus('clientTransferProhibited');
};
$updates = function () {
    return count(array_filter($GLOBALS['modulelog'], function ($e) { return stripos((string) ($e[1] ?? ''), 'UpdateDomain') !== false; }));
};
$lockFailures = function () {
    return preg_grep('/registrar lock failed/', $GLOBALS['activity']);
};
$json = function ($v) { return json_encode($v, JSON_UNESCAPED_UNICODE); };

echo "SK-NIC OT&E module test, main " . $main->getUsername() . ' (' . $main->getRegistrarId() . ')'
    . ($second ? ', second ' . $second->getUsername() . ' (' . $second->getRegistrarId() . ')' : ', no second account') . ", domain $domain\n";

foreach (array_filter(['main' => $main, 'second' => $second]) as $name => $client) {
    try {
        $client->hello();
        $check("login $name", true);
    } catch (\Throwable $e) {
        $check("login $name", false, $e->getMessage());
        exit(1);
    }
}

// --- Registration and the lock --------------------------------------------------------------

$params = ['sld' => $sld, 'tld' => 'sk', 'domainid' => 1, 'regperiod' => 1, 'userid' => 5,
    'firstname' => 'Ján', 'lastname' => 'Testovací', 'companyname' => '', 'email' => 'jan@example.sk',
    'address1' => 'Testovacia 1', 'city' => 'Bratislava', 'state' => '', 'postcode' => '81106', 'countrycode' => 'SK',
    'fullphonenumber' => '+421.212345678', 'ns1' => "ns1.$sld.net",
    'additionalfields' => ['legalForm' => 'Individual', 'birthDate' => '1987-01-01']];

nicsk_epp($main);
$r = nicsk_RegisterDomain($params);
if (!$check('RegisterDomain', ($r['success'] ?? false) === true, $json($r))) {
    echo implode("\n", $GLOBALS['activity']) . "\n";
    exit(1);
}
$check('lock on right after registration', $locked($main), 'status ' . $statuses($main));
$check('GetRegistrarLock = locked', nicsk_GetRegistrarLock($params) === 'locked');

$r = nicsk_SaveRegistrarLock($params + ['lockenabled' => 'unlocked']);
$check('SaveRegistrarLock unlocked', ($r['success'] ?? false) && !$locked($main), 'status ' . $statuses($main));
$r = nicsk_TransferSync($params);
$check('TransferSync (completed) turns a missing lock on', ($r['completed'] ?? false) && $locked($main), $json($r) . ', status ' . $statuses($main));
$before = $updates();
$r = nicsk_TransferSync($params);
$check('TransferSync again -> no domain:update', ($r['completed'] ?? false) && $updates() === $before, $json($r));

// --- Transfer to the second account ---------------------------------------------------------

if (!$second) {
    echo "SKIP  transfer (fill in the second account in certs/ote-config.php)\n";
} else {
    $r = nicsk_GetEPPCode($params);
    $code = $r['eppcode'] ?? '';
    $check('GetEPPCode', $code !== '', $json(array_keys($r)));

    $transfer = ['eppcode' => $code, 'userid' => 6, 'email' => 'transfer@example.sk', 'firstname' => 'Eva', 'lastname' => 'Prevodová'] + $params;
    // WHMCS has the domain for the gaining client from here on (TransferSync refuses it to anyone else).
    Capsule::$data['tbldomains'][0]['userid'] = 6;

    nicsk_epp($second);
    $r = nicsk_TransferDomain($transfer);
    $blocked = isset($r['error']);
    $check('transfer refused while locked', $blocked, $blocked ? $r['error'] : 'SK-NIC transferred a locked domain');

    if ($blocked) {
        nicsk_epp($main);
        $r = nicsk_SaveRegistrarLock($params + ['lockenabled' => 'unlocked']);
        $check('losing side unlocks', ($r['success'] ?? false) && !$locked($main), 'status ' . $statuses($main));

        nicsk_epp($second);
        $GLOBALS['activity'] = [];
        $r = nicsk_TransferDomain($transfer);
        $check('TransferDomain', ($r['success'] ?? false) === true, $json($r) . ' ' . implode(' | ', $GLOBALS['activity']));
    }

    // SK-NIC answers 1001 and completes the server-approved transfer a little later (under a
    // minute on OT&E, 2026-11-21); TransferSync, run by the WHMCS cron, then finishes it.
    $info = $second->domainInfo($domain);
    for ($waited = 0; !$second->isOurs($info->getDomainClientId()) && $waited < 180; $waited += 10) {
        sleep(10);
        $info = $second->domainInfo($domain);
    }
    $check('transfer completed at SK-NIC', $second->isOurs($info->getDomainClientId()), "after {$waited}s, clID " . $info->getDomainClientId());
    $r = nicsk_TransferSync($transfer);
    $check('TransferSync at the gainer -> completed', ($r['completed'] ?? false) === true, $json($r));

    $info = $second->domainInfo($domain);
    $check('gainer is the sponsor', $second->isOurs($info->getDomainClientId()), 'clID ' . $info->getDomainClientId());
    $check('lock on after the transfer', $info->hasStatus('clientTransferProhibited'), 'status ' . implode(',', $info->getStatusNames()));
    $check('no lock failure logged', !$lockFailures(), implode(' | ', $GLOBALS['activity']));
    $registrant = (string) $info->getDomainRegistrant();
    $check('registrant replaced with a contact of the gainer', nicsk_contactOwner($registrant) === 6, "registrant $registrant");
}

echo $fail ? "$fail failed\n" : "all passed\n";
echo "Test domain left in OT&E: $domain\n";
exit($fail ? 1 : 0);
