# Architecture

## Design rules

- **Live data only.** Every status, date, nameserver and contact comes from an EPP call at the time
  WHMCS asks. There are no local mirror tables of domains or statuses.
- **One local table:** `mod_nicsk_contacts` remembers the contacts the module created or synced, so a
  new registration for the same registrant reuses the existing contact instead of creating another.
- **`vendor/` is never patched.** Problems in metaregistrar/php-epp-client are fixed by subclasses in
  `lib/NicSk/Epp/` (see below), so `composer update` is safe.
- **Own namespace for the library.** All WHMCS modules share one PHP process, and Metaregistrar's
  class names are global: the first module to load `eppConnection` would decide the version for all
  of them. `bin/scope-vendor.php` (run by Composer after install/update) therefore copies the library
  to `vendor-scoped/` with the namespace `NicSk\Vendor\Metaregistrar\EPP` and its own classmap
  autoloader; `vendor/metaregistrar/` is excluded from the Composer autoloader. The copy is generated,
  never edited by hand.
- **WHMCS-independent core.** `NicSk\Epp\Client` knows nothing about WHMCS; the CLI smoke test uses
  it directly.

## Files

```
nicsk.php                       WHMCS registrar functions (nicsk_RegisterDomain, ...)
helpers.php                     WHMCS glue: settings, client factory, contact data, contact reuse
additionaldomainfields.inc.php  .sk / .org.sk fields: legal form, company ID, birth date
dnssec.tpl                      client area DNSSEC page
logo.png                        125x40 module logo for the WHMCS admin (source: docs/assets/logo-wide.svg)
lang/*.inc.php                  english, hungarian, german, slovenian strings
lib/NicSk/Epp/
  Client.php                    session handling and one method per EPP command
  Connection.php                sknicEppConnection + corrected response mapping
  InfoDomainResponse.php        domain:info with secDNS, RGP and auxcontact getters
  InfoContactResponse.php       contact:info with the sk-contact-ident data
  ContactIdent.php              legal form + identifier, validation, XML element
  CreateContactRequest.php      contact:create with the sk-contact-ident extension
  UpdateContactRequest.php      contact:update changing both postal info forms (int + loc)
vendor-scoped/                  generated: metaregistrar/php-epp-client as NicSk\Vendor\Metaregistrar\EPP
bin/scope-vendor.php            builds vendor-scoped/ from vendor/metaregistrar/ (run by Composer)
bin/sync-contacts.php           fills mod_nicsk_contacts from the registry
bin/ote-smoke.php               OT&E test run without WHMCS
bin/generate-cert.sh            creates a self-signed TLS client certificate
tests/                          offline tests (no network, no WHMCS)
certs/                          TLS client certificates of a development copy (content git-ignored)
.htaccess                       deny-all for the module folder (only logo.png is served); docs/,
                                bin/, certs/ and tests/ have their own
```

## EPP client

`helpers.php: nicsk_epp()` builds one `Client` per PHP process from the registrar settings:
*Test environment* selects OT&E; environment variables `NICSK_OTE_HOST`, `NICSK_OTE_PORT`,
`NICSK_PROD_HOST`, `NICSK_PROD_PORT` override the hosts (e.g. for a tunnel).

`Client` connects and logs in on the first command, keeps the session for the rest of the request or
cron run, sends `<hello>` after 240 s idle and logs out in its destructor. Every command is written to
the WHMCS module log (`logModuleCall`) with the password, the authInfo codes (`domain:pw`,
`contact:pw`) and birth dates (`persIdent`) masked (`Client::redact()`). *Raw EPP log file*
additionally writes the library's raw traffic log (it masks passwords and authInfo, not birth dates);
it must be an absolute path outside the WHMCS directory and is created with mode 0600
(`nicsk_rawLogFile()`).

The TLS connection always verifies the SK-NIC server certificate (chain and name) and requires TLS
1.2 or later (`Connection::connect()`); the client certificate may be self-signed. Only `ssl://` and
`tls://` hosts are accepted (`Client::peerName()`).

Ownership checks (`Client::isOurs()`) compare an object's clID with the *Registrar ID* setting, or
with the EPP username when that is empty. The two differ when the login is a separate EPP user.

EPP errors are thrown as `eppException` with the EPP result code; connection problems as
`RuntimeException`. The WHMCS functions turn both into `['error' => ...]` (`nicsk_error()`; in the
client area only EPP and validation errors are shown as they are).

## Registrant identity

The three additional fields map to `ContactIdent`:

| legalForm field | ContactIdent | Required field | Contact name / organisation |
|---|---|---|---|
| Company | `CORP` + corpIdent | company ID; company name in the profile | name = org = company name |
| Individual | `PERS` + persIdent | birth date (normalised to `YYYY-MM-DD`) | first + last name, no org |

`normalizeBirthDate()` accepts `YYYY-MM-DD`, `YYYY.MM.DD`, `YYYY/MM/DD` and `DD.MM.YYYY`, and rejects
impossible, future or year-only dates. Contact data is taken from WHMCS's `original` params, because
the top-level params have accents stripped and SK-NIC wants the correct diacritics.

## Contact reuse (`nicsk_registrantContact`)

1. Look up rows in `mod_nicsk_contacts` of the same WHMCS client (`userid`) with the same legal form,
   email and identifier. Reuse never crosses clients: otherwise one client could change the registrant
   of another client's domain through Save Contact Details by entering the same data.
2. For each candidate, `contact:info`: reuse it if it is ours and its name, address, phone and email
   still match.
3. Otherwise create a new contact `PREFIX-XXXXXXXX`; on 2302 (ID taken) retry with a new ID, up to 3×.
4. Store the new contact in the table with the client's `userid`.

Before anything is sent, the name, city, country and email are checked, the email must be a plain
valid address, and the postcode is limited to letters, digits, space and `-` (the EPP library does
not escape those two elements).

`userid` is `0` for a contact found on domains of more clients (by `bin/sync-contacts.php`, also when
the table already records it for another client), `NULL` when unknown (rows from before the column:
on upgrade it is filled from the contact's domain where possible). Save Contact Details updates a
contact in place only when it is recorded for this client (`nicsk_contactOwnedBy()`); a registrant
of another client, shared or of unknown owner is replaced with a contact of the client (like a
foreign one), and such an admin or tech contact is not edited either: its role gets a contact of
this client with the same legal identity (one `domain:update`).

Admin contact = registrant. Tech contact = the *Tech contact ID* setting if given, else the registrant.

## Security measures

- **TLS**: server certificate and name verified, TLS 1.2+ (`Connection::connect()`); `ssl://` /
  `tls://` hosts only (see [certificates.md](certificates.md#configuring)).
- **Logs**: the module log masks the EPP password, authInfo codes and birth dates
  (`Client::redact()`). The optional raw EPP log must be outside the WHMCS directory, mode 0600.
- **Contacts**: per WHMCS client, see above.
- **Client area**: state-changing functions (nameservers, child nameservers, lock, contacts, EPP
  code, DNSSEC) first check that the WHMCS row is this module's, Active, and the newest live row of
  its name (`nicsk_assertClientMayManage()`); child nameservers must be under the domain
  (`nicsk_childNameserver()`). Clients see registry answers and validation messages, but connection
  or configuration errors only as a generic message (details in the activity log, `nicsk_error()`).
- **DNSSEC page**: POST + `check_token()` for every change, strict DS validation, records removed
  by value, every template variable escaped, the confirmation text JSON-encoded.
- **Registration**: an "object exists" answer counts as success only for a domain of ours with this
  order's registrant, created in the last 30 minutes, that no other WHMCS row or client holds.
- **Sync**: only a `domain:info` naming another registrar marks a domain as transferred away; a 2201
  refusal is reported as an error.
- **Web access**: deny-all `.htaccess` in the module root (only `logo.png` is served) and in each
  subfolder; [nginx.conf](nginx.conf) for nginx. The TLS key belongs outside the web root.

## WHMCS functions

| Function | EPP |
|---|---|
| RegisterDomain | host check/create for out-of-zone NS, contact reuse/create, `domain:create` (with DS if given). Guards against WHMCS calling it twice in one request; on 2302 it succeeds only if the domain is ours, its registrant is the contact just chosen for this client, it was created in the last 30 minutes, and no other WHMCS domain row or client holds it – else "already registered". Then `domain:update` adds `clientTransferProhibited` (failure only logged) |
| TransferDomain | `domain:transfer op=request` with the EPP code and a period (required, 1 year by default); the registrant's legal form is checked first. SK-NIC answers 1001 (server-approved, done within a minute), so TransferSync usually finishes it; on a 1000 answer it is finished at once (see TransferSync) |
| RenewDomain | `domain:info` for the expiry date; `rgp:restore` first if in redemption; `domain:renew` |
| Get/SaveNameservers | `domain:info`, then add/remove the difference; missing hosts created |
| Register/Modify/DeleteNameserver | `host:create` / `host:update` / `host:delete`, only for hosts under the domain |
| Get/SaveRegistrarLock | `clientTransferProhibited` |
| GetContactDetails | registrant `contact:info` |
| SaveContactDetails | `contact:update` of this client's contacts only; a foreign, shared or unknown registrant is replaced (new contact + registrant change), such an admin/tech role gets a contact of this client |
| GetEPPCode | sets a new random authInfo with `domain:update` and returns it |
| RequestDelete | `domain:delete` |
| Sync | `domain:info`: another registrar's clID → transferred away (a 2201 refusal is an error, not a transfer); `pendingDelete`/redemption → expired; else active + expiry date |
| TransferSync | `domain:info`: ours → completed; first `clientTransferProhibited` added if missing and registrant/admin/tech replaced with a contact of the domain's client unless the registrant already is one (failures only logged). The registrant data come from the params, or from WHMCS (`GetClientsDetails`, `tbldomainsadditionalfields`) when the params have only the domain fields; `pendingTransfer` → no change; else failed |
| GetDomainInformation | nameservers, expiry, lock, restorable flag |
| CheckAvailability | `domain:check` for `.sk` and `.org.sk`; `Blocked` → reserved |
| dnssec (client area) | `domain:info` DS list; secDNS add/remove (a record is removed by its values) |

## Upstream workarounds

| metaregistrar 1.0.16 problem | Our fix |
|---|---|
| `sknicEppConnection` loads auxcontact last, so domain:info maps to `AuxContactInfoDomainResponse` and loses the secDNS and RGP getters | `Connection` re-registers `InfoDomainResponse`, which combines them |
| `sknicEppContactPostalInfo` passes `null` to `setBirthDate(string)` for PERS without a date → TypeError | `CreateContactRequest` + `ContactIdent` build the extension themselves |
| No parser for `skContactIdent:infData` | `InfoContactResponse` |
| `sknicEppUpdateContactRequest` puts `skContactIdent:create` inside contact:update (no such element in the schema) | not used; contact updates send only `chg` |
| `AuxContactCreateDomainRequest::addAuxContact()` adds the extension element twice | auxcontact not created yet |
| contact:update writes `chg` before `add`/`rem` (wrong order if both are present) | the module only sends `chg` |
| contact:update sends one postalInfo form; SK-NIC keeps the other one unchanged | `UpdateContactRequest` sends the same data as `int` and `loc`; `InfoContactResponse` reads `loc` first |
| random authInfo helpers often lack symbols; SK-NIC requires one | `Client::randomPassword()` always includes one of `#%+-=@_.:` |
| `contact:pc` and `contact:email` are not escaped (a `&` creates an entity reference) | postcode limited to letters, digits, space, `-`; email validated |
| `connect()` sets `verify_peer` to false whenever a client certificate is set (`isset(false)` is true), so the server certificate is never verified | `Connection::connect()` creates the TLS context itself: `verify_peer`, `verify_peer_name`, TLS 1.2+ |

These can go upstream as small pull requests once confirmed on OT&E; the subclasses can then be removed.
