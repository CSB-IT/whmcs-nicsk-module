<?php
// Runs the WHMCS registrar functions against a fake EPP client (tests/fake-client.php) and WHMCS
// stand-ins (tests/whmcs-stubs.php).
// Usage: php tests/module-test.php   (scenarios that need other settings or the CLIENTAREA constant
// run in their own process: nicsk_settings() is cached per process, constants cannot be undefined)
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__);
$mode = $argv[1] ?? '';
if ($mode === '--clientarea') {
    define('CLIENTAREA', true);
}
require __DIR__ . '/whmcs-stubs.php';
require $root . '/nicsk.php';
require __DIR__ . '/fake-client.php';

use NicSk\Epp\ContactIdent;
use WHMCS\Database\Capsule;

function person($first, $last, $email, $city = 'Bratislava') { return ['First Name' => $first, 'Last Name' => $last, 'Company Name' => '', 'Email Address' => $email, 'Address 1' => 'Hlavná 1', 'Address 2' => '', 'City' => $city, 'State' => '', 'Postcode' => '81101', 'Country' => 'SK', 'Phone Number' => '+421.901234567']; }
function cdata($first, $last, $email, $city = 'Bratislava') { return nicsk_contactDataFromDetails(person($first, $last, $email, $city), false); }
function pers($date = '1980-01-02') { return new ContactIdent(ContactIdent::PERS, $date); }
function owned($id, $userid, $email, $date = '1980-01-02') { Capsule::$data['mod_nicsk_contacts'][] = ['EPPid' => $id, 'legalForm' => 'PERS', 'ident' => $date, 'email' => $email, 'name' => 'x', 'userid' => $userid]; }

$fail = 0;
$check = function ($name, $cond, $info = '') use (&$fail) { if ($cond) echo "OK    $name\n"; else { $fail++; echo "FAIL  $name $info\n"; } };
$fresh = function (array $settings = []) {
    Capsule::$data = ['tblregistrars' => [], 'mod_nicsk_contacts' => [], 'tbldomains' => [
        ['id' => 7, 'domain' => 'example.sk', 'registrar' => 'nicsk', 'status' => 'Active', 'userid' => 5],
    ]];
    foreach ($settings + ['TestMode' => '', 'ClientCert' => '/x', 'TechContact' => '', 'ContactPrefix' => 'WH'] as $k => $v) Capsule::$data['tblregistrars'][] = ['registrar' => 'nicsk', 'setting' => $k, 'value' => $v];
    $c = new FakeClient(); nicsk_epp($c); return $c;
};
$only = function (array $calls, string $prefix) { return array_values(array_filter($calls, function ($c) use ($prefix) { return strpos($c, $prefix) === 0; })); };
$base = ['sld' => 'example', 'tld' => 'sk', 'domainid' => 7, 'regperiod' => 1, 'userid' => 5, 'additionalfields' => ['legalForm' => 'Individual', 'birthDate' => '1980-01-02']];
$finish = function () use (&$fail) { echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0); };

if ($mode === '--clientarea') {
    // M: client area management check and generic errors
    $c = $fresh();
    $c->domains['example.sk'] = ['registrant' => 'WH-X', 'contacts' => [], 'clID' => FakeClient::CLID, 'exDate' => '2027-01-10'];
    $r = nicsk_SaveNameservers($base + ['ns1' => 'ns1.example.net']);
    $check('M active, newest row -> allowed', ($r['success'] ?? false) === true, json_encode($r));
    $c->calls = [];
    Capsule::$data['tbldomains'][] = ['id' => 9, 'domain' => 'example.sk', 'registrar' => 'nicsk', 'status' => 'Pending', 'userid' => 6];
    $r = nicsk_GetEPPCode($base);
    $check('M newer live row of the name -> refused', ($r['error'] ?? '') === 'This domain cannot be managed now.' && !$only($c->calls, 'dupdate'), json_encode([$r, $c->calls]));
    Capsule::$data['tbldomains'][1]['status'] = 'Cancelled';
    Capsule::$data['tbldomains'][0]['status'] = 'Expired';
    $r = nicsk_SaveRegistrarLock($base + ['lockenabled' => 'locked']);
    $check('M not Active -> refused', ($r['error'] ?? '') === 'This domain cannot be managed now.', json_encode($r));
    Capsule::$data['tbldomains'][0]['status'] = 'Active';
    Capsule::$data['tbldomains'][0]['registrar'] = 'otherreg';
    $r = nicsk_SaveContactDetails($base + ['contactdetails' => []]);
    $check('M other registrar module -> refused', ($r['error'] ?? '') === 'This domain cannot be managed now.', json_encode($r));
    Capsule::$data['tbldomains'][0]['registrar'] = 'nicsk';
    $r = nicsk_RegisterNameserver($base + ['nameserver' => 'ns1.victim.sk', 'ipaddress' => '192.0.2.1']);
    $check('M child nameserver outside the domain -> refused', isset($r['error']) && !$only($c->calls, 'hcreate'), json_encode([$r, $c->calls]));
    $r = nicsk_RegisterNameserver($base + ['nameserver' => 'NS1.Example.sk.', 'ipaddress' => '192.0.2.1']);
    $check('M child nameserver under the domain -> created', ($r['success'] ?? false) && $only($c->calls, 'hcreate') === ['hcreate ns1.example.sk'], json_encode([$r, $c->calls]));
    $GLOBALS['activity'] = [];
    $r = nicsk_error(new RuntimeException('Could not connect to ssl://epp.sk-nic.sk:700, /etc/whmcs/nicsk/key not readable'));
    $check('M non-EPP error -> generic message, details logged', $r['error'] === 'The domain registry could not be reached. Please try again later.' && strpos(implode(' ', $GLOBALS['activity']), '/etc/whmcs') !== false, json_encode([$r, $GLOBALS['activity']]));
    $r = nicsk_error(new NicSk\Vendor\Metaregistrar\EPP\eppException('Object status prohibits operation', 2304));
    $check('M EPP error shown as it is', $r['error'] === 'Object status prohibits operation', json_encode($r));
    $finish();
}

if ($mode === '--tech') {
    // D: configured registrar tech contact is never changed
    $c = $fresh(['TechContact' => 'REG-TECH']);
    $c->addContact('WH-X', cdata('Jan', 'Novak', 'd1@example.com'), pers());
    owned('WH-X', 5, 'd1@example.com');
    $c->addContact('REG-TECH', cdata('Host', 'Master', 'noc@registrar.example'), pers());
    $c->domains['example.sk'] = ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X'], 'tech' => ['REG-TECH']], 'clID' => FakeClient::CLID, 'exDate' => '2027-01-10'];
    $p = person('Jan', 'Novak', 'd1@example.com', 'Kosice');
    $r = nicsk_SaveContactDetails($base + ['TechContact' => 'REG-TECH', 'contactdetails' => ['Registrant' => $p, 'Admin' => $p, 'Tech' => person('Evil', 'Change', 'x@example.com')]]);
    $check('D tech kept, WH-X updated in place', ($r['success'] ?? false) && $only($c->calls, 'cupdate') === ['cupdate WH-X'] && !$only($c->calls, 'dupdate') && $c->contacts['REG-TECH']['email'] === 'noc@registrar.example', json_encode([$r, $c->calls]));
    $finish();
}

// A: the client's own contact in every role, every role saved with the same new data -> update in place
$c = $fresh();
$c->addContact('WH-X', cdata('Jan', 'Novak', 'a1@example.com'), pers());
owned('WH-X', 5, 'a1@example.com');
$c->domains['example.sk'] = ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X'], 'tech' => ['WH-X']], 'clID' => FakeClient::CLID, 'exDate' => '2027-01-10'];
$new = person('Jan', 'Novak', 'a1@example.com', 'Zilina');
$r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $new, 'Admin' => $new, 'Tech' => $new]]);
$check('A success', ($r['success'] ?? false) === true, json_encode($r));
$check('A one update in place', $only($c->calls, 'cupdate') === ['cupdate WH-X'] && !$only($c->calls, 'dupdate') && !$only($c->calls, 'ccreate'), json_encode($c->calls));
$check('A owner kept', nicsk_contactOwner('WH-X') === 5);

// A2: the same contact owned by ANOTHER client, or of unknown owner -> never edited in place
foreach (['other client' => 99, 'unknown owner' => null, 'shared (0)' => 0] as $label => $owner) {
    $c = $fresh();
    $c->addContact('WH-X', cdata('Jan', 'Novak', 'a2@example.com'), pers());
    if ($owner !== null) owned('WH-X', $owner, 'a2@example.com');
    $c->domains['example.sk'] = ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X'], 'tech' => ['WH-X']], 'clID' => FakeClient::CLID, 'exDate' => '2027-01-10'];
    $new = person('Evil', 'Rewrite', 'a2-' . preg_replace('/\W+/', '-', $label) . '@example.com');
    $r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $new, 'Admin' => $new, 'Tech' => $new]]);
    $d = $c->domains['example.sk'];
    $check("A2 $label: new contact of this client, WH-X untouched", ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $d['registrant'] === 'NEW-1'
        && $d['contacts'] == ['admin' => ['NEW-1'], 'tech' => ['NEW-1']] && $c->contacts['WH-X']['email'] === 'a2@example.com'
        && nicsk_contactOwner('NEW-1') === 5 && $c->contacts['NEW-1']['ident'] === '1980-01-02' && count($only($c->calls, 'dupdate')) === 1, json_encode([$r, $d, $c->calls]));
}

// B: own contact in every role, only the registrant changes -> the client's own contact is updated
// once, with the registrant data (a contact in several roles is edited with its first role's data)
$c = $fresh();
$c->addContact('WH-X', cdata('Jan', 'Novak', 'b1@example.com'), pers());
owned('WH-X', 5, 'b1@example.com');
$c->domains['example.sk'] = ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X'], 'tech' => ['WH-X']], 'clID' => FakeClient::CLID, 'exDate' => '2027-01-10'];
$old = person('Jan', 'Novak', 'b1@example.com');
$r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => person('Anna', 'Nagyova', 'b2@example.com'), 'Admin' => $old, 'Tech' => $old]]);
$check('B own contact updated in place once', ($r['success'] ?? false) && $only($c->calls, 'cupdate') === ['cupdate WH-X'] && !$only($c->calls, 'ccreate') && $c->contacts['WH-X']['email'] === 'b2@example.com', json_encode([$r, $c->calls]));

// B2: registrant is the client's own, admin a contact of another client -> admin role gets a contact of this client
$c = $fresh();
$c->addContact('WH-X', cdata('Jan', 'Novak', 'b3@example.com'), pers());
owned('WH-X', 5, 'b3@example.com');
$c->addContact('WH-O', cdata('Other', 'Client', 'other@example.com'), pers());
owned('WH-O', 99, 'other@example.com');
$c->domains['example.sk'] = ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-O'], 'tech' => ['WH-X']], 'clID' => FakeClient::CLID, 'exDate' => '2027-01-10'];
$mine = person('Jan', 'Novak', 'b3@example.com');
$r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $mine, 'Admin' => person('Evil', 'Edit', 'evil@example.com'), 'Tech' => $mine]]);
$d = $c->domains['example.sk'];
$check('B2 other client\'s admin untouched, replaced by a contact of this client', ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $c->contacts['WH-O']['email'] === 'other@example.com'
    && $d['contacts']['admin'] === ['NEW-1'] && nicsk_contactOwner('NEW-1') === 5 && $d['registrant'] === 'WH-X', json_encode([$r, $d, $c->calls]));

// C: transferred domain, foreign registrant -> takeover with a contact of this client
$c = $fresh();
$c->addContact('OLD-R', cdata('X', 'Y', 'old@example.com'), pers(), 'OTHER-REG');
$c->domains['example.sk'] = ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['OLD-R'], 'tech' => ['OLD-T']], 'clID' => FakeClient::CLID, 'exDate' => '2027-01-10'];
$p = person('Jan', 'Novak', 'c1@example.com');
$r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $p, 'Admin' => $p, 'Tech' => $p]]);
$d = $c->domains['example.sk'];
$check('C foreign contacts replaced with one contact of this client', ($r['success'] ?? false) && $d['registrant'] === 'NEW-1' && $d['contacts'] == ['admin' => ['NEW-1'], 'tech' => ['NEW-1']] && nicsk_contactOwner('NEW-1') === 5, json_encode([$r, $d, $c->calls]));

// E: invalid input never reaches the EPP library
$c = $fresh();
$c->addContact('WH-X', cdata('Jan', 'Novak', 'e1@example.com'), pers());
owned('WH-X', 5, 'e1@example.com');
$c->domains['example.sk'] = ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X']], 'clID' => FakeClient::CLID, 'exDate' => '2027-01-10'];
$bad = person('Jan', 'Novak', 'e1&x@example.com');
$r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $bad, 'Admin' => $bad]]);
$check('E email with & refused', isset($r['error']) && strpos($r['error'], 'email address is not valid') !== false && !$only($c->calls, 'cupdate'), json_encode([$r, $c->calls]));

// F: registration -> contact created, create sent with it; reuse within the client only
$c = $fresh();
$reg = ['sld' => 'fresh', 'tld' => 'sk', 'regperiod' => 2, 'userid' => 5, 'firstname' => 'Ján', 'lastname' => 'Novák', 'email' => 'f1@example.com', 'address1' => 'Hlavná 1', 'city' => 'Košice', 'postcode' => '040 01', 'countrycode' => 'SK', 'fullphonenumber' => '+421.901234567', 'ns1' => 'ns1.example.net',
    'additionalfields' => ['legalForm' => 'Individual', 'birthDate' => '1980-01-02']];
$r = nicsk_RegisterDomain($reg);
$check('F registered', ($r['success'] ?? false) && $only($c->calls, 'dcreate') === ['dcreate fresh.sk 2 reg=NEW-1 {"admin":["NEW-1"],"tech":["NEW-1"]}'] && $c->contacts['NEW-1']['name'] === 'Ján Novák' && nicsk_contactOwner('NEW-1') === 5, json_encode([$r, $c->calls]));
$check('F registrar lock turned on right after the create', end($c->calls) === 'dupdate fresh.sk: add status clientTransferProhibited' && $c->domains['fresh.sk']['status'] === ['clientTransferProhibited'], json_encode($c->calls));
nicsk_RegisterDomain($reg);
$check('F second call in the same request is not sent again', count($only($c->calls, 'dcreate')) === 1, json_encode($c->calls));
$r = nicsk_RegisterDomain(['sld' => 'fresh2'] + $reg);
$check('F same client, same data -> contact reused', ($r['success'] ?? false) && array_slice($only($c->calls, 'dcreate'), -1)[0] === 'dcreate fresh2.sk 2 reg=NEW-1 {"admin":["NEW-1"],"tech":["NEW-1"]}', json_encode($c->calls));
$r = nicsk_RegisterDomain(['sld' => 'fresh3', 'userid' => 6] + $reg);
$check('F other client, same data -> own new contact', ($r['success'] ?? false) && array_slice($only($c->calls, 'dcreate'), -1)[0] === 'dcreate fresh3.sk 2 reg=NEW-2 {"admin":["NEW-2"],"tech":["NEW-2"]}' && nicsk_contactOwner('NEW-2') === 6, json_encode($c->calls));

// F2: 2302 on create: only this order's fresh domain counts as success
$c = $fresh();
$c->domains['taken.sk'] = ['registrant' => 'SOMEONE', 'contacts' => [], 'clID' => FakeClient::CLID, 'exDate' => '2028-01-01', 'crDate' => gmdate('Y-m-d\TH:i:s.0\Z')];
$r = nicsk_RegisterDomain(['sld' => 'taken', 'email' => 'f2@example.com'] + $reg);
$check('F2 ours but other registrant -> error', isset($r['error']) && strpos($r['error'], 'already registered') !== false, json_encode($r));
$c->domains['taken.sk']['registrant'] = 'NEW-1';
$c->domains['taken.sk']['crDate'] = '2020-01-01T00:00:00.0Z';
$r = nicsk_RegisterDomain(['sld' => 'taken', 'email' => 'f2@example.com'] + $reg);
$check('F2 same registrant but old -> error', isset($r['error']), json_encode($r));
$c->domains['taken.sk']['crDate'] = gmdate('Y-m-d\TH:i:s.0\Z', time() - 120);
$c->domains['taken.sk']['clID'] = 'OTHER-REG';
$r = nicsk_RegisterDomain(['sld' => 'taken', 'email' => 'f2@example.com'] + $reg);
$check('F2 fresh, same registrant id, but another registrar -> error', isset($r['error']), json_encode($r));
$c->domains['taken.sk']['clID'] = FakeClient::CLID;
Capsule::$data['tbldomains'][] = ['id' => 30, 'domain' => 'taken.sk', 'registrar' => 'nicsk', 'status' => 'Active', 'userid' => 6];
$r = nicsk_RegisterDomain(['sld' => 'taken', 'email' => 'f2@example.com', 'domainid' => 31] + $reg);
$check('F2 fresh, same registrant, but an Active WHMCS row of another client -> error', isset($r['error']), json_encode($r));
array_pop(Capsule::$data['tbldomains']);
$r = nicsk_RegisterDomain(['sld' => 'taken', 'email' => 'f2@example.com', 'regperiod' => 1] + $reg);
$check('F2 same registrant, created 2 min ago -> success', ($r['success'] ?? false) === true, json_encode($r));
$check('F2 retry turns on the missing lock', $c->domains['taken.sk']['status'] === ['clientTransferProhibited'], json_encode($c->calls));

// F3: a failing lock is logged, the registration still succeeds
$c = $fresh();
$c->lockErrors = true;
$GLOBALS['activity'] = [];
$r = nicsk_RegisterDomain(['sld' => 'lockfail'] + $reg);
$check('F3 lock failure -> success, logged', ($r['success'] ?? false) === true && strpos(implode("\n", $GLOBALS['activity']), 'turning on the registrar lock failed') !== false, json_encode([$r, $GLOBALS['activity']]));

// T: transfer -> lock on and contacts replaced at once (1000) or by TransferSync once SK-NIC has
// completed it (1001, what SK-NIC answers)
$isNewOf = function ($id, $userId) { return strpos((string) $id, 'NEW-') === 0 && nicsk_contactOwner($id) === $userId; };
$c = $fresh();
$c->domains['example.sk'] = ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['OLD-R'], 'tech' => ['OLD-T']], 'clID' => 'OTHER-REG', 'exDate' => '2027-01-10'];
$tr = $base + ['eppcode' => 'Auth1', 'firstname' => 'Ján', 'lastname' => 'Novák', 'email' => 't1@example.com', 'address1' => 'Hlavná 1', 'city' => 'Košice', 'postcode' => '040 01', 'countrycode' => 'SK', 'fullphonenumber' => '+421.901234567'];
$r = nicsk_TransferDomain($tr);
$d = $c->domains['example.sk'];
$check('T immediate transfer (1000) -> locked, contacts replaced, period sent', ($r['success'] ?? false) && in_array('dtransfer example.sk 1', $c->calls, true) && $d['status'] === ['clientTransferProhibited']
    && $isNewOf($d['registrant'], 5) && $d['contacts'] == ['admin' => [$d['registrant']], 'tech' => [$d['registrant']]], json_encode([$r, $d, $c->calls]));
$c->calls = [];
$r = nicsk_TransferSync($tr);
$check('T TransferSync after an immediate transfer -> completed, nothing sent', ($r['completed'] ?? false) && !$only($c->calls, 'dupdate') && !$only($c->calls, 'ccreate'), json_encode([$r, $c->calls]));

$pending = function () use ($fresh) {
    $c = $fresh();
    $c->transferResult = 1001;
    $c->domains['example.sk'] = ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['OLD-R'], 'tech' => ['OLD-T']], 'clID' => 'OTHER-REG', 'exDate' => '2027-01-10'];
    return $c;
};
$complete = function ($c) { $c->domains['example.sk']['clID'] = FakeClient::CLID; $c->domains['example.sk']['status'] = ['ok']; };

$c = $pending();
$r = nicsk_TransferDomain($tr);
$check('T pending transfer (1001) -> nothing changed yet', ($r['success'] ?? false) && !$only($c->calls, 'dupdate') && !$only($c->calls, 'ccreate'), json_encode([$r, $c->calls]));
$check('T TransferSync while pending -> no change', nicsk_TransferSync($tr) === [] && !$only($c->calls, 'dupdate'));
$complete($c);
$r = nicsk_TransferSync($tr);
$d = $c->domains['example.sk'];
$check('T TransferSync completed (full params) -> locked, contacts replaced', ($r['completed'] ?? false) && $d['status'] === ['clientTransferProhibited']
    && $isNewOf($d['registrant'], 5) && $c->contacts[$d['registrant']]['name'] === 'Ján Novák' && $d['contacts'] == ['admin' => [$d['registrant']], 'tech' => [$d['registrant']]], json_encode([$r, $d, $c->calls]));
$c->calls = [];
nicsk_TransferSync($tr);
$check('T TransferSync again -> nothing sent', !$only($c->calls, 'dupdate') && !$only($c->calls, 'ccreate'), json_encode($c->calls));

// T2: TransferSync with domain fields only (as the WHMCS sync docs list them) -> client details
// from GetClientsDetails, legal form from the additional domain fields
$c = $pending();
$complete($c);
$GLOBALS['localapi'] = ['GetClientsDetails' => [5 => ['result' => 'success', 'client' => ['firstname' => 'Eva', 'lastname' => 'Malá', 'companyname' => '', 'email' => 'eva@example.com',
    'address1' => 'Dlhá 5', 'address2' => '', 'city' => 'Žilina', 'state' => '', 'postcode' => '01001', 'countrycode' => 'SK', 'phonenumberformatted' => '+421.905111222']]]];
Capsule::$data['tbldomainsadditionalfields'] = [['domainid' => 7, 'name' => 'legalForm', 'value' => 'Individual'], ['domainid' => 7, 'name' => 'birthDate', 'value' => '1975-03-04']];
$r = nicsk_TransferSync(['domainid' => 7, 'sld' => 'example', 'tld' => 'sk', 'domain' => 'example.sk', 'regperiod' => 1]);
$d = $c->domains['example.sk'];
$new = $c->contacts[$d['registrant']] ?? [];
$check('T2 domain-only params -> data from WHMCS, contacts replaced', ($r['completed'] ?? false) && $isNewOf($d['registrant'], 5) && ($new['name'] ?? '') === 'Eva Malá'
    && ($new['city'] ?? '') === 'Žilina' && ($new['voice'] ?? '') === '+421.905111222' && ($new['ident'] ?? '') === '1975-03-04' && $d['status'] === ['clientTransferProhibited'], json_encode([$r, $d, $new, $c->calls]));

// T3: takeover impossible (no legal form) -> logged, the transfer still completes and gets locked
$c = $pending();
$complete($c);
Capsule::$data['tbldomainsadditionalfields'] = [];
$GLOBALS['activity'] = [];
$r = nicsk_TransferSync(['domainid' => 7, 'sld' => 'example', 'tld' => 'sk', 'domain' => 'example.sk', 'regperiod' => 1]);
$check('T3 takeover failure -> completed, locked, logged', ($r['completed'] ?? false) && $c->domains['example.sk']['status'] === ['clientTransferProhibited'] && $c->domains['example.sk']['registrant'] === 'OLD-R'
    && preg_grep('/replacing the contacts failed: The .sk legal form/', $GLOBALS['activity']), json_encode([$r, $GLOBALS['activity']]));

// I: Sync
$c = $fresh();
$c->domains['example.sk'] = ['registrant' => 'A', 'contacts' => [], 'clID' => 'OTHER-REG', 'exDate' => '2027-01-10'];
$check('I transferred away', nicsk_Sync($base) === ['transferredAway' => true]);
$c->domains['example.sk']['clID'] = 'pru-1';
$check('I active (clID case-insensitive)', nicsk_Sync($base) === ['active' => true, 'expirydate' => '2027-01-10']);
$c->authErrors = true;
$r = nicsk_Sync($base);
$check('I 2201 -> error, not transferred away', isset($r['error']) && !isset($r['transferredAway']), json_encode($r));

// N: auth codes masked in the module log (Client::redact, password as WHMCS replace value)
$GLOBALS['modulelog'] = [];
$fake = new class(['username' => 'u', 'password' => 'S3cret!', 'hostname' => 'ssl://epp.ote.sk-nic.sk']) extends NicSk\Epp\Client {
    public function logPublic($a, $b, $c)
    {
        $log = new ReflectionMethod(NicSk\Epp\Client::class, 'log');
        if (PHP_VERSION_ID < 80100) {
            $log->setAccessible(true); // needed before 8.1, deprecated since 8.5
        }
        $log->invoke($this, $a, $b, $c);
    }
};
$fake->logPublic('eppUpdateDomainRequest', '<domain:authInfo><domain:pw><![CDATA[Ab1#cd]]></domain:pw></domain:authInfo>', '<contact:pw>Q&amp;w9</contact:pw>');
$entry = $GLOBALS['modulelog'][0] ?? [];
$check('N auth codes redacted, password passed for masking', isset($entry[2]) && strpos($entry[2] . $entry[3], 'Ab1#cd') === false && strpos($entry[2] . $entry[3], 'Q&amp;w9') === false && in_array('S3cret!', (array) $entry[5], true), json_encode($entry));

// Scenarios with other settings / the CLIENTAREA constant, each in its own process.
foreach (['--tech', '--clientarea'] as $sub) {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $sub, $subExit);
    if ($subExit !== 0) {
        $fail++;
    }
}
$finish();
