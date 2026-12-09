# nicsk documentation

| Document | Contents |
|---|---|
| [sk-nic-epp.md](sk-nic-epp.md) | The SK-NIC EPP interface as this module uses it: environments, sessions, objects, the `.sk` extensions and registry rules |
| [certificates.md](certificates.md) | TLS client certificate: generating, registering in the Registrar Console, configuring, renewing |
| [architecture.md](architecture.md) | How the module is built: files, WHMCS functions, contact handling, security measures, upstream workarounds |
| [testing.md](testing.md) | Offline tests, OT&E smoke test, manual test plan in WHMCS, open questions |
| [nginx.conf](nginx.conf) | nginx rules that block web access to the whole module folder except `logo.png` (the `.htaccess` equivalent) |

Installation and the list of supported functions are in the [main README](../README.md).

## External references

The authoritative sources are not copied into this repository; read them at the source:

- SK-NIC EPP documentation and XML schemas: <https://sk-nic.sk/en/epp-documentation/>
- EPP core: RFC 5730 (protocol), RFC 5731 (domain), RFC 5732 (host), RFC 5733 (contact)
- DNSSEC: RFC 5910 (secDNS-1.1), RFC 4034 (DS record format)
- Redemption grace period: RFC 3915 (rgp-1.0)
- Auxiliary contacts (`auxcontact-0.1`): CentralNic Internet-Draft `draft-brown-epp-auxcontact-00`,
  "Auxiliary Contact Extension for the Extensible Provisioning Protocol"
- EPP client library: <https://github.com/metaregistrar/php-epp-client>
