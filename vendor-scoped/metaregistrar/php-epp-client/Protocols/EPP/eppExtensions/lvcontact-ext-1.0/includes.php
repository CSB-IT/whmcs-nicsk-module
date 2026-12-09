<?php
$this->addExtension('lvcontact-ext-1.0', 'http://www.nic.lv/epp/schema/lvcontact-ext-1.0');

include_once(dirname(__FILE__) . '/eppData/lvEppContact.php');

include_once(dirname(__FILE__) . '/eppRequests/lvEppCreateContactRequest.php');

$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\lvEppCreateContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppCreateContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/lvEppUpdateContactRequest.php');

$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\lvEppUpdateContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateContactResponse');

include_once(dirname(__FILE__) . '/eppResponse/lvEppInfoContactResponse.php');

$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoContactRequest', 'NicSk\Vendor\Metaregistrar\EPP\lvEppInfoContactResponse');

