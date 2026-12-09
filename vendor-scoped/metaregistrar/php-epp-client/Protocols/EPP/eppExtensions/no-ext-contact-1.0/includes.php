<?php
$this->addExtension('no-ext-contact', 'http://www.norid.no/xsd/no-ext-contact-1.0');

include_once(dirname(__FILE__) . '/eppRequests/noridEppContactRequestTrait.php');

// Contact
include_once(dirname(__FILE__) . '/eppData/noridEppContact.php');


// Contact Create/Check/Info/Update
include_once(dirname(__FILE__) . '/eppRequests/noridEppCreateContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppCreateContactResponse.php');
$this->addCommandResponse('NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppCreateContactRequest', 'NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppCreateContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppUpdateContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppUpdateContactResponse.php');
$this->addCommandResponse('NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppUpdateContactRequest', 'NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppUpdateContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppInfoContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppInfoContactResponse.php');
$this->addCommandResponse('NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppInfoContactRequest', 'NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppInfoContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppCheckContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppCheckContactResponse.php');
$this->addCommandResponse('NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppCheckContactRequest', 'NicSk\\Vendor\\Metaregistrar\\EPP\\noridEppCheckContactResponse');

