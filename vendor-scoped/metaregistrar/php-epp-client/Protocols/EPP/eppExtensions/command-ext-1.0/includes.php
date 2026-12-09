<?php

$this->addExtension('command-ext', 'http://www.metaregistrar.com/epp/command-ext-1.0');
$this->addExtension('command-ext-domain', 'http://www.metaregistrar.com/epp/command-ext-domain-1.0');
$this->addExtension('command-ext-contact', 'http://www.metaregistrar.com/epp/command-ext-contact-1.0');

include_once(dirname(__FILE__) . '/eppRequests/metaregEppPrivacyRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\metaregEppPrivacyRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/metaregEppAutorenewRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\metaregEppAutorenewRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppData/metaregInfoDomainOptions.php');
include_once(dirname(__FILE__) . '/eppRequests/metaregInfoDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/metaregInfoDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\metaregInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\metaregInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/metaregEppAuthcodeRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\metaregEppAuthcodeRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/metaregEppTransferExtendedRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\metaregEppTransferExtendedRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppTransferResponse');

include_once(dirname(__FILE__) . '/eppRequests/metaregEppUpdateContactRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\metaregEppUpdateContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateContactResponse');

include_once(dirname(__FILE__) . '/eppResponses/metaregEppInfoContactResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\metaregEppInfoContactResponse');