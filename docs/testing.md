# Testing

## 1. Offline tests (no network, no WHMCS)

```bash
php tests/parse-test.php
php tests/module-test.php
php tests/sync-test.php
php tests/lang-test.php
php tests/tls-test.php
```

- `parse-test.php` tests the helpers and client rules that need no server: `ssl://` / `tls://` hosts
  only, the module log redaction (`Client::redact()`: authInfo codes, passwords, birth dates), the
  postcode / email restrictions, contact data, child nameserver names and the raw EPP log file rules
  (absolute, outside the WHMCS tree, mode 0600), IDN names, and the date comparison that recognises an
  already executed renewal.
- `module-test.php` runs the WHMCS functions against a fake EPP client (`tests/fake-client.php`,
  SK-NIC-style frames with the `sk-contact-ident` extension) and WHMCS stand-ins
  (`tests/whmcs-stubs.php`): contact saving (only address, phone and email in place, and only for the
  client's own contact; another name or identifier gets another contact on this domain only; a contact
  of another, shared or unknown client, or on a domain moved to another client, is never edited;
  takeover of a foreign registrant; registrar tech contact kept; invalid email refused),
  transfers (registrar lock and contact takeover at once on 1000, by TransferSync on 1001, also
  with domain-only params read from WHMCS; a failed takeover only logged; lost answers and retries;
  domains held by another client), renewal (a lost answer is not renewed twice, also after a restore),
  the session (one `<hello>` when idle, new connection after a transport failure),
  registration (double-call guard, contacts reused per client only, "object exists" accepted only
  for this order's fresh domain that no other WHMCS row holds), Sync (2201 and a wrong
  Registrar ID are errors, not transfers), module log redaction, and in
  a separate process with `CLIENTAREA` defined: the management check, child nameservers outside the
  domain and the generic error message.
- `sync-test.php` runs `bin/sync-contacts.php` in a temporary WHMCS tree with a fake `init.php`:
  a contact of one client (or of unknown owner so far) is stored with it, a contact on the domains of
  two clients (or recorded for another client) as shared (`0`), the registrar tech contact not at all.
- `lang-test.php` checks the language files: the same keys and placeholders in each, no empty text, no
  output, every key of `dnssec.tpl`, `additionaldomainfields.inc.php` and `nicsk_lang()` exists, and the
  built-in fallbacks are the English texts.
- `tls-test.php` starts `openssl s_server` on localhost with a throwaway self-signed certificate:
  the module's `Connection` (set up as `Client` does) and `Client` itself refuse it, the upstream
  context after `enableCertification(..., false)` accepts it, the module's `Connection` accepts it
  once that certificate is trusted (`openssl.cafile`), and refuses it again under another host name.
  With the `Connection.php` from before the fix the first check fails. It contacts nothing but
  localhost and prints `SKIP` without `openssl`.

The tests are CLI-only, and `tests/` carries a deny-all `.htaccess`. `tls-test.php` fails on a PHP
version for which the EPP library prints deprecation messages (8.6) unless `display_errors` is off in
php.ini (`-d` does not reach its child process).

## 2. OT&E smoke test (no WHMCS)

Needs an OT&E account (created in the production Registrar Console) and, if used, the client
certificate registered in the OT&E console ([certificates.md](certificates.md)).

```bash
NICSK_OTE_USER=... NICSK_OTE_PASS=... NICSK_OTE_CERT=certs/nicsk-ote-client.crt NICSK_OTE_KEY=certs/nicsk-ote-client.key php bin/ote-smoke.php
```

The accounts can be kept in `certs/ote-config.php` instead (git-ignored; copy
`certs/ote-config.example.php`, mode 600). Any value there may be a 1Password secret reference
(`op://vault/item/field`), read with `op read` at run time. Environment variables override it.

Optional variables:

- `NICSK_OTE_CLID`: registrar ID, needed when `NICSK_OTE_USER` is a separate EPP user (e.g. user
  `example_epp_user`, registrar `PRU-1234567`). The CORP contact:info step stops with the right value
  if it is missing.
- `NICSK_OTE_USER2` / `NICSK_OTE_PASS2`: second OT&E account, adds a transfer test; its certificate
  and registrar ID go in `NICSK_OTE_CERT2`, `NICSK_OTE_KEY2`, `NICSK_OTE_KEYPASS2`, `NICSK_OTE_CLID2`.
- `NICSK_OTE_HOST`, `NICSK_OTE_LOG` (raw EPP log file), `NICSK_OTE_KEYPASS`.

With the new account as the main one and the old one as the second:

```bash
NICSK_OTE_USER=example_epp_user NICSK_OTE_PASS='...' NICSK_OTE_CLID=PRU-1234567 NICSK_OTE_CERT=certs/nicsk-ote-pru1234567-client.crt NICSK_OTE_KEY=certs/nicsk-ote-pru1234567-client.key NICSK_OTE_LOG=/tmp/nicsk-ote.log php bin/ote-smoke.php
```

If the login fails with `2200 Invalid password` (seen on 2026-11-15 with `H1234567-OTE`): the
OT&E console cannot set the EPP password, and the production console does not show it. Check the
password given or e-mailed at OT&E signup, allow up to 180 minutes after the signup, and ask SK-NIC
support (`hostmaster@sk-nic.sk`) to confirm or reset the EPP password if it still fails. Put the
password in single quotes (`NICSK_OTE_PASS='...'`), so the shell does not interpret `$`, `!` or
backticks in it.

Steps, in order (a failed required step – login, contact or domain creation – stops the run):

1. login + hello; contacts: create CORP and PERS, `contact:info` parsing (legal form, identifier, diacritics), update
2. `domain:check`, out-of-zone host create
3. domain create and info (secDNS and RGP getters together)
4. glue host under the new domain, added as NS; host IP change
5. DS add and remove
6. lock on/off, authInfo change, registrant change CORP → PERS
7. renew
8. extra domain: create, delete, RGP restore
9. transfer between the two accounts (only with `NICSK_OTE_USER2`)

Probes at the end print the server's answer without counting as failures; they settle the open
questions below. Exit code 0 means every step passed.

The run leaves fictitious test objects in the OT&E database.

### Module functions on OT&E

```bash
php bin/ote-module-test.php
```

Runs the WHMCS functions themselves (with the stand-ins of `tests/whmcs-stubs.php`) against OT&E
with the accounts of `certs/ote-config.php`: `RegisterDomain` with the automatic registrar lock,
`Get/SaveRegistrarLock`, `TransferSync`, `GetEPPCode`, and with the second account a transfer
(refused with 2304 while locked; after unlocking `TransferDomain`, waiting for SK-NIC to complete
it, `TransferSync` at the gainer, lock on, contacts replaced). Result on 2026-11-21: all passed.

## 3. WHMCS on OT&E

In a development WHMCS with the module in *Test environment* mode:

- [ ] register a `.sk` domain as a company and as an individual; the registrar lock is on afterwards
- [ ] missing company ID / birth date is refused by the order form
- [ ] a second registration with the same registrant reuses the contact (no new ID in the log);
      the same registrant data ordered by another client gets a new contact
- [ ] change nameservers; register, modify, delete a child nameserver
- [ ] change contact details (company and individual): another address → `contact:update`; another name
      (after changing the additional fields) → new contact and registrant change on this domain only; a
      contact of another client or of unknown owner → new contact of this client
- [ ] rename only the admin contact → new contact without identifier; does production accept it?
- [ ] with a wrong *Registrar ID* setting, domain sync reports errors and changes no status
- [ ] as a client, on a domain row that is not Active: changing nameservers is refused with the
      generic *cannot be managed* message
- [ ] registrar lock on/off, *Get EPP Code*
- [ ] renew; renew a domain in redemption
- [ ] transfer in from a second OT&E account; contacts replaced and registrar lock on afterwards
- [ ] client area DNSSEC page: add and remove a DS record; the delete confirmation shows the translated text
- [ ] domain sync and transfer sync cron; a transfer order with another contact as the registrant, and client data
      with an apostrophe or `&`: the new registrant contact has the right data
- [ ] cut the connection during a renewal, run the domain sync, retry it in the module queue: not charged again
- [ ] `bin/sync-contacts.php --dry-run`, then a real run (owners recorded, shared contacts listed), `--fill-fields`, `--prune`

Every EPP command is in *Utilities → Logs → Module Log*.

## 4. OT&E results

**2026-11-15**, account `PRU-1234567` (EPP user `example_epp_user`, client certificate registered):
all steps passed except the transfer, which was skipped (no second working account).

Found and fixed during the run:

- authInfo without a symbol → `2004`; `randomPassword()` now always includes one.
- contact:update changed only the `loc` postal info, `int` kept the old address; the module now
  sends both forms.

Answers:

| Question | Answer |
|---|---|
| Does SK-NIC refuse a PERS contact without birth date? | no, it is accepted; the module still requires the date |
| Is the identifier required for the registrant only (and optional for admin/tech)? | no role is checked: PERS without birth date and CORP without company ID were accepted as registrant (create and registrant change) and as admin/tech |
| Does SK-NIC accept the `skContactIdent:create` element in contact:update? | accepted without error; effect not checked, not used |
| RGP restore without report? | yes, status back to `ok` immediately |

Answered by the registrar (2026-11-15):

| Question | Answer |
|---|---|
| Does a transfer extend or charge a period? | it adds one year, charged at the renewal price |
| Is a registered client certificate enforced? | yes, EPP needs one; the module now requires the setting |

Still open:

| Question | Current behaviour | How to check |
|---|---|---|
| Does `renew` alone bring back a domain in redemption? | restore, then renew | manual test |
| Does the server certificate of `epp.ote.sk-nic.sk` / `epp.sk-nic.sk` verify against the system CA store with the module's own TLS context? | expected (the earlier connections ran with verification off) | next smoke test run; `certificate verify failed` → CA store / chain |
| Is the `CLIENTAREA` constant defined on client area module calls (management check, generic errors)? | the management check runs unless `ADMINAREA` or the command line is recognised; the generic errors only when `CLIENTAREA` is defined | change nameservers as a client on a non-Active domain row |
| Does the WHMCS Smarty accept `nofilter` in `dnssec.tpl`? | expected (Smarty 3.1) | open the DNSSEC page |
| Transfer between two registrars end to end | not run | transfer step with a second account |
