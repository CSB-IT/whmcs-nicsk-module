<?php
$this->addExtension('sidn-ext-epp', 'http://rxsd.domain-registry.nl/sidn-ext-epp-1.0');
$this->addExtension('scheduledDelete', 'http://rxsd.domain-registry.nl/sidn-ext-epp-scheduled-delete-1.0');

include_once(dirname(__FILE__) . '/eppResponses/sidnEppResponse.php');

// Org field is used by SIDN as organisational department
include_once(dirname(__FILE__) . '/eppRequests/sidnEppContactPostalInfo.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\sidnEppContactPostalInfo', 'NicSk\Vendor\Metaregistrar\EPP\eppContactPostalInfo');

// Create contact with additional parameters
include_once(dirname(__FILE__) . '/eppRequests/sidnEppCreateContactRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\sidnEppCreateContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppCreateContactResponse');

// Renew domain name with renew extension (this is not an extension????)
include_once(dirname(__FILE__) . '/eppRequests/sidnEppRenewRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\sidnEppRenewRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppRenewResponse');

include_once(dirname(__FILE__) . '/eppRequests/sidnEppPollRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/sidnEppPollResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\sidnEppPollRequest', 'NicSk\Vendor\Metaregistrar\EPP\sidnEppPollResponse');

include_once(dirname(__FILE__) . '/eppResponses/sidnEppCheckResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppCheckRequest', 'NicSk\Vendor\Metaregistrar\EPP\sidnEppCheckResponse');

include_once(dirname(__FILE__) . '/eppRequests/sidnEppInfoDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/sidnEppInfoDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\sidnEppInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\sidnEppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/sidnEppCancelDeleteRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\sidnEppCancelDeleteRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppResponse');

include_once(dirname(__FILE__) . '/eppRequests/sidnEppUpdateDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\sidnEppUpdateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppResponse');

include_once(dirname(__FILE__) . '/eppExceptions/sidnEppException.php');
$this->addException('NicSk\Vendor\Metaregistrar\EPP\sidnEppException');

include_once(dirname(__FILE__) . '/eppResponses/sidnEppInfoContactResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\sidnEppInfoContactResponse');
