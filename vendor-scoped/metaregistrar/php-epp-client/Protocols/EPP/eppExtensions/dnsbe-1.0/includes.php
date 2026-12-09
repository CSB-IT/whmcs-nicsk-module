<?php
$this->addExtension('dnsbe', 'http://www.dns.be/xml/epp/dnsbe-1.0');
#
# Load the DNSBE specific additions
#

include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppCreateResponse.php');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppCreateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppCreateDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppCreateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppCreateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppCreateContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppCreateContactResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppCreateContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppCreateContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppAuthcodeRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppAuthcodeRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppInfoDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppInfoDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppTransferRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppTransferResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppTransferRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppTransferResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppUpdateContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppUpdateContactResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppUpdateContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppUpdateContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppDeleteDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppDeleteDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppDeleteDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppDeleteDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppUndeleteDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppUndeleteDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppUndeleteDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppUndeleteDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppReactivateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppReactivateDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppReactivateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppReactivateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppInfoContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppInfoContactResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppInfoContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppInfoContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppCheckDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppCheckDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppCheckDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppCheckDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppUpdateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppUpdateDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppUpdateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppExceptions/dnsbeEppException.php');
$this->addException('NicSk\Vendor\Metaregistrar\EPP\dnsbeEppException');

include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppPollResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppPollRequest', 'NicSk\Vendor\Metaregistrar\EPP\dnsbeEppPollResponse');
