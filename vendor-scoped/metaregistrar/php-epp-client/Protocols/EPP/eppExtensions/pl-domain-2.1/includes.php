<?php

$this->addService('domain', 'http://www.dns.pl/nask-epp-schema/domain-2.1');

include_once(dirname(__FILE__) . '/eppRequests/plEppCreateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppRequests/plEppUpdateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/plEppInfoDomainResponse.php');

$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\plEppCreateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppCreateDomainResponse');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\plEppUpdateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\plEppInfoDomainResponse');
