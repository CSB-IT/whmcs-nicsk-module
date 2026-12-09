<?php
$this->addExtension('balance', 'http://www.verisign.com/epp/balance-1.0');

include_once(dirname(__FILE__) . '/eppRequests/eppBalanceInfoRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/eppBalanceInfoResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppBalanceInfoRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppBalanceInfoResponse');