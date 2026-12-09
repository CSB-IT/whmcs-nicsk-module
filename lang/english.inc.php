<?php

$_LANG['nicsk_legalform'] = "Legal form";
$_LANG['nicsk_legalform_dropdown']['Individual'] = "Individual";
$_LANG['nicsk_legalform_dropdown']['Company'] = "Company / sole trader";
$_LANG['nicsk_corpident'] = "Company ID";
$_LANG['nicsk_corpident_desc'] = "Company ID (IČO), the number in the official business register, or an EU VAT number";
$_LANG['nicsk_birthdate'] = "Birth date";
$_LANG['nicsk_birthdate_desc'] = "Required for individuals, format: YYYY-MM-DD";

$_LANG['nicsk_dnssec_title'] = "DNSSEC";
$_LANG['nicsk_dnssec_intro'] = "Add the DS record of your signed zone here. A domain with at least one DS record is signed at the registry.";
$_LANG['nicsk_dnssec_success'] = "The DNSSEC settings were saved.";
$_LANG['nicsk_dnssec_dsrecords'] = "DS records";
$_LANG['nicsk_dnssec_none'] = "This domain has no DS records.";
$_LANG['nicsk_dnssec_addrecord'] = "Add DS record";
$_LANG['nicsk_dnssec_keytag'] = "Key tag";
$_LANG['nicsk_dnssec_algorithm'] = "Algorithm";
$_LANG['nicsk_dnssec_digesttype'] = "Digest type";
$_LANG['nicsk_dnssec_digest'] = "Digest";
$_LANG['nicsk_dnssec_create'] = "Add";
$_LANG['nicsk_dnssec_delete'] = "Delete";
$_LANG['nicsk_dnssec_confirmdelete'] = "Are you sure you want to delete this DS record?";
$_LANG['nicsk_dnssec_err_keytag'] = "The key tag must be a number between 0 and 65535.";
$_LANG['nicsk_dnssec_err_algorithm'] = "Unsupported DNSSEC algorithm.";
$_LANG['nicsk_dnssec_err_digesttype'] = "Unsupported digest type.";
$_LANG['nicsk_dnssec_err_digest'] = "The digest must be a hexadecimal string of the length its digest type requires.";
$_LANG['nicsk_dnssec_err_notfound'] = "The DS record was not found.";

$_LANG['nicsk_error_generic'] = "The domain registry could not be reached. Please try again later.";
$_LANG['nicsk_error_notmanageable'] = "This domain cannot be managed now.";
