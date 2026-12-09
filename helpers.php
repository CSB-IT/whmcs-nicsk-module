<?php

use Illuminate\Database\Schema\Blueprint;
use NicSk\Vendor\Metaregistrar\EPP\eppContactHandle;
use NicSk\Vendor\Metaregistrar\EPP\eppDomain;
use NicSk\Vendor\Metaregistrar\EPP\eppException;
use NicSk\Epp\Client;
use NicSk\Epp\ContactIdent;
use NicSk\Epp\InfoContactResponse;
use NicSk\Epp\InfoDomainResponse;
use WHMCS\Database\Capsule;

/**
 * Reads an environment variable without WHMCS's env() helper: env() can fatal when another
 * module ships an older phpdotenv.
 */
function nicsk_env(string $key, $default = null)
{
    $value = getenv($key);
    if ($value === false) {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? null;
    }
    return ($value === null || $value === '') ? $default : $value;
}

/**
 * The module settings from tblregistrars, decrypted.
 */
function nicsk_settings(): array
{
    static $settings;
    if ($settings === null) {
        $settings = array_map(function ($value) {
            return decrypt($value);
        }, Capsule::table('tblregistrars')
            ->where('registrar', 'nicsk')
            ->pluck('value', 'setting')
            ->toArray());
    }
    return $settings;
}

/**
 * The shared EPP client of this PHP process (one session per request / cron run). $use replaces
 * it (tests, scripts with their own client).
 */
function nicsk_epp(?Client $use = null): Client
{
    static $client;

    if ($use !== null) {
        $client = $use;
    }

    if (!$client instanceof Client) {
        $settings = nicsk_settings();
        $test = ($settings['TestMode'] ?? '') === 'on';

        // SK-NIC accepts EPP logins only with a client certificate registered in the Registrar
        // Console; fail with a clear message instead of a login error.
        if (trim((string) ($settings['ClientCert'] ?? '')) === '') {
            throw new RuntimeException('SK-NIC requires a TLS client certificate for EPP. Register one in the Registrar Console'
                . ' (Settings -> SSL Certificates) and enter its path in the SK-NIC module settings.');
        }

        $client = new Client([
            'hostname' => $test ? nicsk_env('NICSK_OTE_HOST', Client::OTE_HOST) : nicsk_env('NICSK_PROD_HOST', Client::PROD_HOST),
            'port' => (int) ($test ? nicsk_env('NICSK_OTE_PORT', Client::PORT) : nicsk_env('NICSK_PROD_PORT', Client::PORT)),
            'username' => $settings['Username'] ?? '',
            'password' => $settings['Password'] ?? '',
            'logFile' => nicsk_rawLogFile((string) ($settings['DebugLog'] ?? '')),
            'certFile' => trim((string) ($settings['ClientCert'] ?? '')) ?: null,
            'keyFile' => trim((string) ($settings['ClientKey'] ?? '')) ?: null,
            'certPassword' => ($settings['ClientKeyPassword'] ?? '') !== '' ? $settings['ClientKeyPassword'] : null,
            'registrarId' => trim((string) ($settings['RegistrarId'] ?? '')) ?: null,
        ]);
    }

    return $client;
}

/**
 * The raw EPP log file of the settings, checked: an absolute path outside the WHMCS directory (the
 * log holds every registrant's personal data and legal identifier), created with mode 0600. Null
 * when not set.
 */
function nicsk_rawLogFile(string $path): ?string
{
    $path = trim($path);
    if ($path === '') {
        return null;
    }
    if (!preg_match('#^(/|[A-Za-z]:[\\/])#', $path) || strpos($path, '..') !== false) {
        throw new RuntimeException('Raw EPP log file: give an absolute path without "..", outside the WHMCS directory.');
    }
    $dir = realpath(dirname($path));
    if ($dir === false || !is_dir($dir)) {
        throw new RuntimeException('Raw EPP log file: the folder of ' . $path . ' does not exist.');
    }
    $roots = array_filter([defined('ROOTDIR') ? realpath(ROOTDIR) : false, realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), realpath(dirname(__DIR__, 3))]);
    foreach ($roots as $root) {
        if ($root !== '/' && ($dir === $root || strpos($dir . '/', rtrim($root, '/') . '/') === 0)) {
            throw new RuntimeException('Raw EPP log file: ' . $path . ' is inside the WHMCS / web directory; put it outside.');
        }
    }
    if (!file_exists($path)) {
        $old = umask(0077);
        touch($path);
        umask($old);
    }
    @chmod($path, 0600);
    return $path;
}

/**
 * The error result of a registrar function. In the client area only registry answers (EPP errors)
 * and input validation messages are shown; anything else (connection, configuration, file paths)
 * goes to the activity log and the client sees a generic message.
 */
function nicsk_error(\Throwable $e, string $context = ''): array
{
    if (defined('CLIENTAREA') && !$e instanceof eppException && !$e instanceof InvalidArgumentException) {
        logActivity('nicsk' . ($context !== '' ? ' ' . $context : '') . ': ' . $e->getMessage());
        return ['error' => nicsk_lang('nicsk_error_generic', 'The domain registry could not be reached. Please try again later.')];
    }
    return ['error' => $e->getMessage()];
}

/**
 * In the client area, refuses to act on a domain the client should not manage at the registry: the
 * WHMCS row must be this module's, Active, and the newest live row of its name (an old client's row
 * of a name that another client registered since must not reach the registry). Outside the client
 * area (admin, cron) it does nothing.
 */
function nicsk_assertClientMayManage(array $params): void
{
    if (!defined('CLIENTAREA')) {
        return;
    }
    $row = Capsule::table('tbldomains')->where('id', (int) ($params['domainid'] ?? 0))->first(['id', 'domain', 'registrar', 'status']);
    if (!$row || $row->registrar !== 'nicsk' || $row->status !== 'Active') {
        throw new InvalidArgumentException(nicsk_lang('nicsk_error_notmanageable', 'This domain cannot be managed now.'));
    }
    $newer = Capsule::table('tbldomains')
        ->where('domain', $row->domain)
        ->where('id', '>', (int) $row->id)
        ->whereNotIn('status', ['Cancelled', 'Transferred Away', 'Fraud'])
        ->exists();
    if ($newer) {
        throw new InvalidArgumentException(nicsk_lang('nicsk_error_notmanageable', 'This domain cannot be managed now.'));
    }
}

/**
 * A child nameserver hostname of the domain (ns1.example.sk for example.sk), or an exception.
 */
function nicsk_childNameserver(array $params): string
{
    $host = strtolower(rtrim(trim((string) ($params['nameserver'] ?? '')), '.'));
    $domain = nicsk_domainName($params);
    if ($host === $domain || substr($host, -strlen('.' . $domain)) !== '.' . $domain) {
        throw new InvalidArgumentException('The nameserver ' . $host . ' is not under ' . $domain . '.');
    }
    return $host;
}

/**
 * The domain name of the WHMCS params, lower-case ASCII.
 */
function nicsk_domainName(array $params): string
{
    return strtolower($params['sld'] . '.' . ltrim($params['tld'], '.'));
}

function nicsk_isEppError(\Throwable $e, int $code): bool
{
    return $e instanceof eppException && (int) $e->getCode() === $code;
}

/**
 * The calendar date (YYYY-MM-DD) of a registry timestamp. SK-NIC expiry timestamps are UTC end
 * of day (e.g. 2026-11-25T23:59:59.0Z), so the UTC date is the expiry date; converting to local
 * time would move it to the next day.
 */
function nicsk_date($value): string
{
    $time = strtotime((string) $value);
    if ($time === false) {
        throw new RuntimeException('Invalid date from the registry: ' . $value);
    }
    return gmdate('Y-m-d', $time);
}

/**
 * The language string of $key in the active WHMCS language, or $fallback.
 */
function nicsk_lang(string $key, string $fallback): string
{
    if (class_exists('Lang')) {
        $text = \Lang::trans($key);
        if ($text !== $key && $text !== '') {
            return $text;
        }
    }
    return $fallback;
}

/**
 * The SK-NIC legal form and identifier from the .sk additional domain fields.
 */
function nicsk_identFromParams(array $params): ContactIdent
{
    $fields = $params['additionalfields'] ?? [];
    $legalForm = (string) ($fields['legalForm'] ?? '');

    if ($legalForm === 'Company') {
        $company = trim((string) ($params['original']['companyname'] ?? $params['companyname'] ?? ''));
        if ($company === '') {
            throw new InvalidArgumentException('A company registrant needs a company name.');
        }
        return new ContactIdent(ContactIdent::CORP, (string) ($fields['corpIdent'] ?? ''));
    }

    if ($legalForm === 'Individual') {
        return new ContactIdent(ContactIdent::PERS, ContactIdent::normalizeBirthDate($fields['birthDate'] ?? null));
    }

    throw new InvalidArgumentException('The .sk legal form (Company / Individual) is not set for this domain.');
}

/**
 * Registrant contact data for Client::contactCreate()/contactUpdate() from the WHMCS registrant
 * params. Uses the 'original' values: WHMCS converts accented characters in the top-level
 * params, and SK-NIC requires the data with correct diacritics.
 */
function nicsk_contactDataFromParams(array $params, ContactIdent $ident): array
{
    $original = $params['original'] ?? [];
    $get = function ($key) use ($params, $original) {
        return trim((string) ($original[$key] ?? $params[$key] ?? ''));
    };

    return nicsk_contactData(
        $ident->isCorp(),
        $get('firstname'),
        $get('lastname'),
        $get('companyname'),
        [$get('address1'), $get('address2')],
        $get('city'),
        $get('state'),
        $get('postcode'),
        strtoupper($params['countrycode'] ?? $get('country')),
        (string) ($params['fullphonenumber'] ?? $get('phonenumber')),
        $get('email')
    );
}

/**
 * Contact data from a WHMCS contact details block (SaveContactDetails: 'First Name', ...).
 */
function nicsk_contactDataFromDetails(array $details, bool $isCorp): array
{
    $get = function ($key) use ($details) {
        return trim((string) ($details[$key] ?? ''));
    };

    $phone = $get('Phone Number');
    if ($phone !== '' && strpos($phone, '.') === false && $get('Phone Country Code') !== '') {
        $phone = '+' . ltrim($get('Phone Country Code'), '+') . '.' . preg_replace('/\D/', '', $phone);
    }

    return nicsk_contactData(
        $isCorp,
        $get('First Name'),
        $get('Last Name'),
        $get('Company Name'),
        [$get('Address 1'), $get('Address 2')],
        $get('City'),
        $get('State'),
        $get('Postcode'),
        strtoupper($get('Country')),
        $phone,
        $get('Email Address')
    );
}

/**
 * SK-NIC contact rules: a CORP contact has the company name both as name and org, a PERS
 * contact has the person's name and no org. Slovak addresses have no state/province.
 */
function nicsk_contactData(bool $isCorp, string $firstName, string $lastName, string $company, array $streets, string $city, string $state, string $postcode, string $country, string $phone, string $email): array
{
    $person = trim($firstName . ' ' . $lastName);
    $phone = preg_replace('/[^\d+.]/', '', $phone);

    return [
        'name' => $isCorp ? $company : $person,
        'org' => $isCorp ? $company : '',
        'streets' => array_values(array_filter(array_map('trim', $streets), 'strlen')),
        'city' => $city,
        'sp' => $country === 'SK' ? '' : $state,
        // Letters, digits, space and '-' only: the EPP library does not escape contact:pc.
        'pc' => trim((string) preg_replace('/[^\p{L}\p{N} \-]/u', '', $postcode)),
        'cc' => $country,
        'voice' => $phone,
        'email' => $email,
    ];
}

/**
 * Checks the mandatory contact fields before a command the registry would refuse, and the email
 * address, which the EPP library sends without escaping.
 */
function nicsk_validateContactData(array $data, string $role): void
{
    foreach (['name' => 'name', 'city' => 'city', 'cc' => 'country', 'email' => 'email address'] as $key => $label) {
        if (trim((string) $data[$key]) === '') {
            throw new InvalidArgumentException('The ' . $role . ' ' . $label . ' is empty (required by SK-NIC).');
        }
    }
    if (filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false || preg_match('/[&<>;"\'\s]/', $data['email'])) {
        throw new InvalidArgumentException('The ' . $role . ' email address is not valid.');
    }
    if (!preg_match('/^[A-Z]{2}$/', (string) $data['cc'])) {
        throw new InvalidArgumentException('The ' . $role . ' country must be a two-letter code.');
    }
}

/**
 * Whether a registry contact holds the given data and legal identity, compared case- and
 * whitespace-insensitively.
 */
function nicsk_contactMatches(InfoContactResponse $contact, array $data, ContactIdent $ident): bool
{
    $normalize = function ($value) {
        $value = InfoContactResponse::decode($value);
        return mb_convert_case(trim(preg_replace('/\s+/u', ' ', $value)), MB_CASE_LOWER, 'UTF-8');
    };

    if ($contact->getLegalForm() !== null && $contact->getLegalForm() !== $ident->getLegalForm()) {
        return false;
    }
    if ($normalize($contact->getIdent()) !== $normalize($ident->getIdent())) {
        return false;
    }

    $pairs = [
        [$contact->getDecodedName(), $data['name']],
        [$contact->getDecodedCompanyname(), $data['org']],
        [implode(' ', $contact->getDecodedStreets()), implode(' ', $data['streets'])],
        [$contact->getContactCity(), $data['city']],
        [$contact->getContactZipcode(), $data['pc']],
        [$contact->getContactCountrycode(), $data['cc']],
        [$contact->getContactVoice(), $data['voice']],
        [$contact->getContactEmail(), $data['email']],
    ];
    foreach ($pairs as [$registry, $whmcs]) {
        if ($normalize($registry) !== $normalize($whmcs)) {
            return false;
        }
    }

    return true;
}

/**
 * mod_nicsk_contacts.userid of a contact used by domains of more than one WHMCS client: such a
 * contact is never reused and never updated in place (see nicsk_contactOwner()).
 */
const NICSK_SHARED_CONTACT = 0;

/**
 * Creates mod_nicsk_contacts if it does not exist. The only local state of the module: the
 * contacts it created (or found with bin/sync-contacts.php), so registrations can reuse them.
 * userid is the WHMCS client the contact belongs to: contacts are reused only within one client,
 * so one client can never change the registrant data of another client's domain.
 */
function nicsk_ensureContactsTable(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $schema = Capsule::schema();
    if (!$schema->hasTable('mod_nicsk_contacts')) {
        $schema->create('mod_nicsk_contacts', function (Blueprint $table) {
            $table->increments('id');
            $table->string('EPPid', 16)->unique();
            $table->unsignedInteger('userid')->nullable()->index();
            $table->string('legalForm', 4);
            $table->string('ident', 64)->nullable();
            $table->string('email', 255);
            $table->string('name', 255);
            $table->string('domain', 255)->nullable();
            $table->timestamps();
        });
    } elseif (!$schema->hasColumn('mod_nicsk_contacts', 'userid')) {
        // Tables from before the per-client contacts: add the column and take the client from the
        // domain the contact was created for. Rows without such a domain stay NULL (not reused);
        // bin/sync-contacts.php sets them from the registry.
        $schema->table('mod_nicsk_contacts', function (Blueprint $table) {
            $table->unsignedInteger('userid')->nullable()->index()->after('EPPid');
        });
        foreach (Capsule::table('mod_nicsk_contacts')->whereNotNull('domain')->get(['id', 'domain']) as $row) {
            $userIds = Capsule::table('tbldomains')->where('registrar', 'nicsk')->where('domain', $row->domain)
                ->distinct()->pluck('userid')->toArray();
            if (count($userIds) === 1) {
                Capsule::table('mod_nicsk_contacts')->where('id', $row->id)->update(['userid' => (int) $userIds[0]]);
            }
        }
    }
    $checked = true;
}

/**
 * The WHMCS client id of the registrar params, or null when there is none.
 */
function nicsk_userId(array $params): ?int
{
    $userId = (int) ($params['userid'] ?? 0);
    return $userId > 0 ? $userId : null;
}

/**
 * The WHMCS client a contact of ours belongs to: a client id, NICSK_SHARED_CONTACT (used by more
 * clients), or null when unknown (not in mod_nicsk_contacts, or a row from before userid existed).
 */
function nicsk_contactOwner(string $eppId): ?int
{
    nicsk_ensureContactsTable();
    $userId = Capsule::table('mod_nicsk_contacts')->where('EPPid', $eppId)->value('userid');
    return $userId === null ? null : (int) $userId;
}

/**
 * Whether a contact of ours is recorded for exactly this WHMCS client, so that this client's changes
 * may be written into it. Contacts of another client, shared ones and those of unknown owner are not.
 */
function nicsk_contactOwnedBy(string $eppId, ?int $userId): bool
{
    return $userId !== null && nicsk_contactOwner($eppId) === $userId;
}

/**
 * Whether WHMCS has $domain (registrar nicsk, not cancelled / expired) for another client or as
 * another domain row than $domainId.
 */
function nicsk_domainHeldElsewhere(string $domain, int $domainId, ?int $userId): bool
{
    return Capsule::table('tbldomains')
        ->where('registrar', 'nicsk')
        ->where('domain', $domain)
        ->whereIn('status', ['Active', 'Pending Transfer', 'Grace', 'Redemption'])
        ->where(function ($query) use ($domainId, $userId) {
            $query->where('id', '!=', $domainId)->orWhere('userid', '!=', (int) $userId);
        })
        ->exists();
}

/**
 * @param int|null $userId the WHMCS client of the contact; null leaves a stored value unchanged
 */
function nicsk_storeContact(string $eppId, ContactIdent $ident, array $data, ?string $domain, ?int $userId = null): void
{
    nicsk_ensureContactsTable();
    $now = date('Y-m-d H:i:s');
    $exists = Capsule::table('mod_nicsk_contacts')->where('EPPid', $eppId)->exists();
    $values = [
        'legalForm' => $ident->getLegalForm(),
        'ident' => $ident->getIdent(),
        'email' => (string) $data['email'],
        'name' => mb_substr((string) $data['name'], 0, 255),
        'updated_at' => $now,
    ];
    if ($domain !== null) {
        $values['domain'] = $domain;
    }
    if ($userId !== null) {
        $values['userid'] = $userId;
    }
    if ($exists) {
        Capsule::table('mod_nicsk_contacts')->where('EPPid', $eppId)->update($values);
    } else {
        Capsule::table('mod_nicsk_contacts')->insert($values + ['EPPid' => $eppId, 'created_at' => $now]);
    }
}

/**
 * The registrant contact for the WHMCS registrant params: an earlier contact of the same WHMCS
 * client with the same legal identity, email and data if there is one, else a new contact.
 *
 * Reuse never crosses clients: a contact shared by two clients' domains would let one of them
 * change the registrant of the other's domain through Save Contact Details.
 *
 * @param int|null $userId the WHMCS client; null: no reuse, always a new contact
 */
function nicsk_registrantContact(array $data, ContactIdent $ident, string $domain, ?int $userId, string $role = 'registrant'): string
{
    $client = nicsk_epp();

    if (trim((string) $data['name']) === '') {
        throw new InvalidArgumentException($ident->isCorp() ? 'The ' . $role . ' company name is empty.' : 'The ' . $role . ' name is empty.');
    }
    nicsk_validateContactData($data, $role);

    nicsk_ensureContactsTable();
    $candidates = $userId === null ? [] : Capsule::table('mod_nicsk_contacts')
        ->where('userid', $userId)
        ->where('legalForm', $ident->getLegalForm())
        ->where('email', $data['email'])
        ->orderBy('id', 'desc')
        ->get(['EPPid', 'ident']);

    foreach ($candidates as $candidate) {
        if ((string) $candidate->ident !== (string) $ident->getIdent()) {
            continue;
        }
        try {
            $contact = $client->contactInfo($candidate->EPPid);
        } catch (eppException $e) {
            if (nicsk_isEppError($e, Client::OBJECT_DOES_NOT_EXIST)) {
                Capsule::table('mod_nicsk_contacts')->where('EPPid', $candidate->EPPid)->delete();
                continue;
            }
            throw $e;
        }
        if ($client->isOurs($contact->getContactClientId()) && nicsk_contactMatches($contact, $data, $ident)) {
            return (string) $candidate->EPPid;
        }
    }

    $prefix = (string) (nicsk_settings()['ContactPrefix'] ?? '');
    $data['authInfo'] = Client::randomPassword();

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $data['id'] = Client::newContactId($prefix);
        try {
            $id = $client->contactCreate($data, $ident);
            nicsk_storeContact($id, $ident, $data, $domain, $userId);
            return $id;
        } catch (eppException $e) {
            // A random id that happens to exist already: try another one.
            if (!nicsk_isEppError($e, Client::OBJECT_EXISTS)) {
                throw $e;
            }
        }
    }

    throw new RuntimeException('Could not create a contact with a unique id at SK-NIC.');
}

/**
 * The tech contact for new domains: the configured registrar contact, or the registrant.
 */
function nicsk_techContact(string $registrantId): string
{
    $tech = strtoupper(trim((string) (nicsk_settings()['TechContact'] ?? '')));
    return $tech !== '' ? $tech : $registrantId;
}

/**
 * Points a domain to a registrant contact of ours and replaces the admin and tech contacts that
 * are not ours. Needed after a transfer: SK-NIC transfers only the domain, its contacts stay
 * with the previous registrar, and some commands fail until the domain has our contacts.
 */
function nicsk_takeOverContacts(string $domain, InfoDomainResponse $info, string $registrantId): void
{
    $client = nicsk_epp();
    $tech = nicsk_techContact($registrantId);
    $wanted = ['admin' => $registrantId, 'tech' => $tech];

    $add = new eppDomain($domain);
    $remove = new eppDomain($domain);
    $hasAdd = false;
    $hasRemove = false;

    foreach ($wanted as $type => $newId) {
        $current = $info->getContactIdsByType()[$type] ?? [];
        if (in_array($newId, $current, true)) {
            continue;
        }
        foreach ($current as $oldId) {
            $remove->addContact(new eppContactHandle($oldId, $type));
            $hasRemove = true;
        }
        $add->addContact(new eppContactHandle($newId, $type));
        $hasAdd = true;
    }

    $change = null;
    if (strcasecmp((string) $info->getDomainRegistrant(), $registrantId) !== 0) {
        $change = new eppDomain($domain);
        $change->setRegistrant($registrantId);
    }

    if ($hasAdd || $hasRemove || $change) {
        $client->domainUpdate($domain, $hasAdd ? $add : null, $hasRemove ? $remove : null, $change);
    }
}

/**
 * Finishes a completed incoming transfer: turns the registrar lock on and replaces the previous
 * registrar's contacts with a contact of this WHMCS client (SK-NIC transfers only the domain; its
 * contacts stay with the previous registrar). Safe to repeat: nothing is sent when the lock is on
 * and the registrant is already this client's contact. Failures are only logged, the transfer
 * itself has succeeded.
 */
function nicsk_finishTransfer(Client $client, string $domain, InfoDomainResponse $info, array $params, string $context): void
{
    nicsk_lockNewDomain($client, $domain, $info, $context);

    try {
        $params = nicsk_registrantParams($params);
        $userId = nicsk_userId($params);
        $current = trim((string) $info->getDomainRegistrant());
        if ($current !== '' && nicsk_contactOwnedBy($current, $userId)) {
            return;
        }
        $ident = nicsk_identFromParams($params);
        $registrant = nicsk_registrantContact(nicsk_contactDataFromParams($params, $ident), $ident, $domain, $userId);
        nicsk_takeOverContacts($domain, $info, $registrant);
    } catch (\Exception $e) {
        logActivity('nicsk ' . $context . ' ' . $domain . ': transferred, but replacing the contacts failed: ' . $e->getMessage()
            . ' Save the contact details of the domain to retry.');
    }
}

/**
 * The registrant params (client details, userid, .sk additional fields) for a function WHMCS may
 * call without them: the WHMCS documentation lists only domain fields for TransferSync, while its
 * module parameter reference says every function gets the client details. Given params are used
 * when they have them; otherwise they are read from WHMCS (the domain's client and its additional
 * domain fields).
 */
function nicsk_registrantParams(array $params): array
{
    if (trim((string) ($params['email'] ?? '')) !== '' && nicsk_userId($params) !== null
        && trim((string) ($params['additionalfields']['legalForm'] ?? '')) !== '') {
        return $params;
    }

    $domainId = (int) ($params['domainid'] ?? 0);
    $row = Capsule::table('tbldomains')->where('id', $domainId)->first(['id', 'userid']);
    if (!$row || (int) $row->userid <= 0) {
        throw new RuntimeException('The WHMCS domain #' . $domainId . ' or its client was not found.');
    }

    $result = localAPI('GetClientsDetails', ['clientid' => (int) $row->userid, 'stats' => false]);
    if (($result['result'] ?? '') !== 'success') {
        throw new RuntimeException('GetClientsDetails failed: ' . ($result['message'] ?? 'no answer'));
    }
    $details = isset($result['client']) && is_array($result['client']) ? $result['client'] + $result : $result;

    $fields = [];
    foreach (Capsule::table('tbldomainsadditionalfields')->where('domainid', $domainId)->get(['name', 'value']) as $field) {
        $fields[$field->name] = $field->value;
    }

    $contact = ['userid' => (int) $row->userid, 'additionalfields' => $fields];
    foreach (['firstname', 'lastname', 'companyname', 'email', 'address1', 'address2', 'city', 'state', 'postcode'] as $key) {
        $contact[$key] = (string) ($details[$key] ?? '');
    }
    $contact['countrycode'] = (string) ($details['countrycode'] ?? $details['country'] ?? '');
    $contact['fullphonenumber'] = (string) ($details['phonenumberformatted'] ?? $details['phonenumber'] ?? '');
    // GetClientsDetails returns the data as stored (UTF-8): no 'original' copy needed.
    unset($params['original']);

    return $contact + $params;
}

/**
 * Sets the contacts of a domain in one domain:update. $wanted maps registrant/admin/tech to a
 * contact id (the only contact of that type afterwards) or null (leave as is).
 */
function nicsk_setDomainContacts(string $domain, InfoDomainResponse $info, array $wanted): void
{
    $add = new eppDomain($domain);
    $remove = new eppDomain($domain);
    $hasAdd = false;
    $hasRemove = false;
    $change = null;

    foreach ($wanted as $type => $newId) {
        if ($newId === null) {
            continue;
        }
        if ($type === 'registrant') {
            if (strcasecmp((string) $info->getDomainRegistrant(), $newId) !== 0) {
                $change = new eppDomain($domain);
                $change->setRegistrant($newId);
            }
            continue;
        }

        $keep = false;
        foreach ($info->getContactIdsByType()[$type] ?? [] as $oldId) {
            if (strcasecmp($oldId, $newId) === 0) {
                $keep = true;
                continue;
            }
            $remove->addContact(new eppContactHandle($oldId, $type));
            $hasRemove = true;
        }
        if (!$keep) {
            $add->addContact(new eppContactHandle($newId, $type));
            $hasAdd = true;
        }
    }

    if ($hasAdd || $hasRemove || $change) {
        nicsk_epp()->domainUpdate($domain, $hasAdd ? $add : null, $hasRemove ? $remove : null, $change);
    }
}

/**
 * Turns on the registrar lock (clientTransferProhibited) of a domain just registered or transferred
 * in. domain:create has no status element (RFC 5731), so this is a domain:update right after it.
 * A failure is only logged: the registration or transfer itself has succeeded.
 *
 * @param InfoDomainResponse|null $info the domain's current info, if already fetched (no update when
 *                                      the lock is on already)
 */
function nicsk_lockNewDomain(Client $client, string $domain, ?InfoDomainResponse $info, string $context): void
{
    try {
        if ($info && $info->hasStatus('clientTransferProhibited')) {
            return;
        }
        $add = new eppDomain($domain);
        $add->addStatus(Client::status('clientTransferProhibited'));
        $client->domainUpdate($domain, $add);
    } catch (\Exception $e) {
        logActivity('nicsk ' . $context . ' ' . $domain . ': done, but turning on the registrar lock failed: '
            . $e->getMessage() . ' Turn on the registrar lock of the domain to retry.');
    }
}

/**
 * Nameserver hostnames from the WHMCS params (ns1..ns5), lower-case, without duplicates.
 *
 * @return string[]
 */
function nicsk_nameserversFromParams(array $params): array
{
    $nameservers = [];
    for ($i = 1; $i <= 5; $i++) {
        $host = strtolower(trim(explode('|', (string) ($params['ns' . $i] ?? ''))[0]));
        $host = rtrim($host, '.');
        if ($host !== '' && !in_array($host, $nameservers, true)) {
            $nameservers[] = $host;
        }
    }
    return $nameservers;
}

/**
 * Validates a DS record from the client area form and returns it normalized.
 */
function nicsk_validateDs($keyTag, $alg, $digestType, $digest): array
{
    $keyTag = trim((string) $keyTag);
    $alg = trim((string) $alg);
    $digestType = trim((string) $digestType);
    $digest = strtoupper(preg_replace('/\s+/', '', (string) $digest));

    if (!ctype_digit($keyTag) || (int) $keyTag > 65535) {
        throw new InvalidArgumentException(nicsk_lang('nicsk_dnssec_err_keytag', 'The key tag must be a number between 0 and 65535.'));
    }
    if (!in_array($alg, ['8', '10', '13', '14', '15', '16'], true)) {
        throw new InvalidArgumentException(nicsk_lang('nicsk_dnssec_err_algorithm', 'Unsupported DNSSEC algorithm.'));
    }
    $lengths = ['2' => 64, '4' => 96];
    if (!isset($lengths[$digestType])) {
        throw new InvalidArgumentException(nicsk_lang('nicsk_dnssec_err_digesttype', 'Unsupported digest type.'));
    }
    if (!ctype_xdigit($digest) || strlen($digest) !== $lengths[$digestType]) {
        throw new InvalidArgumentException(nicsk_lang('nicsk_dnssec_err_digest', 'The digest must be a hexadecimal string of the length its digest type requires.'));
    }

    return ['keyTag' => $keyTag, 'alg' => $alg, 'digestType' => $digestType, 'digest' => $digest];
}
