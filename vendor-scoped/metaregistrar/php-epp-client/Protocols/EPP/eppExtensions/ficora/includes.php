<?php
$this->addExtension('ficora','http://www.ficora.fi/epp/ficora');

include_once(dirname(__FILE__) . '/eppData/ficoraEppContactPostalInfo.php');
include_once(dirname(__FILE__) . '/eppData/ficoraEppDomain.php');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppRenewRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\ficoraEppRenewRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppRenewResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppInfoDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/ficoraEppInfoDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\ficoraEppInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\ficoraEppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppInfoContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/ficoraEppInfoContactResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\ficoraEppInfoContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\ficoraEppInfoContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppUpdateContactRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\ficoraEppUpdateContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppCheckBalanceRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/ficoraEppCheckBalanceResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\ficoraEppCheckBalanceRequest', 'NicSk\Vendor\Metaregistrar\EPP\ficoraEppCheckBalanceResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppUpdateDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\ficoraEppUpdateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppResponses/ficoraEppCheckContactResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppCheckContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\ficoraEppCheckContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppCreateContactRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\ficoraEppCreateContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppCreateContactResponse');

include_once(dirname(__FILE__). '/eppRequests/ficoraEppDnssecUpdateDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\ficoraEppDnssecUpdateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');
