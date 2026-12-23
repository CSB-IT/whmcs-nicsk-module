<?php
/**
 * WHMCS registrar module for .sk and .org.sk domains via the SK-NIC EPP registry.
 *
 * Built on metaregistrar/php-epp-client (its sknicEppConnection). Every fact comes from a live EPP call, and the only local state is mod_nicsk_contacts, the
 * contacts the module created, so later registrations of the same registrant can reuse them.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/helpers.php';

use NicSk\Vendor\Metaregistrar\EPP\eppDomain;
use NicSk\Vendor\Metaregistrar\EPP\eppException;
use NicSk\Vendor\Metaregistrar\EPP\eppHost;
use NicSk\Epp\Client;
use NicSk\Epp\ContactIdent;
use NicSk\Epp\InfoContactResponse;
use WHMCS\Application\Support\Facades\App;
use WHMCS\Carbon;
use WHMCS\Database\Capsule;
use WHMCS\Domains\DomainLookup\ResultsList;
use WHMCS\Domains\DomainLookup\SearchResult;

function nicsk_MetaData()
{
    return [
        'DisplayName' => 'SK-NIC (.sk)',
        'APIVersion' => '1.1',
    ];
}

function nicsk_getConfigArray()
{
    return [
        'FriendlyName' => [
            'Type' => 'System',
            'Value' => 'SK-NIC (.sk)',
        ],
        'Description' => [
            'Type' => 'System',
            'Value' => 'SK-NIC EPP registrar module for .sk and .org.sk domains. Add this server\'s IP addresses to the access list in the SK-NIC Registrar Console (Settings -> Access list).',
        ],
        'Username' => [
            'FriendlyName' => 'EPP username',
            'Type' => 'text',
            'Size' => '25',
            'Description' => 'The registrar ID, or an EPP-type user created in the Registrar Console (Settings → Users). For the test environment, the OT&E account or its EPP user.',
        ],
        'Password' => [
            'FriendlyName' => 'EPP password',
            'Type' => 'password',
            'Size' => '25',
        ],
        'RegistrarId' => [
            'FriendlyName' => 'Registrar ID',
            'Type' => 'text',
            'Size' => '25',
            'Description' => 'Only if the EPP username is a separate EPP user (Settings → Users): the registrar ID shown in the Registrar Console header, e.g. PRU-1234567. Used to recognise our own domains and contacts. Empty: same as the EPP username.',
        ],
        'TestMode' => [
            'FriendlyName' => 'Test environment (OT&E)',
            'Type' => 'yesno',
            'Description' => 'Use epp.ote.sk-nic.sk instead of epp.sk-nic.sk',
        ],
        'ClientCert' => [
            'FriendlyName' => 'Client certificate (PEM)',
            'Type' => 'text',
            'Size' => '60',
            'Description' => 'Required by SK-NIC: full path of the TLS client certificate (or certificate + key) registered in the Registrar Console (Settings → SSL Certificates). Keep it and its key outside the web root (not in the module folder).',
        ],
        'ClientKey' => [
            'FriendlyName' => 'Client certificate key',
            'Type' => 'text',
            'Size' => '60',
            'Description' => 'Full path of the private key of the client certificate. Empty if the key is in the certificate file.',
        ],
        'ClientKeyPassword' => [
            'FriendlyName' => 'Key passphrase',
            'Type' => 'password',
            'Size' => '25',
            'Description' => 'Only for an encrypted private key.',
        ],
        'ContactPrefix' => [
            'FriendlyName' => 'Contact ID prefix',
            'Type' => 'text',
            'Size' => '7',
            'Default' => 'WH',
            'Description' => 'At most 7 characters (A-Z, 0-9, _). New contacts get PREFIX-XXXXXXXX ids.',
        ],
        'TechContact' => [
            'FriendlyName' => 'Tech contact ID',
            'Type' => 'text',
            'Size' => '16',
            'Description' => 'Optional: an existing contact of yours to use as the tech contact of new domains. Empty: the registrant.',
        ],
        'DebugLog' => [
            'FriendlyName' => 'Raw EPP log file',
            'Type' => 'text',
            'Size' => '60',
            'Description' => 'Optional, for debugging only: absolute path of a file for the raw EPP traffic, outside the WHMCS / web directory (it holds personal data; created with mode 0600). Commands are in the WHMCS module log either way, with passwords and auth codes masked.',
        ],
    ];
}

function nicsk_RegisterDomain($params)
{
    // WHMCS can call RegisterDomain twice for the same domain in one request; the second call returns
    // the first call's result instead of sending a second domain:create.
    static $registered = [];

    $domain = nicsk_domainName($params);
    if (isset($registered[$domain])) {
        return $registered[$domain];
    }

    try {
        $ident = nicsk_identFromParams($params);
        $client = nicsk_epp();

        $nameservers = nicsk_nameserversFromParams($params);
        $client->ensureHosts($nameservers, $domain);

        $userId = nicsk_userId($params);
        $registrant = nicsk_registrantContact(nicsk_contactDataFromParams($params, $ident), $ident, $domain, $userId);
        $contacts = [
            'admin' => [$registrant],
            'tech' => [nicsk_techContact($registrant)],
        ];

        try {
            $client->domainCreate($domain, (int) $params['regperiod'], $registrant, $contacts, $nameservers, Client::randomPassword());
            nicsk_lockNewDomain($client, $domain, null, 'RegisterDomain');
        } catch (eppException $e) {
            // 2302: the domain exists. It counts as registered only if an earlier call of this order
            // did it (a lost response, a retry): ours, with this client's registrant contact, created
            // in the last 30 minutes, and no other WHMCS domain row or client has it. Otherwise this
            // would hand another client's domain to the orderer.
            if (!nicsk_isEppError($e, Client::OBJECT_EXISTS)) {
                throw $e;
            }
            $existing = $client->domainInfo($domain);
            $created = strtotime((string) $existing->getDomainCreateDate());
            if (!$client->isOurs($existing->getDomainClientId())
                || strcasecmp((string) $existing->getDomainRegistrant(), $registrant) !== 0
                || $created === false || time() - $created > 1800
                || nicsk_domainHeldElsewhere($domain, (int) ($params['domainid'] ?? 0), $userId)) {
                throw new RuntimeException($domain . ' is already registered.');
            }
            // The earlier call may have stopped before the lock.
            nicsk_lockNewDomain($client, $domain, $existing, 'RegisterDomain');
        }

        return $registered[$domain] = ['success' => true];
    } catch (\Exception $e) {
        logActivity('nicsk RegisterDomain ' . $domain . ': ' . $e->getMessage());
        return nicsk_error($e);
    }
}

function nicsk_TransferDomain($params)
{
    $domain = nicsk_domainName($params);

    try {
        $authInfo = trim((string) ($params['eppcode'] ?? $params['transfersecret'] ?? ''));
        if ($authInfo === '') {
            return ['error' => 'The EPP / auth code is required for a .sk transfer.'];
        }

        // Checked before the transfer: the contacts are replaced with ours once it completes.
        nicsk_identFromParams($params);
        $client = nicsk_epp();

        // 1000: executed at once, finished here. 1001 (what SK-NIC answers: server-approved, done
        // within a minute): TransferSync finishes it once the domain is ours.
        $info = null;
        $requestedAt = time();
        try {
            $response = $client->domainTransfer($domain, $authInfo, (int) ($params['regperiod'] ?? 1));
            $completed = (int) $response->getResultCode() === 1000;
        } catch (\Exception $e) {
            // The request may have been executed all the same: its answer, or that of an earlier try, was lost.
            $info = nicsk_transferDoneAnyway($client, $domain, $authInfo, $params, $e, $requestedAt);
            if (!$info) {
                if (Client::isTransportError($e)) {
                    logActivity('nicsk TransferDomain ' . $domain . ': ' . $e->getMessage());
                    throw new NicSkNotice('No answer from SK-NIC to the transfer request of ' . $domain . '. Check it at SK-NIC: if it is pending'
                        . ' transfer to us or ours already, set the domain to Pending Transfer in WHMCS and the transfer sync finishes it; a repeated'
                        . ' request may be refused for its auth code then. Otherwise request the transfer again.', 0, $e);
                }
                throw $e;
            }
            $completed = $client->isOurs($info->getDomainClientId());
            logActivity('nicsk TransferDomain ' . $domain . ': ' . $e->getMessage() . ' The domain is '
                . ($completed ? 'already ours' : 'in pendingTransfer') . ' at SK-NIC, so the transfer counts as requested.');
        }

        if ($completed) {
            try {
                $info = $info ?: $client->domainInfo($domain);
            } catch (\Exception $e) {
                logActivity('nicsk TransferDomain ' . $domain . ': transferred; lock and contacts are left to TransferSync: ' . $e->getMessage());
            }
            if ($info) {
                nicsk_finishTransfer($client, $domain, $info, $params, 'TransferDomain');
            }
        }

        return ['success' => true];
    } catch (\Exception $e) {
        logActivity('nicsk TransferDomain ' . $domain . ': ' . $e->getMessage());
        return nicsk_error($e);
    }
}

function nicsk_RenewDomain($params)
{
    $domain = nicsk_domainName($params);

    try {
        $client = nicsk_epp();
        $info = $client->domainInfo($domain);

        // A domain in redemption period is restored first (no restore report needed at SK-NIC).
        if ($info->isInRedemption()) {
            $client->domainRestore($domain);
            $info = $client->domainInfo($domain);
        }

        // Checked after the restore, on the date it left: a restore whose renewal failed is renewed by
        // the retry, a renewal whose answer was lost is not sent (and charged) again. A date that has passed
        // is not that of a lost renewal: a domain in redemption expired weeks ago, a renewal adds a year.
        $expiry = nicsk_date($info->getDomainExpirationDate());
        $years = max(1, min(10, (int) $params['regperiod']));
        $domainId = (int) ($params['domainid'] ?? 0);
        $stored = (string) Capsule::table('tbldomains')->where('id', $domainId)->value('expirydate');
        $inFuture = $expiry > gmdate('Y-m-d');
        if ($inFuture && nicsk_alreadyRenewed($expiry, $stored, $years)) {
            throw new NicSkNotice('No renewal was sent: ' . $domain . ' already expires on ' . $expiry . ' at SK-NIC, but on '
                . substr($stored, 0, 10) . ' in WHMCS, so this ' . $years . '-year renewal was probably done earlier and its answer lost.'
                . ' Correct the expiry date in WHMCS instead of retrying (the domain sync does it if the domain is Active);'
                . ' renewing again after that adds and charges further years.');
        }
        // Said once: whoever runs it again after this wants a further renewal.
        if ($inFuture && nicsk_lostRenewalDone($domainId, $expiry)) {
            nicsk_setLostRenewal($domainId, null);
            throw new NicSkNotice('No renewal was sent: ' . $domain . ' expires on ' . $expiry . ' at SK-NIC, so its earlier'
                . ' renewal that got no answer was done (or it was renewed at the registry since). Run the renewal again only to add and be charged for further years.');
        }

        try {
            $client->domainRenew($domain, $expiry, $years);
        } catch (\Exception $e) {
            if (!nicsk_renewedAnyway($client, $domainId, $domain, $expiry, $years, $e)) {
                throw $e;
            }
            logActivity('nicsk RenewDomain ' . $domain . ': ' . $e->getMessage()
                . ' The expiry date at SK-NIC has moved, so the renewal counts as done.');
        }
        nicsk_setLostRenewal($domainId, null);

        return ['success' => true];
    } catch (\Exception $e) {
        logActivity('nicsk RenewDomain ' . $domain . ': ' . $e->getMessage());
        return nicsk_error($e);
    }
}

function nicsk_GetNameservers($params)
{
    try {
        $nameservers = [];
        foreach (nicsk_epp()->domainInfo(nicsk_domainName($params))->getNameserverNames() as $index => $host) {
            $nameservers['ns' . ($index + 1)] = $host;
        }
        return $nameservers;
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_SaveNameservers($params)
{
    $domain = nicsk_domainName($params);

    try {
        nicsk_assertClientMayManage($params);
        $client = nicsk_epp();
        $wanted = nicsk_nameserversFromParams($params);
        if (!$wanted) {
            return ['error' => 'At least one nameserver is required.'];
        }

        $current = $client->domainInfo($domain)->getNameserverNames();
        $toAdd = array_values(array_diff($wanted, $current));
        $toRemove = array_values(array_diff($current, $wanted));
        if (!$toAdd && !$toRemove) {
            return ['success' => true];
        }

        $client->ensureHosts($toAdd, $domain);

        $add = null;
        if ($toAdd) {
            $add = new eppDomain($domain);
            foreach ($toAdd as $host) {
                $add->addHost(new eppHost($host));
            }
        }
        $remove = null;
        if ($toRemove) {
            $remove = new eppDomain($domain);
            foreach ($toRemove as $host) {
                $remove->addHost(new eppHost($host));
            }
        }

        $client->domainUpdate($domain, $add, $remove);

        return ['success' => true];
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_GetRegistrarLock($params)
{
    try {
        return nicsk_epp()->domainInfo(nicsk_domainName($params))->hasStatus('clientTransferProhibited') ? 'locked' : 'unlocked';
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_SaveRegistrarLock($params)
{
    $domain = nicsk_domainName($params);

    try {
        nicsk_assertClientMayManage($params);
        $client = nicsk_epp();
        $lock = ($params['lockenabled'] ?? '') === 'locked';
        $isLocked = $client->domainInfo($domain)->hasStatus('clientTransferProhibited');

        if ($lock !== $isLocked) {
            $status = new eppDomain($domain);
            $status->addStatus(Client::status('clientTransferProhibited'));
            $client->domainUpdate($domain, $lock ? $status : null, $lock ? null : $status);
        }

        return ['success' => true];
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_GetContactDetails($params)
{
    try {
        $client = nicsk_epp();
        $info = $client->domainInfo(nicsk_domainName($params));

        $roles = ['Registrant' => [(string) $info->getDomainRegistrant()]];
        foreach (['admin' => 'Admin', 'tech' => 'Tech'] as $type => $role) {
            $roles[$role] = $info->getContactIdsByType()[$type] ?? [];
        }

        $cache = [];
        $result = [];
        foreach ($roles as $role => $ids) {
            $id = $ids[0] ?? '';
            if ($id === '') {
                continue;
            }
            if (!array_key_exists($id, $cache)) {
                try {
                    $cache[$id] = $client->contactInfo($id);
                } catch (eppException $e) {
                    // A contact of another registrar (after a transfer) cannot be read without its auth code.
                    $cache[$id] = null;
                }
            }
            $contact = $cache[$id];
            if (!$contact) {
                continue;
            }

            $isCorp = $contact->getLegalForm() === ContactIdent::CORP;
            $name = $contact->getDecodedName();
            [$firstName, $lastName] = $isCorp ? ['', ''] : array_pad(preg_split('/\s+/u', $name, 2), 2, '');
            $streets = $contact->getDecodedStreets();

            $result[$role] = [
                'First Name' => $firstName,
                'Last Name' => $lastName,
                'Company Name' => $isCorp ? ($contact->getDecodedCompanyname() ?: $name) : $contact->getDecodedCompanyname(),
                'Email Address' => (string) $contact->getContactEmail(),
                'Address 1' => $streets[0] ?? '',
                'Address 2' => $streets[1] ?? '',
                'City' => InfoContactResponse::decode($contact->getContactCity()),
                'State' => InfoContactResponse::decode($contact->getContactProvince()),
                'Postcode' => (string) $contact->getContactZipcode(),
                'Country' => (string) $contact->getContactCountrycode(),
                'Phone Number' => (string) $contact->getContactVoice(),
            ];
        }

        return $result;
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_SaveContactDetails($params)
{
    $domain = nicsk_domainName($params);

    try {
        nicsk_assertClientMayManage($params);
        $client = nicsk_epp();
        $info = $client->domainInfo($domain);
        $details = $params['contactdetails'] ?? [];
        $userId = nicsk_userId($params);

        $registrantId = (string) $info->getDomainRegistrant();
        $registrant = null;
        try {
            $registrant = $client->contactInfo($registrantId);
            if (!$client->isOurs($registrant->getContactClientId()) || !nicsk_contactEditableBy($registrantId, $userId)) {
                $registrant = null;
            }
        } catch (eppException $e) {
            if (!nicsk_isEppError($e, Client::AUTHORIZATION_ERROR) && !nicsk_isEppError($e, Client::OBJECT_DOES_NOT_EXIST)) {
                throw $e;
            }
        }

        if (!$registrant) {
            // The registrant is not ours (a transferred domain), or not recorded for this WHMCS client
            // (another client's, shared, or of unknown owner): a registrant contact of this client from
            // the entered details, and our contacts in place of the previous ones.
            if (empty($details['Registrant'])) {
                return ['error' => 'The registrant of ' . $domain . ' cannot be changed in place; enter the registrant details to replace it.'];
            }
            $ident = nicsk_identFromParams($params);
            $data = nicsk_contactDataFromDetails($details['Registrant'], $ident->isCorp());
            $newRegistrant = nicsk_registrantContact($data, $ident, $domain, $userId);
            nicsk_takeOverContacts($domain, $info, $newRegistrant);
            return ['success' => true];
        }

        // Everything is checked and planned before the first command that changes something.
        [$updates, $replacements] = nicsk_planContactChanges($client, $info, $registrant, $params);

        $wanted = [];
        // Not reused: contacts about to get other data below.
        $changing = array_map('strtoupper', array_map('strval', array_keys($updates)));
        foreach ($replacements as $type => [$data, $ident]) {
            $wanted[$type] = nicsk_registrantContact($data, $ident, $domain, $userId, $type, $changing);
        }
        if ($wanted) {
            nicsk_setDomainContacts($domain, $info, $wanted);
        }
        foreach ($updates as $id => [$data, $ident]) {
            $client->contactUpdate((string) $id, $data);
            nicsk_storeContact((string) $id, $ident, $data, null);
        }

        return ['success' => true];
    } catch (\Exception $e) {
        logModuleCall('nicsk', 'SaveContactDetails', $params['contactdetails'] ?? [], $e->getMessage());
        return nicsk_error($e);
    }
}

function nicsk_GetEPPCode($params)
{
    $domain = nicsk_domainName($params);

    try {
        nicsk_assertClientMayManage($params);
        // A new auth code each time: the old one may be known to someone else.
        $authInfo = Client::randomPassword();
        $change = new eppDomain($domain);
        $change->setAuthorisationCode($authInfo);
        nicsk_epp()->domainUpdate($domain, null, null, $change);

        return ['eppcode' => $authInfo];
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_RegisterNameserver($params)
{
    try {
        nicsk_assertClientMayManage($params);
        nicsk_epp()->hostCreate(nicsk_childNameserver($params), [trim((string) $params['ipaddress'])]);
        return ['success' => true];
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_ModifyNameserver($params)
{
    try {
        nicsk_assertClientMayManage($params);
        $current = trim((string) $params['currentipaddress']);
        $new = trim((string) $params['newipaddress']);
        nicsk_epp()->hostUpdate(
            nicsk_childNameserver($params),
            $new !== '' ? [$new] : [],
            $current !== '' ? [$current] : []
        );
        return ['success' => true];
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_DeleteNameserver($params)
{
    try {
        nicsk_assertClientMayManage($params);
        nicsk_epp()->hostDelete(nicsk_childNameserver($params));
        return ['success' => true];
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_RequestDelete($params)
{
    try {
        nicsk_epp()->domainDelete(nicsk_domainName($params));
        return ['success' => true];
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_Sync($params)
{
    $domain = nicsk_domainName($params);

    try {
        $client = nicsk_epp();
        $info = $client->domainInfo($domain);

        if (!$client->isOurs($info->getDomainClientId())) {
            // The gaining registrar replaces the registrant contact. While it is still ours, a wrong
            // Registrar ID setting is as likely, and that would mark every domain as transferred away. A
            // contact that SK-NIC lists under the set Registrar ID proves the setting right.
            $sponsor = nicsk_ourContactSponsor($client, trim((string) $info->getDomainRegistrant()));
            if ($sponsor !== null && !$client->isOurs($sponsor)) {
                return ['error' => 'SK-NIC names ' . trim((string) $info->getDomainClientId()) . ' as the registrar of ' . $domain . ', the module is set to '
                    . $client->getRegistrarId() . ', but the registrant is still our contact' . ($sponsor !== '' ? ' (registrar ' . $sponsor . ')' : '')
                    . ': check the Registrar ID setting, and if it is right, whether the domain was transferred away.'];
            }
            return ['transferredAway' => true];
        }

        $userId = nicsk_domainUserId($params);
        if ($userId !== null && !nicsk_domainHeldElsewhere($domain, (int) ($params['domainid'] ?? 0), $userId)) {
            nicsk_noteSharedContacts($info, $userId);
        }

        $expiry = nicsk_date($info->getDomainExpirationDate());

        if ($info->hasStatus('pendingDelete') || $info->isInRedemption()) {
            return ['expired' => true, 'expirydate' => $expiry];
        }

        return ['active' => true, 'expirydate' => $expiry];
    } catch (\Exception $e) {
        if (nicsk_isEppError($e, Client::AUTHORIZATION_ERROR)) {
            // Not proof of a transfer (a session or account problem gives it too): only a domain:info
            // that names another registrar marks the domain as transferred away.
            return ['error' => 'SK-NIC refused domain:info for ' . $domain . ' (2201): check whether it was transferred away.'];
        }
        if (nicsk_isEppError($e, Client::OBJECT_DOES_NOT_EXIST)) {
            return ['error' => $domain . ' does not exist at SK-NIC.'];
        }
        return nicsk_error($e);
    }
}

function nicsk_TransferSync($params)
{
    $domain = nicsk_domainName($params);

    try {
        $client = nicsk_epp();
        $info = $client->domainInfo($domain);

        if ($client->isOurs($info->getDomainClientId())) {
            // Ours, but not through this order: its contacts and WHMCS row belong to someone else.
            if (nicsk_domainHeldElsewhere($domain, (int) ($params['domainid'] ?? 0), nicsk_domainUserId($params))) {
                return ['error' => $domain . ' is ours at SK-NIC, but another WHMCS domain or client holds it: the transfer was not'
                    . ' completed and nothing was changed. Close the other domain in WHMCS if it is out of date.'];
            }
            // Lock and contacts of a pending (1001) transfer; nothing to do after an immediate one.
            nicsk_finishTransfer($client, $domain, $info, $params, 'TransferSync');
            return [
                'completed' => true,
                'expirydate' => nicsk_date($info->getDomainExpirationDate()),
            ];
        }

        if ($info->hasStatus('pendingTransfer')) {
            return [];
        }

        // WHMCS cancels the domain on 'failed' and tells the client so: not when it was transferred just now,
        // but not to the registrar id the module has.
        if (nicsk_transferredSince($info, time() - NICSK_TRANSFER_RETRY_DAYS * 86400)) {
            return ['error' => $domain . ' was transferred on ' . nicsk_date($info->getDomainTransferDate()) . ' to ' . trim((string) $info->getDomainClientId())
                . ' at SK-NIC, the module is set to ' . $client->getRegistrarId() . ': check the Registrar ID setting, and if it is right, whether another registrar has got the domain.'];
        }

        return [
            'failed' => true,
            'reason' => 'The transfer was rejected or cancelled at SK-NIC.',
        ];
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_GetDomainInformation($params)
{
    $domain = nicsk_domainName($params);

    try {
        $info = nicsk_epp()->domainInfo($domain);

        $nameservers = [];
        foreach ($info->getNameserverNames() as $index => $host) {
            $nameservers['ns' . ($index + 1)] = $host;
        }

        return (new \WHMCS\Domain\Registrar\Domain())
            ->setDomain($domain)
            ->setNameservers($nameservers)
            ->setExpiryDate(Carbon::createFromFormat('Y-m-d', nicsk_date($info->getDomainExpirationDate())))
            ->setTransferLock($info->hasStatus('clientTransferProhibited'))
            ->setRestorable($info->isInRedemption())
            ->setIsIrtpEnabled(false);
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_CheckAvailability($params)
{
    $results = new ResultsList();

    try {
        $sld = nicsk_asciiDomain((string) ($params['punyCodeSearchTerm'] ?? '') ?: (string) $params['searchTerm']);
        $tlds = [];
        foreach ((array) ($params['tldsToInclude'] ?? []) as $tld) {
            $tld = strtolower(ltrim($tld, '.'));
            if (in_array($tld, ['sk', 'org.sk'], true)) {
                $tlds[] = $tld;
            }
        }
        if (!$tlds) {
            return $results;
        }

        $checked = nicsk_epp()->domainCheck(array_map(function ($tld) use ($sld) {
            return $sld . '.' . $tld;
        }, $tlds));

        foreach ($tlds as $tld) {
            $result = new SearchResult($sld, $tld);
            $check = $checked[$sld . '.' . $tld] ?? null;
            if ($check === null) {
                $result->setStatus(SearchResult::STATUS_UNKNOWN);
            } elseif ($check['available']) {
                $result->setStatus(SearchResult::STATUS_NOT_REGISTERED);
            } elseif (stripos((string) $check['reason'], 'blocked') !== false) {
                $result->setStatus(SearchResult::STATUS_RESERVED);
            } else {
                $result->setStatus(SearchResult::STATUS_REGISTERED);
            }
            $results->append($result);
        }

        return $results;
    } catch (\Exception $e) {
        return nicsk_error($e);
    }
}

function nicsk_ClientAreaCustomButtonArray()
{
    return [
        nicsk_lang('nicsk_dnssec_title', 'DNSSEC') => 'dnssec',
    ];
}

/**
 * Client area DNSSEC page: lists the DS records and adds / removes them. SK-NIC uses the DS data
 * interface only and has no separate DNSSEC switch: a domain with DS records is signed.
 */
function nicsk_dnssec($params)
{
    checkContactPermission('managedomains');

    $domain = nicsk_domainName($params);
    $moduleUrl = 'clientarea.php?action=domaindetails&id=' . $params['domainid'] . '&modop=custom&a=dnssec';

    $vars = [
        'success' => !empty($_REQUEST['success']),
        'ds' => [],
        'domainid' => (int) $params['domainid'],
        // A JavaScript string literal, safe inside <script> whatever the translation contains.
        'confirmDeleteJs' => json_encode(
            nicsk_lang('nicsk_dnssec_confirmdelete', 'Are you sure you want to delete this DS record?'),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        ),
    ];

    try {
        nicsk_assertClientMayManage($params);
        $client = nicsk_epp();
        $records = $client->domainInfo($domain)->getDsRecords();

        $task = filter_input(INPUT_POST, 'task');
        if ($task !== null && $task !== false) {
            check_token();
        }

        switch ($task) {
            case 'add':
                $record = nicsk_validateDs(
                    filter_input(INPUT_POST, 'keytag'),
                    filter_input(INPUT_POST, 'algorithm'),
                    filter_input(INPUT_POST, 'digest_type'),
                    filter_input(INPUT_POST, 'digest')
                );
                $client->domainUpdateDs($domain, [$record], []);
                App::fqRedirect($moduleUrl . '&success=1');
                break;
            case 'rem':
                // Identified by its values, not by its position: the list may have changed since the page was shown.
                $wanted = nicsk_validateDs(
                    filter_input(INPUT_POST, 'keytag'),
                    filter_input(INPUT_POST, 'algorithm'),
                    filter_input(INPUT_POST, 'digest_type'),
                    filter_input(INPUT_POST, 'digest')
                );
                $match = null;
                foreach ($records as $record) {
                    if ($record['keyTag'] === $wanted['keyTag'] && $record['alg'] === $wanted['alg']
                        && $record['digestType'] === $wanted['digestType'] && strtoupper($record['digest']) === $wanted['digest']) {
                        $match = $record;
                        break;
                    }
                }
                if ($match === null) {
                    throw new InvalidArgumentException(nicsk_lang('nicsk_dnssec_err_notfound', 'The DS record was not found.'));
                }
                $client->domainUpdateDs($domain, [], [$match]);
                App::fqRedirect($moduleUrl . '&success=1');
                break;
        }

        $vars['ds'] = $records;
    } catch (\Exception $e) {
        $vars['error'] = nicsk_error($e, 'dnssec ' . $domain)['error'];
    }

    return [
        'templatefile' => 'dnssec',
        'breadcrumb' => [$moduleUrl => nicsk_lang('nicsk_dnssec_title', 'DNSSEC')],
        'requirelogin' => true,
        'vars' => $vars,
    ];
}
