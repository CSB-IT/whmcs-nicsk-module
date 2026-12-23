<?php

namespace NicSk\Epp;

use NicSk\Vendor\Metaregistrar\EPP\eppException;
use NicSk\Vendor\Metaregistrar\EPP\sknicEppConnection;

/**
 * The upstream SK-NIC connection with corrected response mappings.
 *
 * The library is this module's own scoped copy (vendor-scoped/, NicSk\Vendor\Metaregistrar\EPP, built by
 * bin/scope-vendor.php), so a Metaregistrar copy in another WHMCS module cannot replace it.
 *
 * sknicEppConnection loads secDNS-1.1, rgp-1.0, sk-contact-ident-0.2 and auxcontact-0.1, in that
 * order. Each of secDNS, rgp and auxcontact maps eppInfoDomainRequest to its own response class, and
 * the last one (auxcontact) wins, so the stock domain:info response has no DS record or RGP getters.
 * InfoDomainResponse combines the three. The stock contact:info response does not read the
 * skContactIdent:infData extension either, which InfoContactResponse adds.
 */
class Connection extends sknicEppConnection
{
    public function __construct($logging = false, $settingsfile = null)
    {
        parent::__construct($logging, $settingsfile);

        $this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', InfoDomainResponse::class);
        $this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoContactRequest', InfoContactResponse::class);
        $this->addCommandResponse(CreateContactRequest::class, 'NicSk\Vendor\Metaregistrar\EPP\eppCreateContactResponse');
        $this->addCommandResponse(UpdateContactRequest::class, 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateContactResponse');
    }

    /**
     * Opens the connection with our own TLS context, built before upstream connect() would build
     * its own: the SK-NIC server certificate is always verified (chain and name), TLS 1.2 or later.
     *
     * Upstream connect() tests isset($this->allow_self_signed) and then turns verify_peer off, and
     * enableCertification(..., $selfsigned = false) sets it to false, which isset() counts as set.
     * So with a client certificate the server was never verified, and any self-signed certificate
     * with the right name was accepted (man-in-the-middle). Our client certificate may be
     * self-signed; that is SK-NIC's check, not ours.
     */
    public function connect($hostname = null, $port = null)
    {
        if (!$this->sslContext) {
            $ssl = [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT
                    | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0),
            ];
            if ($this->local_cert_path) {
                $ssl['local_cert'] = $this->local_cert_path;
                if ((string) $this->local_pk_path !== '') {
                    $ssl['local_pk'] = $this->local_pk_path;
                }
                if ((string) $this->local_cert_pwd !== '') {
                    $ssl['passphrase'] = $this->local_cert_pwd;
                }
            }
            $options = ['ssl' => $ssl];
            // Source address, as upstream: setsourceIpAddr() or METAREGISTRAR_EPP_SOURCE_IPADDR.
            $source = $this->sourceIpAddr ?: (defined('METAREGISTRAR_EPP_SOURCE_IPADDR') ? METAREGISTRAR_EPP_SOURCE_IPADDR : null);
            if ($source && filter_var($source, FILTER_VALIDATE_IP)) {
                $options['socket'] = ['bindto' => $source . ':0'];
            }
            $this->sslContext = stream_context_create($options);
        }

        return parent::connect($hostname, $port);
    }

    /**
     * Two corrections for an answer that is not XML. If other code of the PHP process has turned on
     * libxml_use_internal_errors(), upstream returns null and request() then fails with a TypeError, which
     * callers that catch \Exception miss. Otherwise its error handler throws out of loadXML() and stays
     * installed for the rest of the process.
     */
    public function writeandread($content)
    {
        try {
            $response = parent::writeandread($content);
        } catch (eppException $e) {
            $handler = set_error_handler(null);
            restore_error_handler();
            if ($handler === [$this, 'HandleXmlError']) {
                restore_error_handler();
            }
            throw $e;
        }
        if ($response === null) {
            throw new eppException('Unreadable answer from the SK-NIC EPP server.');
        }
        return $response;
    }
}
