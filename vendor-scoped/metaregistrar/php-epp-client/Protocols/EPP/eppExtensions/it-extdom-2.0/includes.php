<?php
$this->addExtension('extdom-2.0', 'http://www.nic.it/ITNIC-EPP/extdom-2.0');

include_once(dirname(__FILE__) . '/eppResponses/itEppCreateDomainResponse.php');
include_once(dirname(__FILE__) . '/eppResponses/itEppInfoDomainResponse.php');
include_once(dirname(__FILE__) . '/eppRequests/itEppTransferRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/itEppPollResponse.php');

$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppCreateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\itEppCreateDomainResponse');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\itEppInfoDomainResponse');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\itEppTransferRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppTransferResponse');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppPollRequest', 'NicSk\Vendor\Metaregistrar\EPP\itEppPollResponse');
