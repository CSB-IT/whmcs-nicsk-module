# TLS client certificate

SK-NIC **requires** a TLS client certificate for EPP. A certificate is used only after it is
registered with the registrar account in the Registrar Console (*SSL Certificates → Register a
certificate*). Self-signed certificates are accepted. Without a *Client certificate* setting the
module does not try to connect and reports the missing certificate. Production and OT&E have separate consoles, so
register the certificate in each one where it is used.

The TLS handshake itself completes without a certificate (checked on OT&E, 2026-11-15); the
requirement is enforced after it, at login.

## Files

Keep the key **outside the web root**: everything inside the module folder is under the web root,
and its `.htaccess` protects nothing on nginx without [nginx.conf](nginx.conf), or on Apache with
`AllowOverride None`. A good place is e.g. `/etc/whmcs/nicsk/`, readable by the PHP group only.
`certs/` in the module is only for a development copy; its content is git-ignored (only
`.gitkeep` and `.htaccess` are committed).

| File | What it is | Where it goes |
|---|---|---|
| `*.crt` | public certificate (PEM) | upload in the Registrar Console of that account |
| `*.key` | private key, RSA 4096, unencrypted | WHMCS server only, mode `600`, never upload |
| `*.pem` | certificate + key in one file | alternative to the two files above |
| `*.csr` | signing request | only if a CA-signed certificate is wanted |

Use one certificate per OT&E account: each account has its own console and *SSL Certificates*
page. For a development copy, `certs/` can hold them (e.g. `nicsk-ote-client.*` and
`nicsk-ote-pru1234567-client.*` for the accounts in `certs/ote-config.example.php`), but a folder
outside the module, e.g. `/etc/whmcs/nicsk/` (mode 600, or 640 with the PHP group), is better;
point `NICSK_OTE_CERT` / `NICSK_OTE_KEY` and the WHMCS settings there. Never copy `certs/` to a
WHMCS server.

## Generating a certificate

`bin/generate-cert.sh` creates a self-signed certificate (RSA 4096, SHA-256, `clientAuth`, two
years by default) instead of the SHA-1, one-year command the console suggests:

```bash
sudo bin/generate-cert.sh prod --dir /etc/whmcs/nicsk --group www-data
```

It writes `nicsk-prod-client.key`, `.crt` (to upload) and `.pem` (both in one file) into `--dir`,
checks that the key matches the certificate, and prints the fingerprint and the WHMCS paths. The key
and `.pem` are mode 600, or 640 with `--group` (the PHP process's group, so PHP can read them without
making them world-readable). `--dir` is required, and a folder inside the module is refused unless
`--inside-module` is given (development copies only). Other options: `--days N` (1–3650), `--force`
(replace existing files; it never overwrites without it).

Check that the key belongs to the certificate by hand (both lines must be identical):

```bash
openssl x509 -in /etc/whmcs/nicsk/nicsk-prod-client.crt -noout -pubkey | openssl sha256; openssl pkey -in /etc/whmcs/nicsk/nicsk-prod-client.key -pubout | openssl sha256
```

Use a separate certificate for production; do not reuse the OT&E key.

## Registering

1. Open the Registrar Console (OT&E: `https://registrar-console.ote.sk-nic.sk/`) → *SSL Certificates*.
2. *Register a certificate* → upload the `.crt` file (PEM, starts with `-----BEGIN CERTIFICATE-----`).
3. It appears under *Current certificates*.

## Configuring

**WHMCS** (*System Settings → Domain Registrars → SK-NIC (.sk)*):

- *Client certificate (PEM)* (required): full path of the `.crt` (or the combined `.pem`)
- *Client certificate key*: full path of the `.key` (empty with the combined `.pem`)
- *Key passphrase*: only for an encrypted key

Keep the files outside the web root, readable by the PHP user only. (The module folder and its
`certs/` deny web access on Apache with `.htaccess`, and [nginx.conf](nginx.conf) does the same on
nginx, but neither is a reason to keep a key there.) A missing or unreadable file stops the
connection with an error naming the file (shown to admins only; clients see a generic message).

**OT&E smoke test:**

```bash
NICSK_OTE_USER=... NICSK_OTE_PASS=... NICSK_OTE_CERT=certs/nicsk-ote-client.crt NICSK_OTE_KEY=certs/nicsk-ote-client.key php bin/ote-smoke.php
```

**Server certificate verification.** `Connection::connect()` builds the TLS stream context
itself: `verify_peer` and `verify_peer_name` on, no self-signed server certificates, TLS 1.2 or
newer, plus the client certificate set with `enableCertification()`. Upstream
`eppConnection::connect()` would switch `verify_peer` off whenever `enableCertification()`'s
`$selfsigned` argument is set at all, even to `false` (`isset(false)` is true): before this fix any
self-signed certificate for `epp.sk-nic.sk` was accepted, and a man in the middle would have got the
EPP password, every auth code and the registrants' personal data. SK-NIC's server certificate is
expected to be publicly trusted, so the system CA store verifies it; the EPP host must start with
`ssl://` or `tls://` (`Client::peerName()`). `tests/tls-test.php` proves the check against a local
self-signed server. The live servers have not been connected to with the verifying context yet: if
the next OT&E run fails with `certificate verify failed`, update the CA store of the server (e.g.
`ca-certificates`) and check SK-NIC's certificate chain, rather than turning the check off.

## Renewing

The OT&E certificates expire on 2028-11-14. Before that: generate a new one, register it next to the
old one, switch the WHMCS paths, test, then remove the old certificate from the console.

Check the expiry date:

```bash
openssl x509 -in /etc/whmcs/nicsk/nicsk-prod-client.crt -noout -enddate
```
