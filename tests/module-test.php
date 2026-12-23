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

use NicSk\Epp\Client;
use NicSk\Epp\ContactIdent;
use NicSk\Vendor\Metaregistrar\EPP\eppException;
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
    // The renewal warnings are not replaced by "Please try again later"
    $stored = (gmdate('Y') + 1) . '-01-10';
    $c->domains['example.sk']['exDate'] = Capsule::$data['tbldomains'][0]['expirydate'] = $stored;
    $c->renewError = new RuntimeException('Could not connect to ssl://host with /path/client.key');
    $r = nicsk_RenewDomain($base);
    $check('M no answer to a renewal -> the warning, without the connection details', strpos($r['error'] ?? '', 'before retrying') !== false && strpos($r['error'], '/path') === false, json_encode($r));
    $c->domains['example.sk']['exDate'] = (gmdate('Y') + 2) . '-01-10';
    $r = nicsk_RenewDomain($base);
    $check('M already renewed -> the warning', strpos($r['error'] ?? '', 'Correct the expiry date in WHMCS') !== false, json_encode($r));
    $check('M other failures stay generic', strpos(nicsk_error(new RuntimeException('secret path'))['error'], 'secret') === false);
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

// B: own contact in every role, another name for the registrant only -> another contact for that role
// on this domain; the old contact is not touched and stays admin and tech
$own = function (array $domain = []) use ($fresh) {
    $c = $fresh();
    $c->addContact('WH-X', cdata('Jan', 'Novak', 'b1@example.com'), pers());
    owned('WH-X', 5, 'b1@example.com');
    $c->domains['example.sk'] = $domain + ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X'], 'tech' => ['WH-X']], 'clID' => FakeClient::CLID, 'exDate' => '2027-01-10'];
    $c->domains['second.sk'] = $c->domains['example.sk'];
    return $c;
};
$old = person('Jan', 'Novak', 'b1@example.com');
$anna = person('Anna', 'Nagyova', 'b2@example.com');
$born = ['additionalfields' => ['legalForm' => 'Individual', 'birthDate' => '1990-05-06']] + $base;
$c = $own();
$r = nicsk_SaveContactDetails($born + ['contactdetails' => ['Registrant' => $anna, 'Admin' => $old, 'Tech' => $old]]);
$d = $c->domains['example.sk'];
$check('B other registrant name -> new contact with the new birth date, old contact untouched', ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $d['registrant'] === 'NEW-1'
    && $d['contacts'] == ['admin' => ['WH-X'], 'tech' => ['WH-X']] && $c->contacts['NEW-1']['ident'] === '1990-05-06' && $c->contacts['WH-X']['name'] === 'Jan Novak', json_encode([$r, $d, $c->calls]));
$check('B the client\'s other domain keeps its registrant', $c->domains['second.sk']['registrant'] === 'WH-X' && count($only($c->calls, 'dupdate')) === 1, json_encode($c->calls));

// B3: only the identifier changed in the additional fields -> new contact in every role of the person
$c = $own();
$r = nicsk_SaveContactDetails($born + ['contactdetails' => ['Registrant' => $old, 'Admin' => $old, 'Tech' => $old]]);
$d = $c->domains['example.sk'];
$check('B3 other birth date -> new contact, no update in place', ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $d['registrant'] === 'NEW-1' && $d['contacts'] == ['admin' => ['NEW-1'], 'tech' => ['NEW-1']]
    && $c->contacts['NEW-1']['ident'] === '1990-05-06' && $c->contacts['WH-X']['ident'] === '1980-01-02', json_encode([$r, $d, $c->calls]));

// B4: person -> company, all roles filled in alike
$c = $own();
$firm = ['First Name' => '', 'Last Name' => '', 'Company Name' => 'Firma s.r.o.'] + person('', '', 'b4@example.com');
$r = nicsk_SaveContactDetails(['additionalfields' => ['legalForm' => 'Company', 'corpIdent' => '12345678']] + $base + ['contactdetails' => ['Registrant' => $firm, 'Admin' => $firm, 'Tech' => $firm]]);
$d = $c->domains['example.sk'];
$check('B4 company instead of a person -> one new CORP contact', ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $only($c->calls, 'ccreate') === ['ccreate NEW-1'] && $d['registrant'] === 'NEW-1'
    && $d['contacts'] == ['admin' => ['NEW-1'], 'tech' => ['NEW-1']] && $c->contacts['NEW-1']['legalForm'] === 'CORP' && $c->contacts['NEW-1']['ident'] === '12345678', json_encode([$r, $d, $c->calls]));

// B5: missing additional fields: a new address is fine, a new name is refused
$c = $own();
$noFields = ['additionalfields' => []] + $base;
$r = nicsk_SaveContactDetails($noFields + ['contactdetails' => ['Registrant' => $anna]]);
$check('B5 other name without legal form -> refused, nothing sent', isset($r['error']) && !preg_grep('/^(cupdate|ccreate|dupdate)/', $c->calls), json_encode([$r, $c->calls]));
$r = nicsk_SaveContactDetails($noFields + ['contactdetails' => ['Registrant' => person('JAN', 'Novak', 'b5@example.com', 'Kosice')]]);
$check('B5 address and email -> updated in place, name and identifier as the registry has them', ($r['success'] ?? false) && $only($c->calls, 'cupdate') === ['cupdate WH-X'] && !$only($c->calls, 'ccreate')
    && [$c->contacts['WH-X']['name'], $c->contacts['WH-X']['ident'], $c->contacts['WH-X']['city'], $c->contacts['WH-X']['email']] === ['Jan Novak', '1980-01-02', 'Kosice', 'b5@example.com'], json_encode([$r, $c->contacts, $c->calls]));

// B6: another person as admin -> not with the previous person's birth date; another address for the
// admin only -> the registrant's contact is not changed
$c = $own();
$r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $old, 'Admin' => person('Peter', 'Maly', 'b6@example.com'), 'Tech' => $old]]);
$d = $c->domains['example.sk'];
$check('B6 other admin name -> new contact without identifier', ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $d['registrant'] === 'WH-X' && $d['contacts'] == ['tech' => ['WH-X'], 'admin' => ['NEW-1']]
    && $c->contacts['NEW-1']['ident'] === null, json_encode([$r, $d, $c->contacts, $c->calls]));
$c = $own();
$r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $old, 'Admin' => person('Jan', 'Novak', 'b1@example.com', 'Kosice'), 'Tech' => $old]]);
$d = $c->domains['example.sk'];
$check('B6 other admin address -> own contact for the admin', ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $d['registrant'] === 'WH-X' && $d['contacts'] == ['tech' => ['WH-X'], 'admin' => ['NEW-1']]
    && $c->contacts['NEW-1']['ident'] === '1980-01-02' && $c->contacts['WH-X']['city'] === 'Bratislava', json_encode([$r, $d, $c->calls]));

// B8: another address for the registrant only -> roles left as shown follow their common contact
$c = $own();
$moved = person('Jan', 'Novak', 'b1@example.com', 'Kosice');
$r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $moved, 'Admin' => $old, 'Tech' => $old]]);
$check('B8 registrant address only, common contact -> one update in place', ($r['success'] ?? false) && $only($c->calls, 'cupdate') === ['cupdate WH-X'] && !preg_grep('/^(ccreate|dupdate)/', $c->calls), json_encode([$r, $c->calls]));

// B9: a contact about to be updated is not reused for another role that wants its present data
$c = $own(['contacts' => ['admin' => ['WH-Y']]]);
$c->addContact('WH-Y', cdata('Jan', 'Novak', 'b1@example.com', 'Zilina'), pers());
owned('WH-Y', 6, 'b1@example.com');
$r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $moved, 'Admin' => $old]]);
$admin = $c->domains['example.sk']['contacts']['admin'];
$check('B9 the admin gets a contact with the entered address', ($r['success'] ?? false) && $admin === ['NEW-1'] && $c->contacts['NEW-1']['city'] === 'Bratislava' && $c->contacts['WH-X']['city'] === 'Kosice', json_encode([$r, $admin, $c->calls]));

// B7: a domain moved to another WHMCS client keeps the contact -> the previous client cannot edit it in
// place any more: at once for the domain the contact was created for, else from the next Sync on
$move = person('Jan', 'Novak', 'b1@example.com', 'Kosice');
$second = ['id' => 8, 'domain' => 'second.sk', 'registrar' => 'nicsk', 'status' => 'Active', 'userid' => 6];
$c = $own();
Capsule::$data['tbldomains'][] = $second;
Capsule::$data['mod_nicsk_contacts'][0]['domain'] = 'second.sk';
$r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $move, 'Admin' => $move, 'Tech' => $move]]);
$check('B7 contact created for a domain that was moved -> new contact, shared contact untouched', ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $c->domains['example.sk']['registrant'] === 'NEW-1'
    && $c->domains['second.sk']['registrant'] === 'WH-X', json_encode([$r, $c->domains, $c->calls]));
$c = $own();
Capsule::$data['tbldomains'][] = $second;
nicsk_Sync($base);
$check('B7 Sync of the owner\'s own domain -> owner kept', nicsk_contactOwner('WH-X') === 5);
nicsk_Sync(['sld' => 'second', 'domainid' => 8, 'userid' => 6] + $base);
$check('B7 Sync of the moved domain -> contact shared', nicsk_contactOwner('WH-X') === NICSK_SHARED_CONTACT);
$r = nicsk_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $move, 'Admin' => $move, 'Tech' => $move]]);
$check('B7 then the previous client gets a new contact', ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $c->domains['example.sk']['registrant'] === 'NEW-1' && $c->contacts['WH-X']['city'] === 'Bratislava', json_encode([$r, $c->calls]));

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
    && $d['contacts']['admin'] === ['NEW-1'] && nicsk_contactOwner('NEW-1') === 5 && $c->contacts['NEW-1']['ident'] === null && $d['registrant'] === 'WH-X', json_encode([$r, $d, $c->calls]));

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

// T2b: WHMCS stores client data HTML-encoded and decodes it for the registrar functions only, not for GetClientsDetails;
// an order may name another contact of the client as the registrant, as RegisterDomain and TransferDomain get it
$domainOnly = ['domainid' => 7, 'sld' => 'example', 'tld' => 'sk'];
$encoded = ['firstname' => 'Pat', 'lastname' => 'O&#039;Brien', 'address1' => '1 &quot;A&quot; Street', 'state' => 'California', 'statecode' => 'CA', 'countrycode' => 'US'] + $GLOBALS['localapi']['GetClientsDetails'][5]['client'];
$individual = [['domainid' => 7, 'name' => 'legalForm', 'value' => 'Individual'], ['domainid' => 7, 'name' => 'birthDate', 'value' => '1975-03-04']];
$c = $pending();
$complete($c);
Capsule::$data['tbldomainsadditionalfields'] = $individual;
$plain = $GLOBALS['localapi']['GetClientsDetails'][5]['client'];
$GLOBALS['localapi']['GetClientsDetails'][5]['client'] = $encoded;
nicsk_TransferSync($domainOnly);
$new = $c->contacts[$c->domains['example.sk']['registrant']] ?? [];
$check('T2b HTML-encoded client data -> decoded', ($new['name'] ?? '') === "Pat O'Brien" && $new['streets'] === ['1 "A" Street'] && $new['sp'] === 'CA', json_encode([$new, $GLOBALS['activity']]));
$GLOBALS['localapi']['GetClientsDetails'][5]['client'] = $plain;
$c = $pending();
$complete($c);
Capsule::$data['tbldomainsadditionalfields'] = $individual;
Capsule::$data['tbldomains'][0]['orderid'] = 3;
Capsule::$data['tblorders'] = [['id' => 3, 'contactid' => 11]];
$GLOBALS['clientsdetails'] = ['5:11' => ['firstname' => 'Zoe', 'lastname' => 'Iná', 'email' => 'zoe@example.com'] + $plain];
nicsk_TransferSync($domainOnly);
$new = $c->contacts[$c->domains['example.sk']['registrant']] ?? [];
$check('T2b the registrant contact of the order is used', ($new['name'] ?? '') === 'Zoe Iná' && $new['email'] === 'zoe@example.com', json_encode([$new, $GLOBALS['activity']]));
unset(Capsule::$data['tblorders']);

// T3: takeover impossible (no legal form) -> logged, the transfer still completes and gets locked
$c = $pending();
$complete($c);
Capsule::$data['tbldomainsadditionalfields'] = [];
$GLOBALS['activity'] = [];
$r = nicsk_TransferSync(['domainid' => 7, 'sld' => 'example', 'tld' => 'sk', 'domain' => 'example.sk', 'regperiod' => 1]);
$check('T3 takeover failure -> completed, locked, logged', ($r['completed'] ?? false) && $c->domains['example.sk']['status'] === ['clientTransferProhibited'] && $c->domains['example.sk']['registrant'] === 'OLD-R'
    && preg_grep('/replacing the contacts failed: The .sk legal form/', $GLOBALS['activity']), json_encode([$r, $GLOBALS['activity']]));

// T4: a failed transfer request that went through all the same -> success; anything else stays an error
$lost = new eppException('Empty XML document when receiving data!');
$foreign = ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['OLD-R'], 'tech' => ['OLD-T']], 'clID' => 'OTHER-REG', 'exDate' => '2027-01-10'];
$ours = ['clID' => FakeClient::CLID] + $foreign;
$ago = function ($days) { return gmdate('Y-m-d\TH:i:s.0\Z', time() - $days * 86400); };
$other = ['id' => 40, 'domain' => 'example.sk', 'registrar' => 'nicsk', 'status' => 'Active', 'userid' => 6];
foreach ([
    'answer lost, domain ours since' => [$lost, ['trDate' => $ago(0)] + $ours, null, true],
    'no connection, domain ours for long' => [new RuntimeException('Could not connect'), ['trDate' => $ago(60)] + $ours, null, false],
    'answer lost, ours since, auth code changed by the transfer' => [$lost, ['trDate' => $ago(0), 'pw' => 'Other1'] + $ours, null, true],
    'login refused (2502), ours since 3 days' => [new eppException('Session limit exceeded', 2502), ['trDate' => $ago(3)] + $ours, null, false],
    'answer lost, ours since before the request' => [$lost, ['trDate' => $ago(0.01)] + $ours, null, false],
    'no connection, ours since 3 days' => [new RuntimeException('Could not connect'), ['trDate' => $ago(3)] + $ours, null, false],
    'no connection, pendingTransfer, wrong auth code' => [new RuntimeException('Could not connect'), ['status' => ['pendingTransfer'], 'pw' => 'Other1'] + $foreign, null, false],
    'retry (2300), pendingTransfer, wrong auth code' => [new eppException('Object pending transfer', 2300), ['status' => ['pendingTransfer'], 'pw' => 'Other1'] + $foreign, null, false],
    'answer lost, ours, no transfer date' => [$lost, $ours, null, false],
    'answer lost, pendingTransfer' => [$lost, ['status' => ['pendingTransfer']] + $foreign, null, true],
    'answer lost, still at the other registrar' => [$lost, $foreign, null, false],
    'retry (2300), pendingTransfer' => [new eppException('Object pending transfer', 2300), ['status' => ['pendingTransfer']] + $foreign, null, true],
    'retry (2106), ours, transferred an hour ago' => [new eppException('Not eligible for transfer', 2106), ['trDate' => $ago(0.05)] + $ours, null, true],
    '2106, ours for long' => [new eppException('Not eligible for transfer', 2106), ['trDate' => $ago(60)] + $ours, null, false],
    '2106, ours, never transferred' => [new eppException('Not eligible for transfer', 2106), $ours, null, false],
    '2202 wrong auth code, ours' => [new eppException('Invalid authorization information', 2202), ['trDate' => $ago(0.05)] + $ours, null, false],
    'answer lost, ours, but another client holds it' => [$lost, ['trDate' => $ago(0)] + $ours, $other, false],
    '2106, ours since, by another client\'s pending order' => [new eppException('Not eligible for transfer', 2106), ['trDate' => $ago(0.05)] + $ours, ['status' => 'Pending'] + $other, false],
] as $label => [$error, $state, $row, $wantOk]) {
    $c = $fresh();
    $c->transferError = $error;
    $c->domains['example.sk'] = $state;
    if ($row) Capsule::$data['tbldomains'][] = $row;
    $r = nicsk_TransferDomain($tr);
    $finished = strpos($c->domains['example.sk']['registrant'], 'NEW-') === 0;
    $check("T4 $label -> " . ($wantOk ? 'success' : 'error'), ($wantOk ? ($r === ['success' => true]) : (Client::isTransportError($error)
            ? strpos($r['error'] ?? '', 'No answer from SK-NIC to the transfer request') === 0 && !isset($r['success']) : $r === ['error' => $error->getMessage()]))
        && count($only($c->calls, 'dtransfer')) === 1 && $finished === ($wantOk && $state['clID'] === FakeClient::CLID), json_encode([$r, $c->calls]));
}

$c = $fresh();
$c->transferError = $lost;
$c->domains['example.sk'] = ['status' => ['pendingTransfer']] + $foreign;
// SK-NIC completes it, and changes the code, before the domain:info with the code
$c->onInfo = function ($authInfo) use ($c, $ours, $ago) { if ($authInfo !== null) $c->domains['example.sk'] = ['trDate' => $ago(0), 'pw' => 'Changed'] + $ours; };
$r = nicsk_TransferDomain($tr);
$check('T4 answer lost, completed between the two domain:info -> success, finished', $r === ['success' => true] && strpos($c->domains['example.sk']['registrant'], 'NEW-') === 0, json_encode([$r, $c->calls]));

// T4b: WHMCS cancels the domain and tells the client when TransferSync answers failed: not for a domain that has just moved
foreach (['transferred, but not to our Registrar ID' => [$ago(0), 'error'], 'not transferred' => [$ago(60), 'failed'], 'never transferred' => [null, 'failed']] as $label => [$trDate, $want]) {
    $c = $fresh();
    $c->domains['example.sk'] = array_filter(['trDate' => $trDate]) + $foreign;
    $r = nicsk_TransferSync($tr);
    $check("T4b $label -> $want", isset($r[$want]) && !isset($r[$want === 'error' ? 'failed' : 'error']), json_encode($r));
}

// T5: TransferSync never takes over a domain that another live row or client holds
$c = $pending();
$complete($c);
Capsule::$data['tbldomains'][] = $other;
$r = nicsk_TransferSync($tr);
$check('T5 another client holds the domain -> error, nothing changed', isset($r['error']) && !isset($r['completed']) && !preg_grep('/^(dupdate|ccreate|cupdate)/', $c->calls), json_encode([$r, $c->calls]));
Capsule::$data['tbldomains'][1]['status'] = 'Cancelled';
$check('T5 the other row is not live -> completed', nicsk_TransferSync($tr)['completed'] ?? false);

// U: renewal, with the WHMCS expiry date as the reference. The dates are in the future whenever this runs.
$y = (int) gmdate('Y') + 1;
$next = ($y + 1) . '-01-10';
$renew = function (string $registry, string $stored, array $domain = []) use ($fresh) {
    $c = $fresh();
    $c->domains['example.sk'] = $domain + ['registrant' => 'WH-X', 'contacts' => [], 'clID' => FakeClient::CLID, 'exDate' => $registry];
    Capsule::$data['tbldomains'][0]['expirydate'] = $stored;
    return $c;
};
$lost = new eppException('Empty XML document when receiving data!');
$c = $renew("$y-01-10", "$y-01-08");
$c->loseRenewAnswer = true;
$r = nicsk_RenewDomain($base);
$check('U answer lost, the expiry date has moved -> success, sent once', ($r['success'] ?? false) && !isset($r['error']) && $c->calls === ['info example.sk', "drenew example.sk $y-01-10 1", 'info example.sk'], json_encode([$r, $c->calls]));
$c = $renew("$y-01-10", "$y-01-10");
$c->renewError = $lost;
$r = nicsk_RenewDomain($base);
$check('U no answer, the expiry date has not moved -> error with a warning, not repeated', strpos($r['error'] ?? '', 'No answer from SK-NIC') === 0 && strpos($r['error'], 'before retrying') !== false && !isset($r['success']) && count($only($c->calls, 'drenew')) === 1, json_encode([$r, $c->calls]));
$c->renewError = null;
$check('U ... and the retry renews', (nicsk_RenewDomain($base)['success'] ?? false) && count($only($c->calls, 'drenew')) === 2, json_encode($c->calls));
$c = $renew("$y-01-10", "$y-01-10");
$c->renewError = new eppException('Object status prohibits operation', 2304);
$r = nicsk_RenewDomain($base);
$check('U EPP error -> the error, no second domain:info', isset($r['error']) && !isset($r['success']) && $c->calls === ['info example.sk', "drenew example.sk $y-01-10 1"], json_encode([$r, $c->calls]));
$c = $renew("$y-01-10", "$y-01-08");
$c->loseRenewAnswer = true;
$c->infoErrorAfterRenew = $lost;
$r1 = nicsk_RenewDomain($base);
$c->loseRenewAnswer = false;
$c->infoErrorAfterRenew = null;
$r2 = nicsk_RenewDomain($base);
$check('U answer lost and SK-NIC cannot be asked -> error says so; retry not renewed again, message says what to do', isset($r2['error']) && strpos($r1['error'] ?? '', 'unknown whether') !== false && $only($c->calls, 'drenew') === ["drenew example.sk $y-01-10 1"] && strpos($r2['error'], 'Correct the expiry date in WHMCS') !== false, json_encode([$r1, $r2, $c->calls]));
Capsule::$data['tbldomains'][0]['expirydate'] = $next;
$r = nicsk_RenewDomain($base);
// The domain sync has moved the WHMCS date, and WHMCS keeps the failed renewal in its module queue with a retry button.
$check('U retry after the sync -> still not renewed again', strpos($r['error'] ?? '', 'No renewal was sent') === 0 && count($only($c->calls, 'drenew')) === 1, json_encode([$r, $c->calls]));
$r = nicsk_RenewDomain($base);
$check('U ... told once, a renewal after that is sent', ($r['success'] ?? false) && array_slice($only($c->calls, 'drenew'), -1) === ["drenew example.sk $next 1"], json_encode([$r, $c->calls]));
$check('U ... and nothing is left behind', !array_filter(Capsule::$data['tbldomains_extra'] ?? []), json_encode(Capsule::$data));
$c = $renew("$y-01-10", "$y-01-10");
$c->renewError = $lost;
nicsk_RenewDomain($base);
$extra = Capsule::$data['tbldomains_extra'] ?? [];
$check('U lost renewal remembered with the date before it', count($extra) === 1 && strpos(reset($extra)['value'], "$y-01-10") !== false, json_encode($extra));
$c->domains['example.sk']['exDate'] = Capsule::$data['tbldomains'][0]['expirydate'] = $next;
foreach ($extra as $i => $row) Capsule::$data['tbldomains_extra'][$i]['value'] = json_encode(['time' => time() - 31 * 86400] + json_decode($row['value'], true));
$c->renewError = null;
$check('U a lost renewal of more than 30 days ago does not stop the next one', (nicsk_RenewDomain($base)['success'] ?? false), json_encode($c->calls));
// Not done, renewed by the retry, and paid for once more within the 30 days.
$c = $renew("$y-01-10", "$y-01-10");
$c->renewError = $lost;
nicsk_RenewDomain($base);
$c->renewError = null;
nicsk_RenewDomain($base);
Capsule::$data['tbldomains'][0]['expirydate'] = $next;
$r = nicsk_RenewDomain($base);
$check('U lost renewal made up for by the retry -> a further one is not stopped', ($r['success'] ?? false) && count($only($c->calls, 'drenew')) === 3, json_encode([$r, $c->calls]));
$c = $renew("$y-01-10", '0000-00-00');
$check('U no WHMCS date -> renewed as before', (nicsk_RenewDomain($base)['success'] ?? false) && count($only($c->calls, 'drenew')) === 1);
$c = $renew("$y-01-10", "$y-01-10", ['redemption' => true]);
$c->loseRenewAnswer = true;
nicsk_RenewDomain($base);
$c->loseRenewAnswer = false;
$r = nicsk_RenewDomain($base);
$check('U redemption: restored, renewed once, retry refused', isset($r['error']) && $only($c->calls, 'drestore') === ['drestore example.sk'] && $only($c->calls, 'drenew') === ["drenew example.sk $y-01-10 1"], json_encode([$r, $c->calls]));
$c = $renew("$y-01-10", "$y-01-10");
$check('U restored earlier, renewal not sent then -> renewed now', (nicsk_RenewDomain($base)['success'] ?? false) && !$only($c->calls, 'drestore') && count($only($c->calls, 'drenew')) === 1);
// An expiry date that has passed is not that of a lost renewal, however old the WHMCS date is.
$expired = gmdate('Y-m-d', time() - 10 * 86400);
$c = $renew($expired, gmdate('Y-m-d', strtotime("$expired -1 year")), ['redemption' => true]);
$r = nicsk_RenewDomain($base);
$check('U expired and a year behind in WHMCS -> restored and renewed', ($r['success'] ?? false) && $only($c->calls, 'drestore') && $only($c->calls, 'drenew') === ["drenew example.sk $expired 1"], json_encode([$r, $c->calls]));

// I: Sync
$c = $fresh();
$c->domains['example.sk'] = ['registrant' => 'A', 'contacts' => [], 'clID' => 'OTHER-REG', 'exDate' => '2027-01-10'];
$check('I transferred away', nicsk_Sync($base) === ['transferredAway' => true]);
// Wrong or empty Registrar ID (the EPP user name is used then): our contact as registrant -> error
foreach (['wrong' => 'PRU-9', 'empty' => ''] as $label => $id) {
    foreach (['recorded' => true, 'not recorded' => false] as $known => $isKnown) {
        $fresh();
        $c = new FakeClient($id);
        nicsk_epp($c);
        $c->addContact('WH-X', cdata('Jan', 'Novak', 'i1@example.com'), pers());
        if ($isKnown) owned('WH-X', 5, 'i1@example.com');
        $c->domains['example.sk'] = ['registrant' => 'WH-X', 'contacts' => [], 'clID' => FakeClient::CLID, 'exDate' => '2027-01-10'];
        $r = nicsk_Sync($base);
        $check("I $label Registrar ID, our contact ($known) -> error, not transferred away", isset($r['error']) && !isset($r['transferredAway']) && strpos($r['error'], 'Registrar ID') !== false, json_encode($r));
    }
}
$c = $fresh();
$c->addContact('WH-X', cdata('Jan', 'Novak', 'i1@example.com'), pers());
$c->domains['example.sk'] = ['registrant' => 'WH-X', 'contacts' => [], 'clID' => 'OTHER-REG', 'exDate' => '2027-01-10'];
$r = nicsk_Sync($base);
$check('I right Registrar ID, transferred away with our registrant -> transferred away', $r === ['transferredAway' => true], json_encode($r));
$c = $fresh();
$c->domains['example.sk'] = ['registrant' => 'A', 'contacts' => [], 'clID' => 'pru-1', 'exDate' => '2027-01-10'];
$check('I active (clID case-insensitive)', nicsk_Sync($base) === ['active' => true, 'expirydate' => '2027-01-10']);
$c->authErrors = true;
$r = nicsk_Sync($base);
$check('I 2201 -> error, not transferred away', isset($r['error']) && !isset($r['transferredAway']), json_encode($r));

// K: keepalive and transport failures of the session (Client::connection(), Client::request())
$idle = function (Client $c) { (new ReflectionProperty(Client::class, 'lastActivity'))->setValue($c, time() - Client::KEEPALIVE_SECONDS - 60); };
$c = new FakeClient();
$c->hostInfo('ns1.example.net');
$check('K one read per command, no upstream retries', $c->connections[0]->getRetry() === 0 && $c->connections[0]->getTimeout() === 30);
$idle($c);
$c->hostInfo('ns1.example.net');
$c->hostInfo('ns1.example.net');
$check('K idle session -> exactly one hello', count($c->connections) === 1 && $c->connections[0]->log === ['connect', 'login', 'eppInfoHostRequest', 'eppHelloRequest', 'eppInfoHostRequest', 'eppInfoHostRequest'], json_encode($c->connections[0]->log));
$idle($c);
$c->connections[0]->log = [];
$c->connections[0]->fail = ['eppHelloRequest' => new eppException('Unexpected closed connection by remote host...')];
$r = $c->hostInfo('ns1.example.net');
$check('K failed hello -> dropped without logout, command runs on a new connection', $r->getResultCode() == 1000 && $c->connections[0]->log === ['eppHelloRequest', 'disconnect']
    && count($c->connections) === 2 && $c->connections[1]->log === ['connect', 'login', 'eppInfoHostRequest'], json_encode([$c->connections[0]->log, $c->connections[1]->log ?? null]));
foreach (['timeout' => [new eppException('Empty XML document when receiving data!'), 2], 'server closing (2500)' => [new eppException('Command failed; server closing connection', 2500), 2], 'EPP error (2303)' => [new eppException('Object does not exist', 2303), 1]] as $label => [$error, $connections]) {
    $c = new FakeClient();
    $c->nextFail = ['eppInfoHostRequest' => $error];
    $thrown = null;
    try { $c->hostInfo('ns1.example.net'); } catch (eppException $e) { $thrown = $e; }
    $c->connections[0]->fail = [];
    $c->hostInfo('ns1.example.net');
    $dropped = $connections === 2;
    $check("K $label -> " . ($dropped ? 'not repeated, next command on a new connection' : 'connection kept'), $thrown === $error && count($c->connections) === $connections
        && !in_array('logout', $c->connections[0]->log, true) && in_array('disconnect', $c->connections[0]->log, true) === $dropped
        && count(array_keys($c->connections[0]->log, 'eppInfoHostRequest', true)) === ($dropped ? 1 : 2), json_encode($c->connections[0]->log));
}

// O: the management check applies wherever the admin area or the command line is not recognised
$fresh();
Capsule::$data['tbldomains'][0]['status'] = 'Expired';
$refused = function (string $sapi) use ($base) { try { nicsk_assertClientMayManage($base, $sapi); return false; } catch (InvalidArgumentException $e) { return true; } };
$check('O command line -> exempt, unknown environment -> refused', !$refused('cli') && $refused('fpm-fcgi') && $refused('apache2handler'));
Capsule::$data['tbldomains'][0]['status'] = 'Active';
$check('O unknown environment, manageable domain -> allowed', !$refused('fpm-fcgi'));
// An IDN stored in Unicode in tbldomains is found by its A-label
Capsule::$data['tbldomains'][] = ['id' => 50, 'domain' => 'bücher.sk', 'registrar' => 'nicsk', 'status' => 'Active', 'userid' => 6];
if (extension_loaded('intl')) $check('O IDN row of another client found', nicsk_domainHeldElsewhere('xn--bcher-kva.sk', 7, 5) && !nicsk_domainHeldElsewhere('xn--bcher-kva.sk', 50, 6));
define('ADMINAREA', true);
Capsule::$data['tbldomains'][0]['status'] = 'Expired';
$check('O admin area -> exempt', !$refused('fpm-fcgi'));

// N: auth codes masked in the module log (Client::redact, password as WHMCS replace value)
$GLOBALS['modulelog'] = [];
$fake = new class(['username' => 'u', 'password' => 'S3cret!', 'hostname' => 'ssl://epp.ote.sk-nic.sk']) extends NicSk\Epp\Client {
    public function logPublic($a, $b, $c)
    {
        (new ReflectionMethod(NicSk\Epp\Client::class, 'log'))->invoke($this, $a, $b, $c);
    }
};
$fake->logPublic('eppUpdateDomainRequest', '<domain:authInfo><domain:pw><![CDATA[Ab1#cd]]></domain:pw></domain:authInfo>', '<contact:pw>Q&amp;w9</contact:pw>');
$entry = $GLOBALS['modulelog'][0] ?? [];
$check('N auth codes redacted, password passed for masking', isset($entry[2]) && strpos($entry[2] . $entry[3], 'Ab1#cd') === false && strpos($entry[2] . $entry[3], 'Q&amp;w9') === false && in_array('S3cret!', (array) $entry[5], true), json_encode($entry));

// Scenarios with other settings / the CLIENTAREA constant, each in its own process.
// K: an answer that is not XML is an eppException, whatever other code does with libxml, and leaves no error handler behind
foreach ([true, false] as $internal) {
    foreach (['command', 'login'] as $command) {
        $c = $fresh();
        $c->nextConnection = new UnreadableConnection($command);
        $before = libxml_use_internal_errors($internal);
        $handler = set_error_handler(null);
        restore_error_handler();
        try { $c->hostInfo('ns1.example.net'); $e = null; } catch (\Throwable $e) {}
        $after = set_error_handler(null);
        restore_error_handler();
        while ($after !== $handler) { restore_error_handler(); $after = set_error_handler(null); restore_error_handler(); $left = true; }
        libxml_use_internal_errors($before);
        $check('K unreadable ' . $command . ' answer' . ($internal ? ', libxml errors internal' : ''), $e instanceof eppException && empty($left) && Client::isTransportError($e), $e ? get_class($e) . ' ' . $e->getMessage() . (empty($left) ? '' : ', error handler left') : 'no exception');
        unset($left);
    }
}

foreach (['--tech', '--clientarea'] as $sub) {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $sub, $subExit);
    if ($subExit !== 0) {
        $fail++;
    }
}
$finish();
