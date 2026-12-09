<?php
// Runs bin/sync-contacts.php against the fake EPP client and WHMCS stand-ins: it is copied into a
// temporary [WHMCS]/modules/registrars/nicsk/bin/ next to a fake init.php, which loads the module
// and writes mod_nicsk_contacts to a file at exit. Usage: php tests/sync-test.php
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__);

$tmp = sys_get_temp_dir() . '/nicsk-sync-' . getmypid();
@mkdir("$tmp/modules/registrars/nicsk/bin", 0700, true);
copy("$root/bin/sync-contacts.php", "$tmp/modules/registrars/nicsk/bin/sync-contacts.php");
$out = "$tmp/contacts.json";
$e = function ($v) { return var_export($v, true); };

// The fake [WHMCS]/init.php: WHMCS stand-ins, a Registrar loader that hands the module the fake
// client, the test data, and a dump of mod_nicsk_contacts when the script exits.
file_put_contents("$tmp/init.php", '<?php
namespace WHMCS\Module {
    class Registrar {
        public function load($module) { require_once ' . $e("$root/nicsk.php") . '; nicsk_epp($GLOBALS["fakeClient"]); }
    }
}
namespace {
    require ' . $e(__DIR__ . '/whmcs-stubs.php') . ';
    require ' . $e("$root/vendor/autoload.php") . ';
    require ' . $e(__DIR__ . '/fake-client.php') . ';
    use NicSk\Epp\ContactIdent;
    use WHMCS\Database\Capsule;

    Capsule::$data = [
        "tblregistrars" => [["registrar" => "nicsk", "setting" => "ClientCert", "value" => "/x"], ["registrar" => "nicsk", "setting" => "TechContact", "value" => "REG-TECH"]],
        "tbldomains" => [
            ["id" => 1, "userid" => 5, "domain" => "a.sk", "registrar" => "nicsk", "status" => "Active"],
            ["id" => 2, "userid" => 6, "domain" => "b.sk", "registrar" => "nicsk", "status" => "Active"],
            ["id" => 3, "userid" => 5, "domain" => "c.sk", "registrar" => "nicsk", "status" => "Active"],
        ],
        "mod_nicsk_contacts" => [
            ["EPPid" => "WH-B", "legalForm" => "PERS", "ident" => "1980-01-02", "email" => "b@example.com", "name" => "B", "userid" => 7],
            ["EPPid" => "WH-A", "legalForm" => "PERS", "ident" => "1980-01-02", "email" => "a@example.com", "name" => "A", "userid" => null],
            ["EPPid" => "WH-OLD", "legalForm" => "PERS", "ident" => null, "email" => "old@example.com", "name" => "Old", "userid" => 0],
        ],
    ];
    $c = new FakeClient();
    $p = new ContactIdent("PERS", "1980-01-02");
    foreach (["WH-A" => "a", "WH-B" => "b", "WH-S" => "s", "REG-TECH" => "noc"] as $id => $n) {
        $c->addContact($id, ["name" => strtoupper($n), "org" => "", "streets" => ["S 1"], "city" => "C", "sp" => "", "pc" => "1", "cc" => "SK", "voice" => "", "email" => "$n@example.com"], $p);
    }
    // a.sk and c.sk belong to client 5, b.sk to client 6; WH-S is the admin of a.sk and b.sk.
    $c->domains = [
        "a.sk" => ["registrant" => "WH-A", "contacts" => ["admin" => ["WH-S"], "tech" => ["REG-TECH"]], "clID" => FakeClient::CLID, "exDate" => "2027-01-01"],
        "b.sk" => ["registrant" => "WH-B", "contacts" => ["admin" => ["WH-S"], "tech" => ["REG-TECH"]], "clID" => FakeClient::CLID, "exDate" => "2027-01-01"],
        "c.sk" => ["registrant" => "WH-A", "contacts" => ["admin" => ["WH-A"]], "clID" => FakeClient::CLID, "exDate" => "2027-01-01"],
    ];
    $GLOBALS["fakeClient"] = $c;
    register_shutdown_function(function () { file_put_contents(' . $e($out) . ', json_encode(array_values(Capsule::$data["mod_nicsk_contacts"]))); });
}
');

exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmp/modules/registrars/nicsk/bin/sync-contacts.php") . ' 2>&1', $lines, $rc);
echo '  | ' . implode("\n  | ", $lines) . "\n";
$rows = [];
foreach (json_decode((string) @file_get_contents($out), true) ?: [] as $row) {
    $rows[$row['EPPid']] = (int) $row['userid'];
}

$fail = 0;
$check = function ($name, $cond) use (&$fail) { echo ($cond ? 'OK    ' : 'FAIL  ') . "$name\n"; if (!$cond) $fail++; };
$check('script exit code 0', $rc === 0);
$check('contact of one client (owner unknown so far) stored with that client', ($rows['WH-A'] ?? null) === 5);
$check('contact on two clients\' domains stored as shared (0)', ($rows['WH-S'] ?? null) === 0);
$check('contact the table knows for another client -> shared (0)', ($rows['WH-B'] ?? null) === 0);
$check('registrar tech contact not stored', !isset($rows['REG-TECH']));
$check('unrelated row untouched', ($rows['WH-OLD'] ?? null) === 0);

array_map('unlink', array_merge(glob("$tmp/*.*"), glob("$tmp/modules/registrars/nicsk/bin/*")));
@rmdir("$tmp/modules/registrars/nicsk/bin"); @rmdir("$tmp/modules/registrars/nicsk"); @rmdir("$tmp/modules/registrars"); @rmdir("$tmp/modules"); @rmdir($tmp);

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
