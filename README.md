<img src="docs/assets/logo.png" alt="" width="96" align="right">

# nicsk – WHMCS registrar module for .sk (SK-NIC)

Registers and manages `.sk` and `.org.sk` domains through the SK-NIC EPP server
(`epp.sk-nic.sk:700`, OT&E: `epp.ote.sk-nic.sk:700`). Built on
[metaregistrar/php-epp-client](https://github.com/metaregistrar/php-epp-client) 1.0.16+
(its `sknicEppConnection`). Every fact comes from a live
EPP call; the only local table is `mod_nicsk_contacts` (contacts the module created or synced, so
registrations of the same registrant by the same WHMCS client reuse them).

Detailed documentation is in [docs/](docs/README.md): the SK-NIC EPP interface, the TLS client
certificate, the module architecture and testing.

## Install

Requires PHP 8.2 or later, as WHMCS itself: 8.2 or 8.3 for WHMCS 8.13, 8.3 or 8.4 for WHMCS 9.

1. Unpack `nicsk-<version>.zip` from the GitHub release into `[WHMCS]/modules/registrars/`
   (it creates `nicsk/`). From a checkout instead: copy the directory (with `vendor/` and
   `vendor-scoped/`) to `[WHMCS]/modules/registrars/nicsk/`.
   To rebuild them: `composer install --no-dev` (it also runs `bin/scope-vendor.php`).
   The module uses its own copy of metaregistrar/php-epp-client under the `NicSk\Vendor\Metaregistrar\EPP`
   namespace (`vendor-scoped/`), so other WHMCS modules that bundle a different Metaregistrar version
   (e.g. 1.0.12) neither break it nor get its version. `vendor/metaregistrar/` is only the
   source of that copy and is left out of the Composer autoloader.
2. Add the server's IP addresses in the SK-NIC Registrar Console: *Settings → Access list*.
   Register a TLS client certificate there (*SSL Certificates*, required by SK-NIC; self-signed is
   fine) and enter its paths in the module settings – see [docs/certificates.md](docs/certificates.md).
   Keep the certificate and key outside the web root (e.g. `/etc/whmcs/nicsk/`), not in the module folder.
3. Activate **SK-NIC (.sk)** under *System Settings → Domain Registrars*, enter the EPP username
   and password. If the username is a separate EPP user (*Settings → Users*), also enter the
   *Registrar ID* shown in the console header. *Test environment* uses OT&E (an OT&E account from the Registrar Console).
4. Additional domain fields: add to `[WHMCS]/resources/domains/additionalfields.php`:
   ```php
   include ROOTDIR . '/modules/registrars/nicsk/additionaldomainfields.inc.php';
   ```
5. Language strings: include `lang/<language>.inc.php` from `[WHMCS]/lang/overrides/<language>.php`
   (english, hungarian, german, slovenian, spanish, polish, czech,
   romanian, chinese, slovak, croatian, italian). Each language needs its own include: WHMCS does not fall
   back to the override of another language, and the module then shows its built-in English texts.
6. Web access: the module folder carries a deny-all `.htaccess` for Apache (only `logo.png` is
   served), and `docs/`, `bin/`, `certs/` and `tests/` their own. On nginx, include
   [docs/nginx.conf](docs/nginx.conf) in the WHMCS `server { }` block (it blocks the whole module
   folder except `logo.png`; paths assume WHMCS in the web root).
7. Assign `.sk` / `.org.sk` to the module under *Domain Pricing*. SK-NIC charges a transfer as a
   1-year renewal; prices are listed in [docs/sk-nic-epp.md](docs/sk-nic-epp.md#prices).

## Supported functions

Register, transfer (contacts replaced with ours after the transfer), registrar lock turned on
automatically after registration and transfer, renew (RGP restore first when in
redemption), nameservers, child nameservers, registrar lock (`clientTransferProhibited`), contact
details, EPP code (a new auth code each time), delete, Sync, TransferSync, GetDomainInformation,
CheckAvailability (EPP `domain:check`), and a client area DNSSEC page (DS records).

## Registrant data (sk-contact-ident-0.2)

- **Company / sole trader** → `CORP` with the company ID (IČO), business register number or EU VAT number, required.
- **Individual** → `PERS` with the full birth date (`YYYY-MM-DD`), required. The XSD marks it
  optional, but SK-NIC (and its web interface) asks for it; a bare year is rejected.

The legal form and identifier of an existing contact cannot be changed (the extension has no update
element), and a contact may be on more domains of the client. So when the name, organisation or
identifier changes, *Contact Information* gives this domain another contact; only the address, phone and
email are changed in place. For another registrant, change the domain's additional fields (legal form,
company ID, birth date) first.

## CLI scripts

- `bin/sync-contacts.php [--dry-run] [--prune] [--fill-fields] [--domain=x.sk]` – copies the contacts
  of the existing domains from SK-NIC into `mod_nicsk_contacts` with the WHMCS client they belong to
  (a contact on more clients' domains is marked shared); optionally fills empty additional fields.
  Run it once after upgrading from a version without per-client contacts.
- `bin/generate-cert.sh NAME --dir DIR [--group GROUP] [--days N] [--force] [--inside-module]` – creates
  the self-signed TLS client certificate SK-NIC requires (`DIR/nicsk-NAME-client.{crt,key,pem}`, DIR
  outside the module); upload the `.crt` in the Registrar Console.
- `NICSK_OTE_USER=… NICSK_OTE_PASS=… php bin/ote-smoke.php` – runs SK-NIC's OT&E test list
  (no WHMCS needed); `NICSK_OTE_USER2`/`NICSK_OTE_PASS2` add a transfer test,
  `NICSK_OTE_CERT`/`NICSK_OTE_KEY` the client certificate. See [docs/testing.md](docs/testing.md).

Offline tests (no network, no WHMCS): `php tests/parse-test.php`, `tests/module-test.php`,
`tests/sync-test.php`, `tests/lang-test.php` (language files), and `tests/tls-test.php` (server certificate check against a local
`openssl s_server`).

## Workarounds for upstream metaregistrar issues

Fixed in this module by subclasses (`lib/NicSk/Epp/`), `vendor/` is not patched (`vendor-scoped/` is generated from it,
only the namespace changes):

1. `sknicEppConnection` maps domain:info to `AuxContactInfoDomainResponse` (loaded last), losing the
   secDNS and RGP getters → `InfoDomainResponse` combines them.
2. `sknicEppContactPostalInfo` throws a TypeError for PERS without a birth date → `CreateContactRequest` + `ContactIdent`.
3. No parser for `skContactIdent:infData` → `InfoContactResponse`.
4. `sknicEppUpdateContactRequest` sends `skContactIdent:create` inside contact:update (not in the XSD) → not used
   (OT&E accepts it without error, the effect is unknown).
5. `AuxContactCreateDomainRequest::addAuxContact()` duplicates the extension element → auxcontact is not used yet.
6. contact:update sends only one postal info form, and SK-NIC keeps the other one unchanged → `UpdateContactRequest`
   sends both `int` and `loc`.
7. `eppConnection::connect()` turns `verify_peer` off whenever a client certificate is set
   (`isset($allow_self_signed)` is true for `false`), so the server certificate was never checked →
   `Connection::connect()` builds the TLS context itself: server certificate verified, TLS 1.2+.
8. `contact:pc` and `contact:email` are not XML-escaped → postcodes are limited to letters, digits, space and `-`,
   email addresses are validated.
9. After a timeout the library reads 5 more times (6 × 30 s), and a late answer would be read by the next
   command → `Client` sets the retries to 0 and closes the connection after a transport failure.

## OT&E status

`bin/ote-smoke.php` passed on 2026-11-15 (all steps except the transfer). A transfer adds one year
at the renewal price. Still open: whether `renew` alone restores a domain in redemption, and an end
to end transfer test. Details: [docs/testing.md](docs/testing.md).

## Releases

Pushing a version tag (`git tag -a v1.1 -m v1.1 && git push origin v1.1`) runs the offline tests
and attaches `nicsk-<tag>.zip` to the GitHub release of the tag (`.github/workflows/release.yml`).
The package leaves out `tests/`, `certs/`, the OT&E and build scripts, the Composer files and
`vendor/metaregistrar/` (the source of `vendor-scoped/`, not loaded). Build it locally with
`.github/build-package.sh VERSION`.

## License

GPL-3.0-or-later, see [LICENSE](LICENSE). The bundled metaregistrar/php-epp-client (`vendor/`,
`vendor-scoped/`) is MIT-licensed by Metaregistrar BV, see its `LICENSE.md`.
