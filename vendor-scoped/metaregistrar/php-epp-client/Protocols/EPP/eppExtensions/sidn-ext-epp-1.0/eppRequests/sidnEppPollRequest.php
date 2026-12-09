<?php
namespace NicSk\Vendor\Metaregistrar\EPP;
class sidnEppPollRequest extends eppPollRequest {
    function __construct($polltype, $messageid = null) {
        parent::__construct($polltype, $messageid);

    }
}