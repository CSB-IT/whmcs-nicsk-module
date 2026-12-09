<?php

include_once(dirname(__FILE__) . '/eppRequests/euridEppInfoNsgroupRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/euridEppInfoNsgroupResponse.php');

$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\euridEppInfoNsgroupRequest', 'NicSk\Vendor\Metaregistrar\EPP\euridEppInfoNsgroupResponse');
