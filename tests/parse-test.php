<?php
// Tests the helper functions and the security rules of the client that need no EPP server.
// Usage: php tests/parse-test.php
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__);
require __DIR__ . '/whmcs-stubs.php';
require $root . '/vendor/autoload.php';
require $root . '/helpers.php';

use NicSk\Epp\Client;

$fail = 0;
$eq = function ($name, $got, $want) use (&$fail) {
    if ($got === $want) { echo "OK    $name\n"; } else { $fail++; echo "FAIL  $name: got " . var_export($got, true) . ', want ' . var_export($want, true) . "\n"; }
};
$throws = function (callable $f) { try { $f(); return false; } catch (\Throwable $e) { return true; } };

// EPP host: TLS only (the server certificate check itself is in tests/tls-test.php)
$eq('peer name', Client::peerName('ssl://EPP.sk-nic.sk'), 'epp.sk-nic.sk');
$eq('OT&E host accepted', Client::peerName(Client::OTE_HOST), 'epp.ote.sk-nic.sk');
$eq('plain tcp host rejected', $throws(function () { Client::peerName('tcp://epp.sk-nic.sk'); }) && $throws(function () { Client::peerName('epp.sk-nic.sk'); }), true);
$eq('client refuses a tcp host', $throws(function () { new Client(['username' => 'u', 'password' => 'p', 'hostname' => 'tcp://epp.sk-nic.sk']); }), true);

// module log redaction (Client::redact)
$xml = '<domain:authInfo><domain:pw><![CDATA[Ab1#x]]></domain:pw></domain:authInfo><contact:pw>Q&amp;w</contact:pw><pw>login</pw><newPW>n3w</newPW><skContactIdent:persIdent>1980-01-02</skContactIdent:persIdent><domain:name>pw.sk</domain:name>';
$red = Client::redact($xml);
$eq('redact codes, passwords, birth date', strpos($red, 'Ab1#x') === false && strpos($red, 'Q&amp;w') === false && strpos($red, 'login') === false && strpos($red, 'n3w') === false && strpos($red, '1980-01-02') === false, true);
$eq('redact keeps the rest', strpos($red, '<domain:name>pw.sk</domain:name>') !== false && substr_count($red, '***') === 5, true);

// input the EPP library would not escape
$eq('postcode sanitised', nicsk_contactData(false, 'A', 'B', '', [], 'C', '', '811&01<evil/>;', 'SK', '', 'a@b.sk')['pc'], '81101evil');
$eq('postcode keeps space, dash, letters', nicsk_contactData(false, 'A', 'B', '', [], 'C', '', 'SW1A 1AA', 'GB', '', 'a@b.sk')['pc'], 'SW1A 1AA');
$bad = function ($email) { try { nicsk_validateContactData(['name' => 'A', 'city' => 'C', 'cc' => 'SK', 'email' => $email], 'registrant'); return false; } catch (InvalidArgumentException $e) { return true; } };
$eq('email with & rejected', $bad('a&b@example.com') && $bad('not-an-email') && $bad('a@b.sk<x>') && !$bad('a.b+c@example.com'), true);

// contact data
$data = nicsk_contactData(true, 'Ján', 'Novák', 'Firma s.r.o.', ['Hlavná 1', ''], 'Košice', 'X', '040 01', 'SK', '+421 901 234 567', 'a@example.com');
$eq('corp contact data', $data, ['name' => 'Firma s.r.o.', 'org' => 'Firma s.r.o.', 'streets' => ['Hlavná 1'], 'city' => 'Košice', 'sp' => '', 'pc' => '040 01', 'cc' => 'SK', 'voice' => '+421901234567', 'email' => 'a@example.com']);

// child nameservers
$p = ['sld' => 'example', 'tld' => 'sk'];
$eq('child ns under the domain', nicsk_childNameserver($p + ['nameserver' => 'NS1.example.SK.']), 'ns1.example.sk');
$eq('child ns elsewhere refused', $throws(function () use ($p) { nicsk_childNameserver($p + ['nameserver' => 'ns1.other.sk']); })
    && $throws(function () use ($p) { nicsk_childNameserver($p + ['nameserver' => 'example.sk']); })
    && $throws(function () use ($p) { nicsk_childNameserver($p + ['nameserver' => 'ns1.badexample.sk']); }), true);

// IDN: A-labels to the registry, every form when searching tbldomains (converted by the intl extension)
if (extension_loaded('intl')) {
    $eq('idn domain -> A-label', nicsk_domainName(['sld' => 'Žltý-Kôň', 'tld' => '.sk']), idn_to_ascii('žltý-kôň.sk', IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46));
    $eq('idn nameservers, without duplicates', nicsk_nameserversFromParams(['ns1' => 'NS1.Bücher.sk.', 'ns2' => 'ns1.xn--bcher-kva.sk', 'ns3' => 'ns.example.net|192.0.2.1']), ['ns1.xn--bcher-kva.sk', 'ns.example.net']);
    $eq('idn child ns under the domain', nicsk_childNameserver(['sld' => 'bücher', 'tld' => 'sk', 'nameserver' => 'ns1.xn--bcher-kva.sk']), 'ns1.xn--bcher-kva.sk');
    $eq('idn forms', [nicsk_domainForms('xn--bcher-kva.sk'), nicsk_domainForms('example.sk')], [['xn--bcher-kva.sk', 'bücher.sk'], ['example.sk']]);
} else {
    echo "SKIP  idn: no intl extension\n";
}
$eq('ascii and A-label names unchanged', [nicsk_asciiDomain(' Example.SK. '), nicsk_asciiDomain('xn--bcher-kva.sk')], ['example.sk', 'xn--bcher-kva.sk']);

// already renewed: registry date at least the requested years after the WHMCS date, a few days apart
$eq('renewed: same day, a few days either way', [nicsk_alreadyRenewed('2028-01-10', '2027-01-10', 1), nicsk_alreadyRenewed('2028-01-07', '2027-01-10', 1), nicsk_alreadyRenewed('2028-01-13', '2027-01-10', 1)], [true, true, true]);
$eq('not renewed: same or nearly the same date', [nicsk_alreadyRenewed('2027-01-10', '2027-01-10', 1), nicsk_alreadyRenewed('2027-01-14', '2027-01-10', 1), nicsk_alreadyRenewed('2027-01-10', '2027-01-14', 1)], [false, false, false]);
$eq('2 years requested, 1 year ahead -> not renewed', [nicsk_alreadyRenewed('2028-01-10', '2027-01-10', 2), nicsk_alreadyRenewed('2029-01-10', '2027-01-10', 2)], [false, true]);
$eq('no usable WHMCS date -> not renewed', [nicsk_alreadyRenewed('2028-01-10', '0000-00-00', 1), nicsk_alreadyRenewed('2028-01-10', '', 1)], [false, false]);

// raw EPP log file
$tmp = sys_get_temp_dir() . '/nicsk-test-' . getmypid() . '.log';
@unlink($tmp);
$eq('raw log: empty -> off', nicsk_rawLogFile(''), null);
$eq('raw log: relative refused', $throws(function () { nicsk_rawLogFile('epp.log'); }), true);
$eq('raw log: .. refused', $throws(function () { nicsk_rawLogFile('/tmp/../tmp/epp.log'); }), true);
$eq('raw log: inside the WHMCS / module tree refused', $throws(function () use ($root) { nicsk_rawLogFile($root . '/epp.log'); }), true);
$eq('raw log: missing folder refused', $throws(function () { nicsk_rawLogFile('/nonexistent-dir-xyz/epp.log'); }), true);
$eq('raw log: outside -> created 0600', nicsk_rawLogFile($tmp) === $tmp && (fileperms($tmp) & 0777) === 0600, true);
@unlink($tmp);

// other helpers
$pw = Client::randomPassword();
$eq('authInfo rules', strlen($pw) === 16 && preg_match('/[A-Z]/', $pw) && preg_match('/[a-z]/', $pw) && preg_match('/\d/', $pw) && preg_match('/[^A-Za-z0-9]/', $pw) ? true : false, true);
$eq('contact id', (bool) preg_match('/^WH-[A-Z2-9]{8}$/', Client::newContactId('wh')), true);
$eq('expiry date', nicsk_date('2026-11-25T23:59:59.0Z'), '2026-11-25');

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
