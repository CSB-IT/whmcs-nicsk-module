#!/usr/bin/env php
<?php

// This file sits inside the web root; never let it run from a browser.
if (PHP_SAPI !== 'cli') {
    header('Location: /');
    exit;
}

$options = getopt('', ['dry-run', 'prune', 'fill-fields', 'domain:', 'help']);

if (isset($options['help'])) {
    echo "Usage: php " . basename(__FILE__) . " [--dry-run] [--prune] [--fill-fields] [--domain=example.sk]\n"
        . "Copies the contacts of the .sk domains (registrar nicsk) from SK-NIC into mod_nicsk_contacts,\n"
        . "so new registrations of the same registrant reuse them instead of creating new contacts.\n"
        . "EPP cannot list contacts, so the script reads the registrant, admin and tech contacts of the\n"
        . "Active, Pending Transfer, Grace and Redemption domains in WHMCS. Each contact gets the WHMCS client\n"
        . "of its domains; a contact on domains of more clients is marked shared (never reused or updated).\n"
        . "  --dry-run      only print what would be written\n"
        . "  --prune        also delete the rows of contacts that no longer exist at SK-NIC (2303)\n"
        . "  --fill-fields  fill the empty .sk additional fields of each domain (legal form, company ID,\n"
        . "                 birth date) from its registrant contact; existing values are not changed\n"
        . "  --domain=NAME  only this domain (no --prune)\n"
        . "Exit codes: 0 done, 1 some domains or contacts could not be read, 2 could not run.\n";
    exit(0);
}

require __DIR__ . '/../../../../init.php';

use NicSk\Vendor\Metaregistrar\EPP\eppException;
use NicSk\Epp\Client;
use NicSk\Epp\ContactIdent;
use WHMCS\Database\Capsule;

$registrar = new \WHMCS\Module\Registrar();
$registrar->load('nicsk');

if (!function_exists('nicsk_epp')) {
    fwrite(STDERR, "The nicsk registrar module could not be loaded.\n");
    exit(2);
}

$dryRun = isset($options['dry-run']);
$prune = isset($options['prune']) && !isset($options['domain']);
$fillFields = isset($options['fill-fields']);
$onlyDomain = isset($options['domain']) ? strtolower(trim($options['domain'])) : null;

$oneLine = function ($text) {
    return trim(preg_replace('/\s+/', ' ', (string) $text));
};

// An EPP error answer is 2000+; anything else is a transport failure every further command would hit too.
$abortOnTransportError = function (\Throwable $e) use ($oneLine) {
    if (!$e instanceof eppException || (int) $e->getCode() < 2000) {
        fwrite(STDERR, "Aborting, SK-NIC EPP is not reachable: " . $oneLine($e->getMessage()) . "\n");
        exit(2);
    }
};

try {
    $client = nicsk_epp();
    if (!$dryRun) {
        nicsk_ensureContactsTable();
    }
} catch (\Throwable $e) {
    fwrite(STDERR, "Could not start: " . $oneLine($e->getMessage()) . "\n");
    exit(2);
}

$techContact = strtoupper(trim((string) (nicsk_settings()['TechContact'] ?? '')));

$query = Capsule::table('tbldomains')
    ->where('registrar', 'nicsk')
    ->whereIn('status', ['Active', 'Pending Transfer', 'Grace', 'Redemption'])
    ->orderBy('domain');
if ($onlyDomain !== null) {
    $query->where('domain', $onlyDomain);
}
$domains = $query->get(['id', 'domain', 'userid']);

echo "Reading the contacts of " . count($domains) . " domains from SK-NIC" . ($dryRun ? ' (dry run)' : '') . "...\n";

$counts = ['stored' => 0, 'unchanged' => 0, 'foreign' => 0, 'shared' => 0, 'pruned' => 0, 'fields' => 0, 'error' => 0];
$seen = [];      // EPPid => InfoContactResponse|null (null: not ours / unreadable)
$owners = [];    // EPPid => WHMCS client id, or NICSK_SHARED_CONTACT when on domains of more clients
$found = [];     // EPPid => [ContactIdent, data, first domain]: written after all domains are read

foreach ($domains as $row) {
    $domain = strtolower($row->domain);

    try {
        $info = $client->domainInfo($domain);
    } catch (\Throwable $e) {
        $abortOnTransportError($e);
        $counts['error']++;
        echo "ERROR    $domain  " . $oneLine($e->getMessage()) . "\n";
        continue;
    }

    if (!$client->isOurs($info->getDomainClientId())) {
        echo "SKIP     $domain  sponsored by " . $info->getDomainClientId() . ", not by us\n";
        continue;
    }

    $ids = [strtoupper((string) $info->getDomainRegistrant())];
    foreach ($info->getContactIdsByType() as $typeIds) {
        foreach ($typeIds as $id) {
            $ids[] = strtoupper($id);
        }
    }
    $ids = array_values(array_unique(array_filter($ids)));

    foreach ($ids as $id) {
        if ($id === $techContact) {
            continue;
        }
        if (array_key_exists($id, $seen)) {
            // Seen on an earlier domain: if that was another client's, the contact is shared.
            if (!empty($seen[$id]) && $owners[$id] !== NICSK_SHARED_CONTACT && $owners[$id] !== (int) $row->userid) {
                $owners[$id] = NICSK_SHARED_CONTACT;
                $counts['shared']++;
                echo "SHARED   $id ($domain)  on domains of more WHMCS clients: not reused, not updated in place\n";
            }
            continue;
        }

        try {
            $contact = $client->contactInfo($id);
        } catch (\Throwable $e) {
            $abortOnTransportError($e);
            $seen[$id] = null;
            if (nicsk_isEppError($e, Client::AUTHORIZATION_ERROR)) {
                $counts['foreign']++;
                echo "FOREIGN  $id ($domain)  another registrar's contact\n";
            } else {
                $counts['error']++;
                echo "ERROR    $id ($domain)  " . $oneLine($e->getMessage()) . "\n";
            }
            continue;
        }

        if (!$client->isOurs($contact->getContactClientId())) {
            $seen[$id] = null;
            $counts['foreign']++;
            echo "FOREIGN  $id ($domain)  sponsored by " . $contact->getContactClientId() . "\n";
            continue;
        }
        $seen[$id] = $contact;
        $owners[$id] = (int) $row->userid;

        $legalForm = $contact->getLegalForm();
        if ($legalForm === null) {
            // No skContactIdent:infData: guess from the organisation, and say so.
            $legalForm = $contact->getDecodedCompanyname() !== '' ? ContactIdent::CORP : ContactIdent::PERS;
            echo "NOTE     $id  no legal form at SK-NIC, stored as $legalForm\n";
        }
        $ident = new ContactIdent($legalForm, $contact->getIdent(), false);
        $found[$id] = [$ident, ['name' => $contact->getDecodedName(), 'email' => (string) $contact->getContactEmail()], $domain];
    }

    if ($fillFields) {
        $registrant = $seen[strtoupper((string) $info->getDomainRegistrant())] ?? null;
        if ($registrant) {
            $legalForm = $registrant->getLegalForm()
                ?: ($registrant->getDecodedCompanyname() !== '' ? ContactIdent::CORP : ContactIdent::PERS);
            $values = ['legalForm' => $legalForm === ContactIdent::CORP ? 'Company' : 'Individual'];
            if ($legalForm === ContactIdent::CORP && $registrant->getCorpIdent() !== null) {
                $values['corpIdent'] = $registrant->getCorpIdent();
            }
            if ($legalForm === ContactIdent::PERS && $registrant->getBirthDate() !== null) {
                $values['birthDate'] = $registrant->getBirthDate();
            }

            foreach ($values as $name => $value) {
                $field = Capsule::table('tbldomainsadditionalfields')->where('domainid', $row->id)->where('name', $name)->first();
                if ($field && trim((string) $field->value) !== '') {
                    continue;
                }
                $counts['fields']++;
                echo "FIELD    $domain  $name = $value\n";
                if ($dryRun) {
                    continue;
                }
                $now = date('Y-m-d H:i:s');
                if ($field) {
                    Capsule::table('tbldomainsadditionalfields')->where('id', $field->id)->update(['value' => $value, 'updated_at' => $now]);
                } else {
                    Capsule::table('tbldomainsadditionalfields')->insert([
                        'domainid' => $row->id, 'name' => $name, 'value' => $value, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
    }
}

// Written only now, when each contact's owner is final (a client, or shared).
foreach ($found as $id => [$ident, $data, $domain]) {
    $existing = Capsule::schema()->hasTable('mod_nicsk_contacts')
        ? Capsule::table('mod_nicsk_contacts')->where('EPPid', $id)->first()
        : null;
    // A contact the table already records for another client (or as shared) is shared: the scan sees
    // only the Active, Pending Transfer, Grace and Redemption domains (or one domain with --domain), so
    // the other client's domain may simply not have been read. NULL (unknown) takes the scanned owner.
    if ($existing && isset($existing->userid) && (int) $existing->userid !== $owners[$id]) {
        $owners[$id] = NICSK_SHARED_CONTACT;
    }
    $same = $existing
        && $existing->legalForm === $ident->getLegalForm()
        && (string) $existing->ident === (string) $ident->getIdent()
        && $existing->email === $data['email']
        && $existing->name === mb_substr($data['name'], 0, 255)
        && isset($existing->userid) && (int) $existing->userid === $owners[$id];

    if ($same) {
        $counts['unchanged']++;
        continue;
    }

    $counts['stored']++;
    printf("%s  %s  %s %s <%s>%s%s\n", $existing ? 'UPDATE  ' : 'ADD     ', $id, $ident->getLegalForm(), $data['name'], $data['email'],
        $ident->getIdent() !== null ? ' [' . $ident->getIdent() . ']' : '',
        $owners[$id] === NICSK_SHARED_CONTACT ? ' shared' : ' client #' . $owners[$id]);
    if (!$dryRun) {
        nicsk_storeContact($id, $ident, $data, $domain, $owners[$id]);
    }
}

if ($prune && Capsule::schema()->hasTable('mod_nicsk_contacts')) {
    $rows = Capsule::table('mod_nicsk_contacts')->orderBy('EPPid')->get(['EPPid', 'name', 'email']);
    foreach ($rows as $row) {
        $id = strtoupper($row->EPPid);
        if (!empty($seen[$id])) {
            continue;
        }
        try {
            $client->contactInfo($row->EPPid);
            continue;
        } catch (\Throwable $e) {
            $abortOnTransportError($e);
            if (!nicsk_isEppError($e, Client::OBJECT_DOES_NOT_EXIST)) {
                $counts['error']++;
                echo "ERROR    {$row->EPPid}  " . $oneLine($e->getMessage()) . "\n";
                continue;
            }
        }
        $counts['pruned']++;
        echo "PRUNE    {$row->EPPid}  {$row->name} <{$row->email}>  no longer exists at SK-NIC\n";
        if (!$dryRun) {
            Capsule::table('mod_nicsk_contacts')->where('EPPid', $row->EPPid)->delete();
            logActivity("nicsk: removed contact {$row->EPPid} ({$row->email}) from mod_nicsk_contacts, it no longer exists at SK-NIC");
        }
    }
}

printf(
    "Done: %d contacts %s, %d unchanged, %d shared by more clients, %d of other registrars%s%s, %d errors.%s\n",
    $counts['stored'],
    $dryRun ? 'to add or update' : 'added or updated',
    $counts['unchanged'],
    $counts['shared'],
    $counts['foreign'],
    $prune ? ", {$counts['pruned']} " . ($dryRun ? 'to prune' : 'pruned') : '',
    $fillFields ? ", {$counts['fields']} additional fields " . ($dryRun ? 'to fill' : 'filled') : '',
    $counts['error'],
    $dryRun ? ' Nothing was written (dry run).' : ''
);

exit($counts['error'] > 0 ? 1 : 0);
