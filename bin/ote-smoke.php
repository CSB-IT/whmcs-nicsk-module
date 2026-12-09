#!/usr/bin/env php
<?php
/**
 * Runs SK-NIC's recommended OT&E test list against epp.ote.sk-nic.sk, plus probes for the open
 * questions of the module design. Needs no WHMCS.
 *
 *   NICSK_OTE_USER=... NICSK_OTE_PASS=... php bin/ote-smoke.php
 *
 * Optional: NICSK_OTE_USER2 / NICSK_OTE_PASS2 (a second OT&E account) to test a transfer,
 * NICSK_OTE_HOST (default ssl://epp.ote.sk-nic.sk), NICSK_OTE_LOG (raw EPP log file),
 * NICSK_OTE_CERT / NICSK_OTE_KEY / NICSK_OTE_KEYPASS (TLS client certificate registered in the
 * OT&E Registrar Console, PEM; see docs/certificates.md), NICSK_OTE_CLID (registrar ID when
 * NICSK_OTE_USER is a separate EPP user). The second account has the same variables with a 2
 * suffix (NICSK_OTE_CERT2, NICSK_OTE_KEY2, NICSK_OTE_KEYPASS2, NICSK_OTE_CLID2).
 *
 * The same settings can be kept in certs/ote-config.php (see certs/ote-config.example.php).
 *
 * Creates test contacts, hosts and domains with fictitious data in the OT&E database.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/ote-config.php';

use NicSk\Vendor\Metaregistrar\EPP\eppDomain;
use NicSk\Vendor\Metaregistrar\EPP\eppHost;
use NicSk\Vendor\Metaregistrar\EPP\eppContact;
use NicSk\Vendor\Metaregistrar\EPP\eppContactHandle;
use NicSk\Vendor\Metaregistrar\EPP\eppContactPostalInfo;
use NicSk\Vendor\Metaregistrar\EPP\eppUpdateContactRequest;
use NicSk\Epp\Client;
use NicSk\Epp\ContactIdent;
use NicSk\Epp\InfoContactResponse;

$user = getenv('NICSK_OTE_USER');
$pass = getenv('NICSK_OTE_PASS');
if (!$user || $pass === false) {
    fwrite(STDERR, "Set NICSK_OTE_USER and NICSK_OTE_PASS (an OT&E account from the Registrar Console), or fill in certs/ote-config.php.\n");
    exit(2);
}

if (!getenv('NICSK_OTE_CERT')) {
    fwrite(STDERR, "Warning: NICSK_OTE_CERT is not set; SK-NIC requires a registered client certificate for EPP.\n");
}

$host = getenv('NICSK_OTE_HOST') ?: Client::OTE_HOST;
$client = new Client([
    'hostname' => $host,
    'username' => $user,
    'password' => $pass,
    'logFile' => getenv('NICSK_OTE_LOG') ?: null,
    'certFile' => getenv('NICSK_OTE_CERT') ?: null,
    'keyFile' => getenv('NICSK_OTE_KEY') ?: null,
    'certPassword' => getenv('NICSK_OTE_KEYPASS') ?: null,
    'registrarId' => getenv('NICSK_OTE_CLID') ?: null,
]);

$failures = 0;
$step = function (string $name, callable $fn, bool $required = false) use (&$failures) {
    try {
        $result = $fn();
        echo "OK    $name" . (is_string($result) && $result !== '' ? "  ($result)" : '') . "\n";
        return $result;
    } catch (\Throwable $e) {
        $failures++;
        echo "FAIL  $name  " . trim(preg_replace('/\s+/', ' ', $e->getMessage())) . "\n";
        if ($required) {
            echo "Stopping: later steps depend on this one.\n";
            exit(1);
        }
        return null;
    }
};
$probe = function (string $name, callable $fn) {
    try {
        $fn();
        echo "INFO  $name: accepted\n";
    } catch (\Throwable $e) {
        echo "INFO  $name: rejected  " . trim(preg_replace('/\s+/', ' ', $e->getMessage())) . "\n";
    }
};
$assert = function ($condition, string $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$suffix = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$domain = "nicsk-ote-$suffix.sk";
$extraDomain = "nicsk-ote-$suffix-del.sk";
$externalNs = "ns1.nicsk-ote-$suffix.net";
$glueNs = "ns1.$domain";

$address = [
    'streets' => ['Testovacia 1'],
    'city' => 'Bratislava',
    'sp' => '',
    'pc' => '81106',
    'cc' => 'SK',
    'voice' => '+421.212345678',
];

echo "SK-NIC OT&E smoke test on $host as $user, test domain $domain\n";

$step('login + hello', function () use ($client) {
    $client->hello();
}, true);

// --- Contacts -------------------------------------------------------------------------------

$corpIdent = new ContactIdent(ContactIdent::CORP, '12345678');
$corpId = $step('contact:create CORP', function () use ($client, $address, $corpIdent) {
    return $client->contactCreate($address + [
        'id' => Client::newContactId('OTE'),
        'name' => 'Testovacia Firma s.r.o.',
        'org' => 'Testovacia Firma s.r.o.',
        'email' => 'corp@example.sk',
        'authInfo' => Client::randomPassword(),
    ], $corpIdent);
}, true);

$persIdent = new ContactIdent(ContactIdent::PERS, '1987-01-01');
$persId = $step('contact:create PERS with birth date', function () use ($client, $address, $persIdent) {
    return $client->contactCreate($address + [
        'id' => Client::newContactId('OTE'),
        'name' => 'Ján Testovací',
        'email' => 'jan@example.sk',
        'authInfo' => Client::randomPassword(),
    ], $persIdent);
}, true);

$step('contact:info CORP -> skContactIdent', function () use ($client, $corpId, $assert) {
    $info = $client->contactInfo($corpId);
    $assert($info->getLegalForm() === 'CORP', 'legalForm is ' . var_export($info->getLegalForm(), true));
    $assert($info->getCorpIdent() === '12345678', 'corpIdent is ' . var_export($info->getCorpIdent(), true));
    $assert($client->isOurs($info->getContactClientId()), 'clID is ' . $info->getContactClientId()
        . ', not ' . $client->getRegistrarId() . ': set NICSK_OTE_CLID=' . $info->getContactClientId());
    return 'CORP 12345678, clID ' . $info->getContactClientId();
}, true);

$step('contact:info PERS -> skContactIdent, diacritics', function () use ($client, $persId, $assert) {
    $info = $client->contactInfo($persId);
    $assert($info->getLegalForm() === 'PERS', 'legalForm is ' . var_export($info->getLegalForm(), true));
    $assert($info->getBirthDate() === '1987-01-01', 'persIdent is ' . var_export($info->getBirthDate(), true));
    $assert($info->getDecodedName() === 'Ján Testovací', 'name is ' . $info->getDecodedName());
    return 'PERS 1987-01-01';
});

$step('contact:update PERS (address, phone, email)', function () use ($client, $persId, $address, $assert) {
    $client->contactUpdate($persId, array_merge($address, [
        'name' => 'Ján Testovací',
        'streets' => ['Skúšobná 2'],
        'voice' => '+421.298765432',
        'email' => 'jan2@example.sk',
    ]));
    $info = $client->contactInfo($persId);
    $assert($info->getDecodedStreets() === ['Skúšobná 2'], 'street is ' . implode(' / ', $info->getDecodedStreets()));
    foreach ($info->getContactPostalInfo() as $postal) {
        $assert(InfoContactResponse::decode($postal->getStreet(0)) === 'Skúšobná 2',
            'postalInfo ' . $postal->getType() . ' still has street ' . $postal->getStreet(0));
    }
    $assert($info->getLegalForm() === 'PERS', 'the legal form was lost by the update');
});

// --- Hosts and domains ----------------------------------------------------------------------

$step('domain:check', function () use ($client, $domain, $assert) {
    $result = $client->domainCheck([$domain, 'sk-nic.sk']);
    $assert(!empty($result[$domain]['available']), "$domain is not available");
    $assert(isset($result['sk-nic.sk']) && !$result['sk-nic.sk']['available'], 'sk-nic.sk shows as available');
    return 'sk-nic.sk: ' . $result['sk-nic.sk']['reason'];
}, true);

$step('host:create (external nameserver)', function () use ($client, $externalNs) {
    $client->ensureHosts([$externalNs], 'unrelated.sk');
}, true);

$step('domain:create', function () use ($client, $domain, $corpId, $persId, $externalNs) {
    $client->domainCreate($domain, 1, $corpId, ['admin' => [$persId], 'tech' => [$persId]], [$externalNs], Client::randomPassword());
}, true);

$step('domain:info (secDNS + rgp response mapping)', function () use ($client, $domain, $corpId, $assert) {
    $info = $client->domainInfo($domain);
    $assert(strcasecmp((string) $info->getDomainRegistrant(), $corpId) === 0, 'registrant is ' . $info->getDomainRegistrant());
    $assert($info->getDsRecords() === [], 'unexpected DS records');
    return 'status ' . implode(',', $info->getStatusNames()) . ', exDate ' . $info->getDomainExpirationDate();
});

$step('host:create glue nameserver under the domain', function () use ($client, $glueNs) {
    $client->hostCreate($glueNs, ['192.0.2.10']);
});

$step('domain:update add glue nameserver', function () use ($client, $domain, $glueNs, $assert) {
    $add = new eppDomain($domain);
    $add->addHost(new eppHost($glueNs));
    $client->domainUpdate($domain, $add);
    $assert(in_array($glueNs, $client->domainInfo($domain)->getNameserverNames(), true), 'nameserver not on the domain');
});

$step('host:update change IP', function () use ($client, $glueNs) {
    $client->hostUpdate($glueNs, ['192.0.2.11'], ['192.0.2.10']);
});

$ds = ['keyTag' => '12345', 'alg' => '13', 'digestType' => '2', 'digest' => str_repeat('A1B2C3D4', 8)];
$step('DNSSEC add DS', function () use ($client, $domain, $ds, $assert) {
    $client->domainUpdateDs($domain, [$ds], []);
    $records = $client->domainInfo($domain)->getDsRecords();
    $assert(count($records) === 1 && $records[0]['keyTag'] === '12345', 'DS record not returned by domain:info');
});
$step('DNSSEC remove DS', function () use ($client, $domain, $ds, $assert) {
    $client->domainUpdateDs($domain, [], [$ds]);
    $assert($client->domainInfo($domain)->getDsRecords() === [], 'DS record still there');
});

$step('lock (clientTransferProhibited) on and off', function () use ($client, $domain, $assert) {
    $status = new eppDomain($domain);
    $status->addStatus(Client::status('clientTransferProhibited'));
    $client->domainUpdate($domain, $status);
    $assert($client->domainInfo($domain)->hasStatus('clientTransferProhibited'), 'lock not set');
    $status = new eppDomain($domain);
    $status->addStatus(Client::status('clientTransferProhibited'));
    $client->domainUpdate($domain, null, $status);
    $assert(!$client->domainInfo($domain)->hasStatus('clientTransferProhibited'), 'lock not removed');
});

$authInfo = Client::randomPassword();
$step('authInfo change', function () use ($client, $domain, $authInfo) {
    $change = new eppDomain($domain);
    $change->setAuthorisationCode($authInfo);
    $client->domainUpdate($domain, null, null, $change);
});

$step('registrant change (CORP -> PERS)', function () use ($client, $domain, $persId, $assert) {
    $change = new eppDomain($domain);
    $change->setRegistrant($persId);
    $client->domainUpdate($domain, null, null, $change);
    $assert(strcasecmp((string) $client->domainInfo($domain)->getDomainRegistrant(), $persId) === 0, 'registrant not changed');
});

$step('domain:renew 1 year', function () use ($client, $domain) {
    $before = $client->domainInfo($domain)->getDomainExpirationDate();
    $client->domainRenew($domain, gmdate('Y-m-d', strtotime($before)), 1);
    return $before . ' -> ' . $client->domainInfo($domain)->getDomainExpirationDate();
});

$step('extra domain create + delete', function () use ($client, $extraDomain, $persId, $externalNs) {
    $client->domainCreate($extraDomain, 1, $persId, ['admin' => [$persId], 'tech' => [$persId]], [$externalNs], Client::randomPassword());
    $client->domainDelete($extraDomain);
    try {
        $info = $client->domainInfo($extraDomain);
        return 'after delete: status ' . implode(',', $info->getStatusNames()) . ', rgp ' . implode(',', $info->getRgpStatuses());
    } catch (\Throwable $e) {
        return 'after delete: ' . $e->getMessage();
    }
});

$step('RGP restore of the deleted domain', function () use ($client, $extraDomain) {
    $client->domainRestore($extraDomain);
    return 'status ' . implode(',', $client->domainInfo($extraDomain)->getStatusNames());
});

// --- Transfer (optional, needs a second OT&E account) ---------------------------------------

$user2 = getenv('NICSK_OTE_USER2');
$pass2 = getenv('NICSK_OTE_PASS2');
if ($user2 && $pass2 !== false) {
    $step("transfer to $user2", function () use ($host, $user2, $pass2, $domain, $authInfo, $assert) {
        $other = new Client(['hostname' => $host, 'username' => $user2, 'password' => $pass2,
            'certFile' => getenv('NICSK_OTE_CERT2') ?: null, 'keyFile' => getenv('NICSK_OTE_KEY2') ?: null,
            'certPassword' => getenv('NICSK_OTE_KEYPASS2') ?: null, 'registrarId' => getenv('NICSK_OTE_CLID2') ?: null]);
        $response = $other->domainTransfer($domain, $authInfo);
        $info = $other->domainInfo($domain);
        $assert($other->isOurs($info->getDomainClientId()), 'clID is still ' . $info->getDomainClientId()
            . ' (result ' . $response->getResultCode() . ')');
        return 'result ' . $response->getResultCode();
    });
} else {
    echo "SKIP  transfer (set NICSK_OTE_USER2 / NICSK_OTE_PASS2 to test it)\n";
}

// --- Probes for the open questions ----------------------------------------------------------

$probe('contact:update with skContactIdent:create extension (what upstream sknicEppUpdateContactRequest sends)', function () use ($client, $corpId, $address, $corpIdent) {
    $change = new eppContact(new eppContactPostalInfo('Testovacia Firma s.r.o.', $address['city'], 'SK', 'Testovacia Firma s.r.o.', ['Testovacia 3'], null, $address['pc']));
    $request = new eppUpdateContactRequest(new eppContactHandle($corpId), null, null, $change);
    $request->getExtension()->appendChild($corpIdent->toCreateElement($request));
    $request->addSessionId();
    $client->request($request);
});

$probe('contact:create PERS without birth date (the module requires one; does SK-NIC enforce it?)', function () use ($client, $address) {
    $client->contactCreate($address + [
        'id' => Client::newContactId('OTE'),
        'name' => 'Mária Skúšobná',
        'email' => 'maria@example.sk',
        'authInfo' => Client::randomPassword(),
    ], new ContactIdent(ContactIdent::PERS, null, false));
});

echo $failures === 0 ? "All steps passed.\n" : "$failures step(s) failed.\n";
exit($failures === 0 ? 0 : 1);
