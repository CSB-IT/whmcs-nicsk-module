# Architecture

## Design rules

- **Live data only.** Every status, date, nameserver and contact comes from an EPP call at the time
  WHMCS asks. There are no local mirror tables of domains or statuses.
- **One local table:** `mod_nicsk_contacts` remembers the contacts the module created or synced, so a
  new registration for the same registrant reuses the existing contact instead of creating another.
  A renewal that got no answer is also noted for 30 days (`nicskLostRenewal` in WHMCS's `tbldomains_extra`).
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
lang/*.inc.php                  english, hungarian, german, slovenian, spanish, polish, czech, romanian, chinese, slovak, croatian, italian strings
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
cron run, sends `<hello>` after 240 s idle and logs out in its destructor. Each answer is awaited once,
for 30 s without data (the library's 5 further reads are switched off). After a transport failure (a
timeout, a closed connection, a failed `<hello>`) or a 25xx answer the connection is closed without a
logout and the next command opens a new one, so it cannot read the late answer of the failed command.
A failed command is never repeated by the client: the registry may have executed it. Every command is
written to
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

EPP errors are thrown as `eppException` with the EPP result code; connection problems as an
`eppException` with a code below 2000 or a `RuntimeException` (`Client::isTransportError()`). The
WHMCS functions turn both into `['error' => ...]` (`nicsk_error()`; in the client area only EPP and validation errors are shown as they are).

Domain and nameserver names are sent as lower-case ASCII, an IDN as its A-label
(`nicsk_asciiDomain()`); searches in `tbldomains` accept both forms (`nicsk_domainForms()`).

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
the table already records it for another client, and by Sync, see below), `NULL` when unknown (rows
from before the column: on upgrade it is filled from the contact's domain where possible).

Admin contact = registrant. Tech contact = the *Tech contact ID* setting if given, else the registrant.

## Saving contact details (`nicsk_planContactChanges`)

A contact is usually on more domains of its client, so a change in place reaches all of them. What is
sent is therefore decided per role, and checked completely before the first change:

| Change in the role | What happens |
|---|---|
| nothing | nothing is sent |
| address, phone or email | `contact:update` in place, if the contact is this client's alone; the name and organisation are sent as the registry has them |
| name, organisation, legal form or identifier | another contact (reused or created as above) for that role, on this domain only; the old contact is not touched |
| changed to data different from an earlier role that keeps the same contact | another contact for that role |
| nothing, while an earlier role with the same contact got another address, phone or email | the role keeps the contact, so it follows the change |

- **Identity of the registrant**: the legal form and identifier come from the domain's additional
  fields. For another person or company, change those fields first. When they are missing or invalid, an
  address change still works, a name change is refused.
- **Identity of admin and tech**: a contact with the registrant's new name gets the registrant's
  identity; one renamed to somebody else gets no identifier, because the module does not know it (OT&E
  accepts this for these roles, production is not checked).
- **"This client's alone"** (`nicsk_contactEditableBy()`): recorded for exactly this client, and the
  domain it was created for does not belong to another client now. A registrant contact that fails this,
  or that is foreign or of unknown owner, is replaced together with the admin and tech contacts
  (`nicsk_takeOverContacts()`); such an admin or tech contact is replaced in its role.
- **Domains moved between WHMCS clients**: EPP cannot tell which domains use a contact. Sync compares the
  contacts of every domain with their recorded client and marks those of another client as shared (`0`),
  which ends changes in place. Until the first Sync after the move only the contact's own first domain
  is recognised; run `bin/sync-contacts.php --domain=NAME` after a move to close that gap at once.

## Security measures

- **TLS**: server certificate and name verified, TLS 1.2+ (`Connection::connect()`); `ssl://` /
  `tls://` hosts only (see [certificates.md](certificates.md#configuring)).
- **Logs**: the module log masks the EPP password, authInfo codes and birth dates
  (`Client::redact()`). The optional raw EPP log must be outside the WHMCS directory, mode 0600.
- **Contacts**: per WHMCS client, see above.
- **Client area**: state-changing functions (nameservers, child nameservers, lock, contacts, EPP
  code, DNSSEC) first check that the WHMCS row is this module's, Active, and the newest live row of
  its name (`nicsk_assertClientMayManage()`). Only the admin area (`ADMINAREA`) and the command line are
  exempt; an environment that is not recognised (e.g. the WHMCS API) is checked like the client
  area. Child nameservers must be under the domain (`nicsk_childNameserver()`). Clients see registry answers, validation
  messages and the warnings against repeating a renewal (`NicSkNotice`), but connection
  or configuration errors only as a generic message (details in the activity log, `nicsk_error()`).
- **DNSSEC page**: POST + `check_token()` for every change, strict DS validation, records removed
  by value, every template variable escaped, the confirmation text JSON-encoded.
- **Registration**: an "object exists" answer counts as success only for a domain of ours with this
  order's registrant, created in the last 30 minutes, that no other WHMCS row or client holds.
- **Transfer**: a failed request counts as success only if the domain is pending or ours afterwards, no
  other WHMCS row or client holds it (not even a Pending or Expired one), and the auth code was not refused; a
  domain of ours must also have a transfer date in the last 7 days, whatever the error was, so a domain
  already with us cannot be ordered away. After a transport error or a refused login nobody has checked the auth code: a
  domain of ours must then have been transferred since the request (SK-NIC changes the code when the
  transfer completes). For a pending transfer a `domain:info` with the code checks it. TransferSync does not take over a
  domain that another live row or client holds.
- **Sync**: only a `domain:info` naming another registrar marks a domain as transferred away; a 2201
  refusal is reported as an error, and so is another registrar's ID while the registrant is still our
  contact, unless SK-NIC lists that contact under the set *Registrar ID*, which proves the setting right
  (a wrong one would otherwise mark every domain).
- **Web access**: deny-all `.htaccess` in the module root (only `logo.png` is served) and in each
  subfolder; [nginx.conf](nginx.conf) for nginx. The TLS key belongs outside the web root.

## WHMCS functions

| Function | EPP |
|---|---|
| RegisterDomain | host check/create for out-of-zone NS, contact reuse/create, `domain:create` (with DS if given). Guards against WHMCS calling it twice in one request; on 2302 it succeeds only if the domain is ours, its registrant is the contact just chosen for this client, it was created in the last 30 minutes, and no other WHMCS domain row or client holds it – else "already registered". Then `domain:update` adds `clientTransferProhibited` (failure only logged) |
| TransferDomain | `domain:transfer op=request` with the EPP code and a period (required, 1 year by default); the registrant's legal form is checked first. SK-NIC answers 1001 (server-approved, done within a minute), so TransferSync usually finishes it; on a 1000 answer it is finished at once (see TransferSync). After an error `domain:info`: ours or `pendingTransfer` → success, see *Security measures*; if there was no answer and it cannot tell, the error says how to finish it by hand (*Pending Transfer* in WHMCS) |
| RenewDomain | `domain:info` for the expiry date; `rgp:restore` first if in redemption; `domain:renew`, unless the registry expiry date (after a restore) is already the requested years later than `tbldomains.expirydate` (14 days tolerance) and still in the future: then an earlier renewal was executed and its answer lost, and the error asks to correct the WHMCS date instead of charging again. If `domain:renew` itself gets no answer, one `domain:info` follows at once: a moved expiry date is a success, anything else an error that asks to check the date before retrying. That renewal is remembered for 30 days: if the registry date has moved by then, the first retry sends nothing and says so, even after the domain sync has moved the WHMCS date (WHMCS keeps the failed renewal in its module queue) |
| Get/SaveNameservers | `domain:info`, then add/remove the difference; missing hosts created |
| Register/Modify/DeleteNameserver | `host:create` / `host:update` / `host:delete`, only for hosts under the domain |
| Get/SaveRegistrarLock | `clientTransferProhibited` |
| GetContactDetails | registrant `contact:info` |
| SaveContactDetails | address, phone, email: `contact:update` of this client's contacts only; another name, organisation or identifier, or a contact that is not this client's alone: another contact and `domain:update`, see *Saving contact details* |
| GetEPPCode | sets a new random authInfo with `domain:update` and returns it |
| RequestDelete | `domain:delete` |
| Sync | `domain:info`: another registrar's clID → transferred away (an error instead on a 2201 refusal, or if the registrant is our contact but not under the set *Registrar ID*); contacts recorded for another client are marked shared; `pendingDelete`/redemption → expired; else active + expiry date |
| TransferSync | `domain:info`: ours → completed (an error if another live WHMCS row or client holds the domain); first `clientTransferProhibited` added if missing and registrant/admin/tech replaced with a contact of the domain's client unless the registrant already is one (failures only logged). The registrant data come from the params, or from WHMCS (`GetClientsDetails`, HTML-decoded, or the order's registrant contact; `tbldomainsadditionalfields`) when the params have only the domain fields, as from the WHMCS cron; `pendingTransfer` → no change; transferred in the last 7 days, but not to the set *Registrar ID* → an error; else failed (WHMCS then cancels the domain and tells the client) |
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
| `writeandread()` reads 5 more times after a timeout (6 × 30 s), and a late answer stays on the connection for the next command | `setRetry(0)`, connection closed without logout after a transport failure (`Client::drop()`) |
| an answer that is not XML ends in a TypeError when other code has turned on `libxml_use_internal_errors()`; otherwise the library's error handler stays installed | `Connection::writeandread()` throws an `eppException` and restores the error handler |
| random authInfo helpers often lack symbols; SK-NIC requires one | `Client::randomPassword()` always includes one of `#%+-=@_.:` |
| `contact:pc` and `contact:email` are not escaped (a `&` creates an entity reference) | postcode limited to letters, digits, space, `-`; email validated |
| `connect()` sets `verify_peer` to false whenever a client certificate is set (`isset(false)` is true), so the server certificate is never verified | `Connection::connect()` creates the TLS context itself: `verify_peer`, `verify_peer_name`, TLS 1.2+ |

These can go upstream as small pull requests once confirmed on OT&E; the subclasses can then be removed.
