<?php
// A fake SK-NIC EPP client for the offline tests: keeps domains and contacts in arrays and answers
// with real response classes parsed from SK-NIC-style frames.
use NicSk\Vendor\Metaregistrar\EPP\eppDomain;
use NicSk\Vendor\Metaregistrar\EPP\eppException;
use NicSk\Epp\Client;
use NicSk\Epp\Connection;
use NicSk\Epp\ContactIdent;
use NicSk\Epp\InfoContactResponse;
use NicSk\Epp\InfoDomainResponse;

/** A Connection without a socket: records what it is asked to do, and fails as told. */
class FakeConnection extends Connection
{
    public $log = []; public $fail = [];
    public function connect($hostname = null, $port = null) { $this->log[] = 'connect'; $this->connected = true; return true; }
    public function login($usecdata = false) { $this->log[] = 'login'; $this->loggedin = true; return true; }
    public function logout() { $this->log[] = 'logout'; $this->loggedin = false; return true; }
    public function disconnect() { $this->log[] = 'disconnect'; return parent::disconnect(); }
    public function request($eppRequest) {
        $name = (new ReflectionClass($eppRequest))->getShortName();
        $this->log[] = $name;
        if (isset($this->fail[$name])) throw $this->fail[$name];
        $r = new \NicSk\Vendor\Metaregistrar\EPP\eppResponse();
        $r->loadXML('<?xml version="1.0"?><epp xmlns="urn:ietf:params:xml:ns:epp-1.0"><response><result code="1000"><msg>ok</msg></result></response></epp>');
        return $r;
    }
}

/** The library's own request handling, on an answer that is not XML. */
class UnreadableConnection extends Connection
{
    public $unreadable;
    public function __construct(string $command) { parent::__construct(); $this->unreadable = $command; }
    public function connect($hostname = null, $port = null) { return $this->connected = true; }
    public function login($usecdata = false) { return $this->unreadable === 'login' ? parent::login($usecdata) : $this->loggedin = true; }
    public function logout() { return true; }
    public function write($content) { return true; }
    public function read($nonBlocking = false) { return '<epp><respon'; }
}

class FakeClient extends Client
{
    const CLID = 'PRU-1';
    public $domains = []; public $contacts = []; public $calls = []; public $seq = 0; public $authErrors = false; public $lockErrors = false; public $transferResult = 1000;
    public $transferError = null; public $loseRenewAnswer = false; public $renewError = null; public $infoErrorAfterRenew = null; private $infoError = null;
    /** @var FakeConnection[] connections opened by commands this class does not fake (hostInfo(), hello()) */
    public $connections = []; public $nextFail = []; public $nextConnection = null; public $onInfo = null;
    private $conn;
    public function __construct(?string $registrarId = self::CLID) { parent::__construct(['username' => 'epp_user', 'password' => 'x', 'registrarId' => $registrarId]); $this->conn = new Connection(); }
    protected function newConnection(): Connection { if ($c = $this->nextConnection) { $this->nextConnection = null; return $c; } $c = new FakeConnection(); $c->fail = $this->nextFail; $this->nextFail = []; return $this->connections[] = $c; }
    private function xml($inner, $ext = '') { return '<?xml version="1.0"?><epp xmlns="urn:ietf:params:xml:ns:epp-1.0"><response><result code="1000"><msg>ok</msg></result><resData>' . $inner . '</resData>' . ($ext ? "<extension>$ext</extension>" : '') . '<trID><svTRID>x</svTRID></trID></response></epp>'; }
    private function load($class, $xml) { $r = new $class(); $r->loadXML($xml); $r->setXpath($this->conn->getServices()); $r->setXpath($this->conn->getExtensions()); return $r; }
    public function domainInfo(string $domain, ?string $authInfo = null): InfoDomainResponse {
        $this->calls[] = "info $domain";
        if ($this->onInfo) ($this->onInfo)($authInfo);
        if ($this->infoError) { $e = $this->infoError; $this->infoError = null; throw $e; }
        if ($this->authErrors) throw new eppException('Authorization error', 2201);
        if (!isset($this->domains[$domain])) throw new eppException('Object does not exist', 2303);
        $d = $this->domains[$domain];
        // As on OT&E: a wrong auth code is refused on our own domains too, a missing one is not.
        if ($authInfo !== null && isset($d['pw']) && $authInfo !== $d['pw']) throw new eppException('Error 2202: Invalid authorisation code.', 2202);
        $c = ''; foreach ($d['contacts'] as $t => $ids) foreach ($ids as $id) $c .= "<domain:contact type=\"$t\">$id</domain:contact>";
        $s = ''; foreach ($d['status'] ?? ['ok'] as $st) $s .= "<domain:status s=\"$st\"/>";
        return $this->load(InfoDomainResponse::class, $this->xml("<domain:infData xmlns:domain=\"urn:ietf:params:xml:ns:domain-1.0\"><domain:name>$domain</domain:name>$s<domain:registrant>{$d['registrant']}</domain:registrant>$c<domain:clID>{$d['clID']}</domain:clID><domain:crDate>" . ($d['crDate'] ?? '2020-01-01T00:00:00.0Z') . "</domain:crDate><domain:exDate>{$d['exDate']}T23:59:59.0Z</domain:exDate>" . (isset($d['trDate']) ? "<domain:trDate>{$d['trDate']}</domain:trDate>" : '') . '</domain:infData>',
            empty($d['redemption']) ? '' : '<rgp:infData xmlns:rgp="urn:ietf:params:xml:ns:rgp-1.0"><rgp:rgpStatus s="redemptionPeriod"/></rgp:infData>'));
    }
    public function contactInfo(string $id): InfoContactResponse {
        $this->calls[] = "cinfo $id";
        $c = $this->contacts[strtoupper($id)] ?? null;
        if (!$c) throw new eppException('Object does not exist', 2303);
        if ($c['clID'] !== self::CLID) throw new eppException('Authorization error', 2201);
        $e = function ($v) { return htmlspecialchars((string) $v, ENT_XML1); };
        $streets = ''; foreach ($c['streets'] as $st) $streets .= '<contact:street>' . $e($st) . '</contact:street>';
        $identEl = $c['legalForm'] === ContactIdent::CORP ? 'corpIdent' : 'persIdent';
        $ident = '<skContactIdent:infData xmlns:skContactIdent="' . ContactIdent::NS . '"><skContactIdent:legalForm>' . $c['legalForm'] . '</skContactIdent:legalForm><skContactIdent:identValue>'
            . ($c['ident'] !== null ? "<skContactIdent:$identEl>{$e($c['ident'])}</skContactIdent:$identEl>" : '') . '</skContactIdent:identValue></skContactIdent:infData>';
        return $this->load(InfoContactResponse::class, $this->xml("<contact:infData xmlns:contact=\"urn:ietf:params:xml:ns:contact-1.0\"><contact:id>$id</contact:id><contact:status s=\"ok\"/><contact:postalInfo type=\"loc\"><contact:name>{$e($c['name'])}</contact:name>" . ($c['org'] !== '' ? "<contact:org>{$e($c['org'])}</contact:org>" : '') . "<contact:addr>$streets<contact:city>{$e($c['city'])}</contact:city>" . ($c['sp'] !== '' ? "<contact:sp>{$e($c['sp'])}</contact:sp>" : '') . "<contact:pc>{$e($c['pc'])}</contact:pc><contact:cc>{$c['cc']}</contact:cc></contact:addr></contact:postalInfo>" . ($c['voice'] !== '' ? "<contact:voice>{$c['voice']}</contact:voice>" : '') . "<contact:email>{$c['email']}</contact:email><contact:clID>{$c['clID']}</contact:clID></contact:infData>", $ident));
    }
    public function addContact(string $id, array $data, ContactIdent $ident, string $clID = self::CLID) { $this->contacts[$id] = $data + ['clID' => $clID, 'legalForm' => $ident->getLegalForm(), 'ident' => $ident->getIdent()]; }
    public function contactCreate(array $data, ContactIdent $ident): string { $id = 'NEW-' . (++$this->seq); $this->calls[] = "ccreate $id"; $this->addContact($id, $data, $ident); return $id; }
    public function contactUpdate(string $id, array $data) { $this->calls[] = "cupdate $id"; $this->contacts[strtoupper($id)] = $data + $this->contacts[strtoupper($id)]; }
    public function domainUpdate(string $domain, ?eppDomain $add = null, ?eppDomain $remove = null, ?eppDomain $change = null) {
        $desc = [];
        foreach ([[$remove, 'rem'], [$add, 'add']] as [$obj, $op]) {
            if (!$obj) continue;
            foreach ((array) $obj->getContacts() as $h) {
                $t = $h->getContactType(); $id = $h->getContactHandle();
                if ($op === 'rem') $this->domains[$domain]['contacts'][$t] = array_values(array_diff($this->domains[$domain]['contacts'][$t] ?? [], [$id]));
                else $this->domains[$domain]['contacts'][$t][] = $id;
                $desc[] = "$op $t $id";
            }
        }
        foreach ([[$remove, 'rem'], [$add, 'add']] as [$obj, $op]) {
            if (!$obj) continue;
            foreach ((array) $obj->getStatuses() as $st) {
                if ($this->lockErrors) throw new eppException('Status prohibits operation', 2304);
                $cur = array_values(array_diff($this->domains[$domain]['status'] ?? ['ok'], ['ok', $st]));
                $this->domains[$domain]['status'] = $op === 'add' ? array_merge($cur, [$st]) : ($cur ?: ['ok']);
                $desc[] = "$op status $st";
            }
        }
        if ($change && $change->getRegistrant()) { $this->domains[$domain]['registrant'] = $change->getRegistrant(); $desc[] = 'chg registrant ' . $change->getRegistrant(); }
        if ($change && $change->getAuthorisationCode()) { $desc[] = 'chg authinfo'; }
        $this->domains[$domain]['contacts'] = array_filter($this->domains[$domain]['contacts'] ?? []);
        $this->calls[] = "dupdate $domain: " . implode(', ', $desc);
    }
    public function domainCheck(array $domains): array { $o = []; foreach ($domains as $d) $o[$d] = ['available' => !isset($this->domains[$d]), 'reason' => null]; return $o; }
    public function ensureHosts(array $nameservers, string $domain): void { $this->calls[] = 'ensureHosts ' . implode(',', $nameservers); }
    public function domainCreate(string $domain, int $years, string $registrant, array $contacts, array $nameservers, string $authInfo, array $dsRecords = []) { if (isset($this->domains[$domain])) throw new eppException('Object exists', 2302); $this->calls[] = "dcreate $domain $years reg=$registrant " . json_encode($contacts); $this->domains[$domain] = ['registrant' => $registrant, 'contacts' => $contacts, 'clID' => self::CLID, 'exDate' => date('Y-m-d', strtotime("+$years years")), 'crDate' => gmdate('Y-m-d\TH:i:s.0\Z')]; }
    public function domainTransfer(string $domain, string $authInfo, int $years = 1) {
        $this->calls[] = "dtransfer $domain $years";
        if ($this->transferError) throw $this->transferError;
        if ($this->transferResult === 1000) $this->domains[$domain]['clID'] = self::CLID; else $this->domains[$domain]['status'] = ['pendingTransfer'];
        return $this->load(\NicSk\Vendor\Metaregistrar\EPP\eppResponse::class, str_replace('code="1000"', 'code="' . $this->transferResult . '"', $this->xml('')));
    }
    public function domainRenew(string $domain, string $currentExpiry, int $years) {
        $this->calls[] = "drenew $domain $currentExpiry $years";
        $this->infoError = $this->infoErrorAfterRenew;
        if ($this->renewError) throw $this->renewError;
        $this->domains[$domain]['exDate'] = date('Y-m-d', strtotime("$currentExpiry +$years years"));
        if ($this->loseRenewAnswer) throw new eppException('Empty XML document when receiving data!');
    }
    public function domainRestore(string $domain) { $this->calls[] = "drestore $domain"; unset($this->domains[$domain]['redemption']); }
    public function hostCreate(string $host, array $ipAddresses = []) { $this->calls[] = "hcreate $host"; }
    public function hostUpdate(string $host, array $addIps, array $removeIps, ?string $newName = null) { $this->calls[] = "hupdate $host"; }
    public function hostDelete(string $host) { $this->calls[] = "hdelete $host"; }
}
