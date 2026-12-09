<?php
namespace NicSk\Vendor\Metaregistrar\EPP;

class sidnEppInfoDomainRequest extends eppInfoDomainRequest {
    function __construct($infodomain, $hosts=null, $namespacesinroot=true) {
        parent::__construct($infodomain, $hosts, $namespacesinroot);
    }
}