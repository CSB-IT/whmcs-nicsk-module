<?php
$this->addExtension('charge', 'http://www.unitedtld.com/epp/charge-1.0');

#
# Load the CHARGE specific additions
#
include_once(dirname(__FILE__) . '/eppData/chargeEppDomain.php');

include_once(dirname(__FILE__) . '/eppResponses/chargeEppCheckDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppCheckDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\chargeEppCheckDomainResponse');

include_once(dirname(__FILE__) . '/eppResponses/chargeEppInfoDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\chargeEppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/chargeEppCreateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/chargeEppCreateDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\chargeEppCreateDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\chargeEppCreateDomainResponse');
