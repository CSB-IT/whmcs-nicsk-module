<?php
$this->addExtension('no-ext-domain', 'http://www.norid.no/xsd/no-ext-domain-1.1');

// Domain
include_once(dirname(__FILE__) . '/eppData/noridEppDomain.php');
include_once(dirname(__FILE__) . '/eppRequests/noridEppDomainRequestTrait.php');

// Domain Create/Withdraw
include_once(dirname(__FILE__) . '/eppRequests/noridEppCreateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppCreateDomainResponse.php');
$this->addCommandResponse('NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppCreateDomainRequest', 'NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppCreateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppWithdrawDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppWithdrawDomainResponse.php');
$this->addCommandResponse('NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppWithdrawDomainRequest', 'NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppWithdrawDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppTransferRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppTransferResponse.php');
$this->addCommandResponse('NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppTransferRequest', 'NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppTransferResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppDeleteDomainRequest.php');
$this->addCommandResponse('NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppDeleteDomainRequest', 'NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppDeleteResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppInfoDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppInfoDomainResponse.php');
$this->addCommandResponse('NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppInfoDomainRequest', 'NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppUpdateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppUpdateDomainResponse.php');
$this->addCommandResponse('NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppUpdateDomainRequest', 'NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppUpdateDomainResponse');




