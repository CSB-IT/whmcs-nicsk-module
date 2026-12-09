<?php
$this->addExtension('auxcontact', 'urn:ietf:params:xml:ns:auxcontact-0.1');

include_once(__DIR__ . '/eppResponses/AuxContactInfoDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\AuxContactInfoDomainResponse');

include_once(__DIR__ . '/eppRequests/AuxContactCreateDomainRequest.php');
include_once(__DIR__ . '/eppRequests/AuxContactUpdateDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\AuxContactCreateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppCreateDomainResponse');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\AuxContactUpdateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');
