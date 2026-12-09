<?php
$this->addExtension('lv-domain-ext-1.0', 'http://www.nic.lv/epp/schema/lvdomain-ext-1.0');

include_once(dirname(__FILE__) . '/eppRequests/lvEppUpdateDomainRenewStatusRequest.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\lvEppUpdateDomainRenewStatusRequest', 'NicSk\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppResponse/lvEppInfoDomainResponse.php');
$this->addCommandResponse('NicSk\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'NicSk\Vendor\Metaregistrar\EPP\lvEppInfoDomainResponse');