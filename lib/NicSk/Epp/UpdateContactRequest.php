<?php

namespace NicSk\Epp;

use NicSk\Vendor\Metaregistrar\EPP\eppContact;
use NicSk\Vendor\Metaregistrar\EPP\eppUpdateContactRequest;

/**
 * contact:update that changes both postal info forms (int and loc) with the same data.
 *
 * SK-NIC stores a new contact's postal info as both int and loc, even when contact:create sends
 * only one. Upstream eppUpdateContactRequest sends a single postalInfo (loc when the data has
 * accents, else int), so the other form would keep the old address (seen on OT&E, 2026-11-15).
 * This request copies the postalInfo of contact:chg into the other type. SK-NIC itself returns
 * accented text in int, so the copy is sent unchanged.
 */
class UpdateContactRequest extends eppUpdateContactRequest
{
    public function __construct($objectname, $addinfo = null, $removeinfo = null, $updateinfo = null, $namespacesinroot = true, $usecdata = true)
    {
        parent::__construct($objectname, $addinfo, $removeinfo, $updateinfo, $namespacesinroot, $usecdata);

        // Metaregistrar creates its elements without a namespace, so 'contact:chg' is the element
        // name itself; local names are not set.
        foreach ($this->getElementsByTagName('contact:chg') as $chg) {
            foreach ($chg->childNodes as $child) {
                if (!$child instanceof \DOMElement || $child->nodeName !== 'contact:postalInfo') {
                    continue;
                }
                $type = $child->getAttribute('type');
                $copy = $child->cloneNode(true);
                $copy->setAttribute('type', $type === eppContact::TYPE_INT ? eppContact::TYPE_LOC : eppContact::TYPE_INT);
                // contact-1.0 orders postalInfo by position only; int first is the usual form.
                if ($type === eppContact::TYPE_INT) {
                    $chg->insertBefore($copy, $child->nextSibling);
                } else {
                    $chg->insertBefore($copy, $child);
                }
                break 2;
            }
        }
    }
}
