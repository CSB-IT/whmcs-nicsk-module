<?php
$this->addExtension('keysys','http://www.key-systems.net/epp/keysys-1.0');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppUpdateDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\rrpproxyEppUpdateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppWhoisPrivacyRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\rrpproxyEppWhoisPrivacyRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppTrusteeRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\rrpproxyEppTrusteeRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppRenewalmodeRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\rrpproxyEppRenewalmodeRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppTransferDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\rrpproxyEppTransferDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppTransferResponse');

include_once(dirname(__FILE__) . '/eppResponses/rrpproxyEppInfoContactResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\rrpproxyEppInfoContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppInfoDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\rrpproxyEppInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\rrpproxyEppInfoDomainResponse');