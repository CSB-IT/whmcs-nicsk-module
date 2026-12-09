<?php
$this->addExtension('extcon-1.0', 'http://www.nic.it/ITNIC-EPP/extcon-1.0');

include_once(dirname(__FILE__) . '/eppData/itEppContact.php');
include_once(dirname(__FILE__) . '/eppRequests/itEppCreateContactRequest.php');
include_once(dirname(__FILE__) . '/eppRequests/itEppUpdateContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/itEppInfoContactResponse.php');

$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\itEppCreateContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppCreateContactResponse');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\itEppUpdateContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateContactResponse');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\itEppInfoContactResponse');
