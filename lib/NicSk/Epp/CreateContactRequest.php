<?php

namespace NicSk\Epp;

use NicSk\Vendor\Metaregistrar\EPP\eppContact;
use NicSk\Vendor\Metaregistrar\EPP\eppCreateContactRequest;

/**
 * contact:create with the skContactIdent:create extension.
 *
 * Replaces the upstream sknicEppCreateContactRequest, which takes the legal form from a
 * sknicEppContactPostalInfo subclass whose constructor throws a TypeError for a PERS contact
 * without a birth date (setBirthDate(string) receives null).
 */
class CreateContactRequest extends eppCreateContactRequest
{
    public function __construct(eppContact $createinfo, ContactIdent $ident, $namespacesinroot = true, $usecdata = true)
    {
        parent::__construct($createinfo, $namespacesinroot, $usecdata);

        $this->getExtension()->appendChild($ident->toCreateElement($this));
        $this->addSessionId();
    }
}
