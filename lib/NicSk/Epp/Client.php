<?php

namespace NicSk\Epp;

use NicSk\Vendor\Metaregistrar\EPP\eppCheckContactRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppCheckDomainRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppCheckHostRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppContact;
use NicSk\Vendor\Metaregistrar\EPP\eppContactHandle;
use NicSk\Vendor\Metaregistrar\EPP\eppContactPostalInfo;
use NicSk\Vendor\Metaregistrar\EPP\eppCreateDomainRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppCreateHostRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppDeleteContactRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppDeleteDomainRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppDeleteHostRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppDnssecUpdateDomainRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppDomain;
use NicSk\Vendor\Metaregistrar\EPP\eppException;
use NicSk\Vendor\Metaregistrar\EPP\eppHelloRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppHost;
use NicSk\Vendor\Metaregistrar\EPP\eppInfoContactRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppInfoDomainRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppInfoHostRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppRenewRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppResponse;
use NicSk\Vendor\Metaregistrar\EPP\eppRgpRestoreRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppSecdns;
use NicSk\Vendor\Metaregistrar\EPP\eppStatus;
use NicSk\Vendor\Metaregistrar\EPP\eppTransferRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainRequest;
use NicSk\Vendor\Metaregistrar\EPP\eppUpdateHostRequest;
use RuntimeException;

/**
 * Thin SK-NIC EPP client on top of Metaregistrar's php-epp-client.
 *
 * One session per instance: the first command logs in, and the destructor (Metaregistrar's)
 * logs out. SK-NIC drops a session after 300 seconds without a command, so a session idle for
 * longer than KEEPALIVE_SECONDS gets a <hello> first, and is reopened if that fails. After a
 * transport failure (a timeout, a closed connection) the connection is dropped without a logout, so
 * the next command starts on a new one and cannot read the late answer of the failed command.
 *
 * Has no WHMCS dependency, so the bin/ scripts can use it outside WHMCS too. Inside WHMCS every
 * command and response goes to the module log through logModuleCall().
 */
class Client
{
    const PROD_HOST = 'ssl://epp.sk-nic.sk';
    const OTE_HOST = 'ssl://epp.ote.sk-nic.sk';
    const PORT = 700;
    const KEEPALIVE_SECONDS = 240;

    /** EPP result codes */
    const OBJECT_EXISTS = 2302;
    const OBJECT_DOES_NOT_EXIST = 2303;
    const AUTHORIZATION_ERROR = 2201;
    const INVALID_AUTH_CODE = 2202;
    /** 2500-2502: the server closes the connection after the answer */
    const SERVER_CLOSING = 2500;

    /** @var array */
    private $settings;

    /** @var Connection|null */
    private $connection;

    /** @var int */
    private $lastActivity = 0;

    /**
     * @param array $settings hostname, port, username, password, timeout (seconds), logModule
     *                        (logModuleCall module name, default 'nicsk'), logFile (optional
     *                        Metaregistrar raw log file), certFile / keyFile / certPassword
     *                        (optional TLS client certificate registered in the Registrar Console,
     *                        PEM; keyFile may be empty when the key is in certFile), registrarId
     *                        (the clID of the registry objects when the EPP login is a separate
     *                        EPP user, e.g. login example_epp_user for registrar PRU-1234567;
     *                        default: the username)
     */
    public function __construct(array $settings)
    {
        if (empty($settings['username']) || !isset($settings['password'])) {
            throw new RuntimeException('SK-NIC EPP username and password are not configured.');
        }
        $this->settings = $settings + [
            'hostname' => self::PROD_HOST,
            'port' => self::PORT,
            'timeout' => 30,
            'logModule' => 'nicsk',
            'logFile' => null,
            'certFile' => null,
            'keyFile' => null,
            'certPassword' => null,
            'registrarId' => null,
        ];
        self::peerName((string) $this->settings['hostname']);
    }

    /**
     * The TLS peer name of an EPP host setting ('ssl://epp.sk-nic.sk' -> 'epp.sk-nic.sk').
     * Only ssl:// and tls:// hosts are accepted: a plain tcp:// host would send the password
     * unencrypted, and Connection::connect() verifies the server certificate only on a TLS stream.
     */
    public static function peerName(string $hostname): string
    {
        if (!preg_match('#^(?:ssl|tls)://([a-z0-9.-]+)$#i', trim($hostname), $m)) {
            throw new RuntimeException('The EPP host must be ssl://hostname or tls://hostname, not ' . $hostname . '.');
        }
        return strtolower($m[1]);
    }

    public function getUsername(): string
    {
        return (string) $this->settings['username'];
    }

    /**
     * The registrar id (clID) of our objects: the registrarId setting, else the EPP username.
     */
    public function getRegistrarId(): string
    {
        $id = trim((string) $this->settings['registrarId']);
        return $id !== '' ? $id : $this->getUsername();
    }

    /**
     * Whether a domain/contact/host clID is this registrar account. Registrar ids are compared
     * case-insensitively.
     */
    public function isOurs(?string $clientId): bool
    {
        return $clientId !== null && strcasecmp(trim($clientId), $this->getRegistrarId()) === 0;
    }

    public function disconnect(): void
    {
        try {
            $this->connection?->logout();
        } catch (\Throwable $e) {
            // The session may already be gone; nothing to do.
        }
        $this->drop();
    }

    /**
     * Closes the connection without a logout: after a transport failure the logout would wait for an
     * answer too, or read the late answer of the failed command.
     */
    private function drop(): void
    {
        try {
            $this->connection?->disconnect();
        } catch (\Throwable $e) {
        }
        $this->connection = null;
        $this->lastActivity = 0;
    }

    public function __destruct()
    {
        $this->disconnect();
    }

    /**
     * Sends a command and returns the response. Throws eppException for an EPP error result
     * (the code is the EPP result code), and an eppException with a code below 2000 or a
     * RuntimeException when the connection fails. The command is not repeated then: the registry may
     * have executed it.
     */
    public function request(eppRequest $request): eppResponse
    {
        $connection = $this->connection();
        $action = (new \ReflectionClass($request))->getShortName();

        try {
            $response = $connection->request($request);
        } catch (\Throwable $e) {
            $failed = $e instanceof eppException ? $e->getResponse() : null;
            $this->log($action, $request->saveXML(), $failed instanceof \DOMDocument ? $failed->saveXML() : $e->getMessage());
            if (self::isTransportError($e) || (int) $e->getCode() >= self::SERVER_CLOSING) {
                $this->drop();
            }
            throw $e;
        }

        $this->lastActivity = time();
        $this->log($action, $request->saveXML(), $response ? $response->saveXML() : '');

        if (!$response instanceof eppResponse) {
            $this->drop();
            throw new RuntimeException('No response from the SK-NIC EPP server for ' . $action . '.');
        }

        return $response;
    }

    /**
     * Sends a <hello>, which keeps the session alive.
     */
    public function hello(): void
    {
        $this->connection();
        $this->sendHello();
    }

    /**
     * The <hello> on the open connection, which is dropped if it fails. Must not call connection(),
     * which calls this for the keepalive.
     */
    private function sendHello(): void
    {
        try {
            $this->connection->request(new eppHelloRequest());
        } catch (\Throwable $e) {
            $this->drop();
            throw $e;
        }
        $this->lastActivity = time();
    }

    /**
     * Whether the command got no EPP answer (a timeout, a closed connection, an unreadable answer), so
     * it is unknown whether the registry executed it. EPP error results have codes from 2000.
     */
    public static function isTransportError(\Throwable $e): bool
    {
        return !$e instanceof eppException || (int) $e->getCode() < 2000;
    }

    // ----------------------------------------------------------------------------------------
    // Domain
    // ----------------------------------------------------------------------------------------

    /**
     * @param string[] $domains
     * @return array<string, array{available: bool, reason: string|null}> keyed by lower-case name
     */
    public function domainCheck(array $domains): array
    {
        $response = $this->request(new eppCheckDomainRequest(array_values($domains)));
        $result = [];
        foreach ((array) $response->getCheckedDomains() as $checked) {
            $result[strtolower((string) $checked['domainname'])] = [
                'available' => (bool) $checked['available'],
                'reason' => $checked['reason'],
            ];
        }
        return $result;
    }

    public function domainInfo(string $domain, ?string $authInfo = null): InfoDomainResponse
    {
        $object = new eppDomain($domain);
        if ($authInfo !== null && $authInfo !== '') {
            $object->setAuthorisationCode($authInfo);
        }
        $response = $this->request(new eppInfoDomainRequest($object));
        if (!$response instanceof InfoDomainResponse) {
            throw new RuntimeException('Unexpected domain:info response class ' . get_class($response));
        }
        return $response;
    }

    /**
     * @param string[] $nameservers hostnames (host objects must exist, see ensureHosts())
     * @param array<int, array{keyTag: mixed, alg: mixed, digestType: mixed, digest: string}> $dsRecords
     */
    public function domainCreate(string $domain, int $years, string $registrant, array $contacts, array $nameservers, string $authInfo, array $dsRecords = [])
    {
        $object = new eppDomain($domain, $registrant);
        $object->setPeriod(max(1, min(10, $years)));
        foreach ($contacts as $type => $ids) {
            foreach ((array) $ids as $id) {
                $object->addContact(new eppContactHandle($id, $type));
            }
        }
        foreach ($nameservers as $ns) {
            $object->addHost(new eppHost($ns));
        }
        $object->setAuthorisationCode($authInfo);
        foreach ($dsRecords as $ds) {
            $object->addSecdns(self::secdns($ds));
        }
        return $this->request(new eppCreateDomainRequest($object));
    }

    /**
     * @param string $currentExpiry YYYY-MM-DD, the domain's current expiry date
     */
    public function domainRenew(string $domain, string $currentExpiry, int $years)
    {
        $object = new eppDomain($domain);
        $object->setPeriod(max(1, min(10, $years)));
        return $this->request(new eppRenewRequest($object, $currentExpiry));
    }

    /**
     * Transfer request. SK-NIC executes it at once when the auth code is right (result 1000);
     * a 1001 (action pending) result is also possible according to the documentation's example.
     * The period is required: without it SK-NIC answers 2004 "Minimum transfer renewal period for
     * this suffix is 1 years" (OT&E, 2026-11-21).
     */
    public function domainTransfer(string $domain, string $authInfo, int $years = 1)
    {
        $object = new eppDomain($domain);
        $object->setPeriod(max(1, min(10, $years)));
        $object->setAuthorisationCode($authInfo);
        return $this->request(new eppTransferRequest(eppTransferRequest::OPERATION_REQUEST, $object));
    }

    public function domainUpdate(string $domain, ?eppDomain $add = null, ?eppDomain $remove = null, ?eppDomain $change = null)
    {
        if (!$add && !$remove && !$change) {
            throw new RuntimeException('Nothing to update on ' . $domain . '.');
        }
        return $this->request(new eppUpdateDomainRequest($domain, $add, $remove, $change));
    }

    /**
     * Adds and removes DS records (secDNS-1.1 DS data interface).
     */
    public function domainUpdateDs(string $domain, array $addRecords, array $removeRecords)
    {
        $add = null;
        $remove = null;
        if ($addRecords) {
            $add = new eppDomain($domain);
            foreach ($addRecords as $ds) {
                $add->addSecdns(self::secdns($ds));
            }
        }
        if ($removeRecords) {
            $remove = new eppDomain($domain);
            foreach ($removeRecords as $ds) {
                $remove->addSecdns(self::secdns($ds));
            }
        }
        return $this->request(new eppDnssecUpdateDomainRequest($domain, $add, $remove));
    }

    /**
     * RGP restore of a domain in redemption period. SK-NIC needs no restore report.
     */
    public function domainRestore(string $domain)
    {
        return $this->request(new eppRgpRestoreRequest(new eppDomain($domain)));
    }

    public function domainDelete(string $domain)
    {
        return $this->request(new eppDeleteDomainRequest(new eppDomain($domain)));
    }

    // ----------------------------------------------------------------------------------------
    // Contact
    // ----------------------------------------------------------------------------------------

    /**
     * @param string[] $ids
     * @return array<string, bool> id => available
     */
    public function contactCheck(array $ids): array
    {
        $handles = [];
        foreach ($ids as $id) {
            $handles[] = new eppContactHandle($id);
        }
        return (array) $this->request(new eppCheckContactRequest($handles))->getCheckedContacts();
    }

    public function contactInfo(string $id): InfoContactResponse
    {
        $response = $this->request(new eppInfoContactRequest(new eppContactHandle($id)));
        if (!$response instanceof InfoContactResponse) {
            throw new RuntimeException('Unexpected contact:info response class ' . get_class($response));
        }
        return $response;
    }

    /**
     * Creates a contact and returns its id.
     *
     * @param array $data id, name, org, streets (string[] max 3), city, sp, pc, cc, voice, email, authInfo
     */
    public function contactCreate(array $data, ContactIdent $ident): string
    {
        $contact = new eppContact(self::postalInfo($data), $data['email'] ?? null, $data['voice'] ?? null, null, $data['authInfo'] ?? null);
        $contact->setId($data['id']);

        $response = $this->request(new CreateContactRequest($contact, $ident));
        return (string) ($response->getContactId() ?: $data['id']);
    }

    /**
     * Replaces the postal info, voice and email of a contact. The legal form and identifier
     * cannot be changed: sk-contact-ident-0.2 has no update element.
     *
     * @param array $data name, org, streets, city, sp, pc, cc, voice, email
     */
    public function contactUpdate(string $id, array $data)
    {
        $change = new eppContact(self::postalInfo($data), $data['email'] ?? null, $data['voice'] ?? null);
        return $this->request(new UpdateContactRequest(new eppContactHandle($id), null, null, $change));
    }

    public function contactDelete(string $id)
    {
        return $this->request(new eppDeleteContactRequest(new eppContactHandle($id)));
    }

    // ----------------------------------------------------------------------------------------
    // Host
    // ----------------------------------------------------------------------------------------

    /**
     * @param string[] $hosts
     * @return array<string, bool> lower-case hostname => available (true: no such host object)
     */
    public function hostCheck(array $hosts): array
    {
        $objects = [];
        foreach ($hosts as $host) {
            $objects[] = new eppHost($host);
        }
        $result = [];
        foreach ((array) $this->request(new eppCheckHostRequest($objects))->getCheckedHosts() as $name => $available) {
            $result[strtolower($name)] = (bool) $available;
        }
        return $result;
    }

    public function hostInfo(string $host)
    {
        return $this->request(new eppInfoHostRequest(new eppHost($host)));
    }

    /**
     * @param string[] $ipAddresses
     */
    public function hostCreate(string $host, array $ipAddresses = [])
    {
        return $this->request(new eppCreateHostRequest(new eppHost($host, array_values(array_filter($ipAddresses)))));
    }

    /**
     * @param string[] $addIps
     * @param string[] $removeIps
     */
    public function hostUpdate(string $host, array $addIps, array $removeIps, ?string $newName = null)
    {
        $add = $addIps ? new eppHost($host, array_values($addIps)) : null;
        $remove = $removeIps ? new eppHost($host, array_values($removeIps)) : null;
        $change = $newName !== null ? new eppHost($newName) : null;
        if (!$add && !$remove && !$change) {
            throw new RuntimeException('Nothing to update on host ' . $host . '.');
        }
        return $this->request(new eppUpdateHostRequest(new eppHost($host), $add, $remove, $change));
    }

    public function hostDelete(string $host)
    {
        return $this->request(new eppDeleteHostRequest(new eppHost($host)));
    }

    /**
     * Creates the host objects of the given nameservers that do not exist yet, without IP
     * addresses. A nameserver under the domain itself (a glue record) cannot be created this
     * way: it needs IP addresses, so it has to be registered first (RegisterNameserver).
     *
     * @param string[] $nameservers
     */
    public function ensureHosts(array $nameservers, string $domain): void
    {
        $nameservers = array_values(array_unique(array_map('strtolower', array_filter($nameservers))));
        if (!$nameservers) {
            return;
        }
        $domain = strtolower($domain);
        foreach ($this->hostCheck($nameservers) as $host => $available) {
            if (!$available) {
                continue;
            }
            if ($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain) {
                throw new RuntimeException('The nameserver ' . $host . ' is under ' . $domain
                    . ' and does not exist yet. Register it with its IP addresses first.');
            }
            $this->hostCreate($host);
        }
    }

    // ----------------------------------------------------------------------------------------
    // Helpers
    // ----------------------------------------------------------------------------------------

    /**
     * A domain status for eppDomain::addStatus(). The empty message keeps eppUpdateDomainRequest
     * from passing null to DOMDocument::createElement() (deprecated since PHP 8.1).
     */
    public static function status(string $name): eppStatus
    {
        $status = new eppStatus($name);
        $status->setMessage('');
        return $status;
    }

    /**
     * A random authInfo password: 16 characters with upper- and lower-case letters, digits and at
     * least one symbol. SK-NIC rejects an authInfo without a non-alphanumeric character (2004).
     * The symbols avoid XML-special characters and characters that are awkward to copy or
     * type in a shell (quotes, backslash, $, `, space).
     */
    public static function randomPassword(int $length = 16): string
    {
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '#%+-=@_.:'];
        $all = implode('', $sets);
        $chars = [];
        foreach ($sets as $set) {
            $chars[] = $set[random_int(0, strlen($set) - 1)];
        }
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }

    /**
     * A new contact id: PREFIX-XXXXXXXX. SK-NIC allows A-Z, 0-9, _ and - only, and contact ids
     * are 3-16 characters (contact-1.0 clIDType).
     */
    public static function newContactId(string $prefix): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', $prefix));
        $prefix = substr($prefix !== '' ? $prefix : 'WH', 0, 7);
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $random = '';
        for ($i = 0; $i < 8; $i++) {
            $random .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $prefix . '-' . $random;
    }

    private static function postalInfo(array $data): eppContactPostalInfo
    {
        $streets = array_slice(array_values(array_filter(array_map('trim', (array) ($data['streets'] ?? [])), 'strlen')), 0, 3);
        $province = trim((string) ($data['sp'] ?? ''));
        $org = trim((string) ($data['org'] ?? ''));

        return new eppContactPostalInfo(
            trim((string) $data['name']),
            trim((string) $data['city']),
            strtoupper(trim((string) $data['cc'])),
            $org !== '' ? $org : null,
            $streets,
            $province !== '' ? $province : null,
            trim((string) $data['pc']),
            eppContact::TYPE_AUTO
        );
    }

    private static function secdns(array $ds): eppSecdns
    {
        $secdns = new eppSecdns();
        $secdns->setKeytag((string) $ds['keyTag']);
        $secdns->setAlgorithm((string) $ds['alg']);
        $secdns->setDigestType((string) $ds['digestType']);
        $secdns->setDigest(strtoupper((string) $ds['digest']));
        return $secdns;
    }

    /**
     * A connection object that is not connected yet (the offline tests replace it).
     */
    protected function newConnection(): Connection
    {
        return new Connection(!empty($this->settings['logFile']));
    }

    private function connection(): Connection
    {
        if ($this->connection && $this->lastActivity && time() - $this->lastActivity > self::KEEPALIVE_SECONDS) {
            try {
                $this->sendHello();
            } catch (\Throwable $e) {
                // The connection is gone: a new one is opened below.
            }
        }

        if (!$this->connection) {
            $connection = $this->newConnection();
            if (!empty($this->settings['logFile'])) {
                $connection->setLogFile($this->settings['logFile']);
            }
            $connection->setHostname($this->settings['hostname']);
            $connection->setPort((int) $this->settings['port']);
            $connection->setUsername($this->settings['username']);
            $connection->setPassword($this->settings['password']);
            $connection->setTimeout((int) $this->settings['timeout']);
            // Upstream reads 5 more times after a timeout (6 x 30 seconds).
            $connection->setRetry(0);

            if (!empty($this->settings['certFile'])) {
                foreach (array_filter([$this->settings['certFile'], $this->settings['keyFile']]) as $file) {
                    if (!is_readable($file)) {
                        throw new RuntimeException('The SK-NIC client certificate file ' . $file . ' is not readable.');
                    }
                }
                // The client certificate may be self-signed. The server certificate is verified by
                // Connection::connect() (upstream would turn verify_peer off here, see there).
                $connection->enableCertification($this->settings['certFile'], (string) $this->settings['certPassword'], false,
                    $this->settings['keyFile'] ?: null);
            }

            if (!$connection->connect()) {
                throw new RuntimeException('Could not connect to the SK-NIC EPP server ' . $this->settings['hostname'] . ':' . $this->settings['port']
                    . '. Check that this server\'s IP address is on the access list in the Registrar Console'
                    . (!empty($this->settings['certFile']) ? ' and that the client certificate is registered there.' : '.'));
            }
            try {
                if (!$connection->login()) {
                    throw new RuntimeException('SK-NIC EPP login failed.');
                }
            } catch (eppException $e) {
                $this->log('eppLoginRequest', 'login ' . $this->settings['username'], $e->getMessage());
                throw $e;
            }

            $this->connection = $connection;
            $this->lastActivity = time();
        }

        return $this->connection;
    }

    private function log(string $action, $request, $response): void
    {
        if (!function_exists('logModuleCall')) {
            return;
        }
        $password = (string) $this->settings['password'];
        logModuleCall(
            $this->settings['logModule'],
            $action,
            self::redact((string) $request),
            self::redact((string) $response),
            null,
            $password !== '' ? [$password] : []
        );
    }

    /**
     * EPP XML for the module log: authInfo passwords (domain:pw, contact:pw, login pw / newPW) and
     * birth dates (persIdent) replaced with ***. A domain authInfo in the log would let anyone who
     * can read the log transfer the domain away.
     */
    public static function redact(string $xml): string
    {
        return (string) preg_replace(
            '#(<((?:[\w.-]+:)?(?:pw|newPW|persIdent))\b[^>]*(?<!/)>).*?(</\2\s*>)#s',
            '$1***$3',
            $xml
        );
    }
}
