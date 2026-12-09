<?php
$this->addExtension("dnssi", "http://www.arnes.si/xml/epp/dnssi-1.2");
#
# For use with the SI connection
#
include_once(dirname(__FILE__) . '/eppData/siEppContactPostalInfo.php');
include_once(dirname(__FILE__) . '/eppRequests/siEppCreateContactRequest.php');
include_once(dirname(__FILE__) . '/eppRequests/siEppCreateDomainRequest.php');

$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\siEppCreateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppCreateDomainResponse');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\siEppCreateContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppCreateContactResponse');
