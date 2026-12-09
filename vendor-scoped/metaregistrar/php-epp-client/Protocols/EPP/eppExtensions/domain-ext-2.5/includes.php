<?php
$this->addExtension('domain-ext', 'http://www.eurid.eu/xml/epp/domain-ext-2.5');

include_once(dirname(__FILE__) . '/eppRequests/euridEppTransferDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\euridEppTransferDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppTransferResponse');

include_once(dirname(__FILE__) . '/eppRequests/euridEppCreateDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\euridEppCreateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppCreateResponse');

include_once(dirname(__FILE__) . '/eppRequests/euridEppDeleteDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\euridEppDeleteDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppDeleteResponse');

include_once(dirname(__FILE__) . '/eppRequests/euridEppUndeleteDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\euridEppUndeleteDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppDeleteResponse');

include_once(dirname(__FILE__) . '/eppResponses/euridEppInfoDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\euridEppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/euridEppUpdateDomainRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\euridEppUpdateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');
