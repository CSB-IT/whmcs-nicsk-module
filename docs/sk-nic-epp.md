# SK-NIC EPP – what the module relies on

A summary, in our own words, of the SK-NIC EPP interface as far as this module depends on it. When
in doubt, the SK-NIC documentation (<https://sk-nic.sk/en/epp-documentation/>) is authoritative.

## Environments

| | Production | OT&E (test) |
|---|---|---|
| EPP | `epp.sk-nic.sk:700` | `epp.ote.sk-nic.sk:700` |
| Registrar Console | `https://registrar-console.sk-nic.sk/` | `https://registrar-console.ote.sk-nic.sk/` |
| WHOIS | `whois.sk-nic.sk:43` | `whois.ote.sk-nic.sk:43` |
| IP restriction | yes: *Settings → Access list* | the EPP page says no; the OT&E console has its own access list |
| EPP login | registrar ID; password of the EPP-type user in *Settings → Users* | `Hxxxxxxx-OTE` ID and the password of the OT&E account, see below |

OT&E has its own database; nothing done there affects production.

**OT&E accounts** (console as seen on 2026-11-15; the Registrar Console user guide describes an older
layout with a *Passwords* page and a list of test accounts, neither of which exists any more):

- *Settings → Test accounts* in the **production** console only creates new OT&E accounts: it shows
  a one-time code (valid 60 minutes) for the *OT&E Signup* form. It does not list existing OT&E
  accounts or their passwords.
- Older OT&E accounts (`Hxxxxxxx-OTE`) have a web user (`Hxxxxxxx-OTE-oteuser`) and an EPP user
  with the account ID as username; their console cannot set the EPP password.
- An account created through the current signup gets a `PRU-nnnnnnn` registrar ID. In its console,
  *Settings → Users* creates users of type Standard, Programmatic, EPP, FTP or RDAP and can change an
  EPP user's password. The EPP login is then the **EPP user's username** (e.g. `example_epp_user`),
  while registry objects carry the **registrar ID** as clID, so the module needs both
  (*Registrar ID* setting, `NICSK_OTE_CLID` in the smoke test).
- According to the guide, changes to test accounts can take **up to 180 minutes** to take effect;
  access list changes take up to 10 minutes (stated in the console).
- An IP on the access list also gets a higher WHOIS/EPP request limit (3600 per hour).
- SK-NIC support: `hostmaster@sk-nic.sk`, +421 2 350 350 30.

## Transport and session

- EPP over TCP with TLS (RFC 5734 framing). The server certificate is publicly trusted, so the module
  keeps peer verification on.
- A TLS client certificate is **required for EPP**; it must be registered in the Registrar Console
  before use (self-signed is fine). The module refuses to connect without one. See
  [certificates.md](certificates.md).
- Login must request the object and extension URIs the module uses. The OT&E greeting
  (checked 2026-11-15) offers:
  - objects: `domain-1.0`, `contact-1.0`, `host-1.0`
  - extensions: `rgp-1.0`, `secDNS-1.1`, `auxcontact-0.1`, `allocationToken-1.0`,
    `http://www.sk-nic.sk/xml/epp/sk-contact-ident-0.2`

  `sk-contact-ident-0.2` **must** be in the login: without it, contact creation fails.
  Metaregistrar's `sknicEppConnection` (and our `Connection` subclass) does this.
- At most 20 concurrent sessions per registrar; an idle session is closed after 300 seconds.
  `Client` sends `<hello>` after 240 s of inactivity and reconnects if that fails, or after any other
  transport failure.
- The server validates every command against its schemas and rejects invalid XML. The Registrar
  Console also has an EPP validation tool.
- Transform commands are logged and visible in the Registrar Console (filter by command, object,
  result code, time). Queries (`check`, `info`, `poll req`) and session commands are not logged.

## Objects and rules

### Contacts

- **ID:** letters `A–Z`, digits, `_` and `-`; case-insensitive. The module creates
  `PREFIX-XXXXXXXX` (prefix at most 7 characters, upper case, max 16 in total).
- **Postal info:** SK-NIC keeps both forms, `int` and `loc`. On create it fills both from the one
  form sent, and stores accented text in `int` too. On **update it changes only the form(s) sent**,
  so the module sends both with the same data (checked on OT&E, 2026-11-15). Up to three street
  lines. `sp` (region) is not used for Slovak addresses, so the module leaves it empty.
- **authInfo** (contacts and domains) must contain at least one non-alphanumeric character, else
  `2004 authInfo code is invalid` (OT&E, 2026-11-15).
- **Phone:** `+CC.NUMBER` (country code, dot, number).
- **Disclose:** only `flag="0"` is honoured; SK-NIC hides data by default. The module sends no disclose.
- **Info on foreign contacts** needs the contact's authInfo. The module does not depend on reading
  other registrars' contacts: after a transfer it simply replaces them with its own.

### sk-contact-ident-0.2 (legal form)

Sent in `<extension>` of `contact:create`, returned in `contact:info` as `infData`:

```xml
<skContactIdent:create xmlns:skContactIdent="http://www.sk-nic.sk/xml/epp/sk-contact-ident-0.2">
  <skContactIdent:legalForm>CORP</skContactIdent:legalForm>
  <skContactIdent:identValue>
    <skContactIdent:corpIdent>12345678</skContactIdent:corpIdent>
  </skContactIdent:identValue>
</skContactIdent:create>
```

| legalForm | identValue | Module rule |
|---|---|---|
| `CORP` – company or sole trader | `corpIdent`, max 32 characters: IČO, business register number or EU VAT number | required |
| `PERS` – individual | `persIdent`, `xs:date` (`YYYY-MM-DD`) birth date | required (the schema allows omitting it, SK-NIC's own web form does not) |

The schema has **no update element**: legal form and identifier are meant to be fixed at creation.
OT&E accepts the `skContactIdent:create` element inside contact:update (what upstream Metaregistrar
sends) without an error; whether it changes anything was not checked, so the module does not use
it.

The identifier is **not enforced by EPP** on OT&E (2026-11-15): a PERS contact without birth date
and a CORP contact without company ID were both accepted, and both could be the registrant of a new
domain, admin/tech contacts, and the new registrant in a registrant change. Only SK-NIC's web form
requires them. The module still requires the identifier for the registrant (the only contact it
creates); whether production is stricter is unknown. A changed
identity means a new contact and a registrant change on the domain.

### auxcontact-0.1

Extra contacts attached to a domain with a free-text type (SK-NIC uses e.g. a delivery address).
Optional; the module does not create them yet, but `InfoDomainResponse::getAuxContacts()` reads them.

### Hosts

- Hosts are objects (`hostObj`); a domain can only use existing hosts.
- A host under a `.sk` domain (glue) needs IP addresses and can only be created by the registrar of
  that domain. Out-of-zone hosts are created without addresses.
- A host can be renamed with `host:update chg`, with restrictions that depend on whether the old and
  new names are under a `.sk` domain (see the SK-NIC documentation). A rename changes the NS records
  of every domain using the host, including other registrars' domains.

### Domains

- Registration period: 1–10 years.
- Contacts: registrant, admin, tech (`billing` is not used by the module).
- **Transfer** with the authInfo: SK-NIC answers 1001 (pending), `transfer op=query` shows
  `serverApproved` at once, and the domain moves to the gainer within a minute (OT&E, 2026-11-21);
  until then `domain:info` shows `pendingTransfer` and the old sponsor. SK-NIC **changes the authInfo** when
  the transfer completes: the code used for it is then refused with 2202, on `domain:info` and on a
  repeated transfer; during `pendingTransfer` it is still valid, and a second request answers 2300
  (OT&E, 2026-12-23). It **adds one year** to the expiry date and is charged at the renewal price. The period is
  required: without `domain:period` SK-NIC answers 2004 "Minimum transfer renewal period for this
  suffix is 1 years" (OT&E, 2026-11-21); the module sends the WHMCS registration period (1 year by
  default). A domain with `clientTransferProhibited` is refused with 2304. SK-NIC asks the gaining registrar to replace the contacts afterwards, which the module does.
- **Statuses:** standard RFC 5731 statuses; the module uses `clientTransferProhibited` as the
  registrar lock and sets it with a `domain:update` right after `domain:create` and a transfer
  (`domain:create` has no status element).
- **Deletion and restore (rgp-1.0):** a deleted domain shows `serverHold`, `pendingDelete` and rgp
  `redemptionPeriod`; `rgp:restore op="request"` brings it back to `ok` at once, no restore report
  is needed (OT&E, 2026-11-15). The expiry date stays the same (OT&E, 2026-12-23). After redemption: `pendingDelete`,
  then the name is released.
- **DNSSEC (secDNS-1.1):** DS data interface only (`keyTag`, `alg`, `digestType`, `digest`). The
  module accepts algorithms 8, 10, 13, 14, 15, 16 and digest types 2 (SHA-256) and 4 (SHA-384).
- **domain:check** reasons: a registered name and a blocked name are both unavailable; the module
  reports `Blocked` as reserved.

### Prices

Registrar prices from the Registrar Console (*Payments & Billing → Pricing*, 2026-11-15), per year,
without VAT and promotions:

| Suffix | Registration | Renewal | Restore |
|---|---|---|---|
| `.sk` | 10.00 EUR | 10.00 EUR | 0.00 EUR |
| `.org.sk` | 5.00 EUR | 5.00 EUR | 0.00 EUR |

- A transfer that adds a period is charged at the renewal price (one year for `.sk`).
- The restore fee does not include a renewal; the module renews after the restore, so a restored
  domain costs one renewal.
- EPP offers no price information (no fee extension in the greeting), so the module has no
  `GetTldPricing`; set the WHMCS prices by hand: transfer = 1-year renewal price, registration and
  renewal periods 1–10 years.

### Message queue

The queue can be switched on or off per account in the Registrar Console. SK-NIC only queues
"transfer approved" messages (for both registrars). The module does not poll; `TransferSync` and
`Sync` read the live state with `domain:info` instead.

## Result codes the module handles

| Code | Meaning | Module reaction |
|---|---|---|
| 1000 / 1001 | success / pending | success |
| 2201 | authorization error | contact not ours: skipped on update, replaced on takeover; on domain:info in Sync: reported as an error, not as a transfer |
| 2202 | wrong authInfo, also on `domain:info` of our own domain | the transfer is refused; never taken for a lost answer |
| 2302 | object exists | new contact ID retried (3×); on domain create: success only if the domain is ours, has this order's registrant, was created in the last 30 minutes and no other WHMCS row holds it |
| 2303 | object does not exist | `sync-contacts --prune` deletes the local row |
| 25xx | server closes the connection | reconnect before the next command |
| < 2000 from the library | transport error | command not repeated, reconnect before the next one; after a transfer request `domain:info` tells whether it was executed; `sync-contacts` stops with exit code 2 |

## OT&E checklist (from SK-NIC)

SK-NIC expects registrars to try at least these on OT&E; `bin/ote-smoke.php` covers each:

- create a domain, change its data and its registrant
- create and delete an extra domain
- create a nameserver
- create and update contacts (company and individual)
- add and remove DNSSEC data
