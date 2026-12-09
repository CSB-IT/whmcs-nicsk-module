<?php

$this->addExtension('secDNS-2.1', 'http://www.dns.pl/nask-epp-schema/secDNS-2.1');
$this->removeExtension('urn:ietf:params:xml:ns:secDNS-1.1');

include_once(dirname(__FILE__) . '/eppRequests/plEppDnssecUpdateDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\plEppDnssecUpdateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppResponses/plEppDnssecInfoDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\plEppInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\plEppDnssecInfoDomainResponse');
