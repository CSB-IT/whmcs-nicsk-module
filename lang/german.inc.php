<?php

$_LANG['nicsk_legalform'] = "Rechtsform";
$_LANG['nicsk_legalform_dropdown']['Individual'] = "Privatperson";
$_LANG['nicsk_legalform_dropdown']['Company'] = "Unternehmen / Einzelunternehmer";
$_LANG['nicsk_corpident'] = "Firmen-ID";
$_LANG['nicsk_corpident_desc'] = "Unternehmens-ID (IČO), die Nummer im offiziellen Handelsregister oder die EU-Umsatzsteuer-Identifikationsnummer";
$_LANG['nicsk_birthdate'] = "Geburtsdatum";
$_LANG['nicsk_birthdate_desc'] = "Erforderlich für Privatpersonen, Format: JJJJ-MM-TT";

$_LANG['nicsk_dnssec_title'] = "DNSSEC";
$_LANG['nicsk_dnssec_intro'] = "Fügen Sie hier den DS-Eintrag Ihrer signierten Zone hinzu. Eine Domain mit mindestens einem DS-Eintrag ist bei der Registry signiert.";
$_LANG['nicsk_dnssec_success'] = "Die DNSSEC-Einstellungen wurden gespeichert.";
$_LANG['nicsk_dnssec_dsrecords'] = "DS-Einträge";
$_LANG['nicsk_dnssec_none'] = "Diese Domain hat keine DS-Einträge.";
$_LANG['nicsk_dnssec_addrecord'] = "DS-Eintrag hinzufügen";
$_LANG['nicsk_dnssec_keytag'] = "Key Tag";
$_LANG['nicsk_dnssec_algorithm'] = "Algorithmus";
$_LANG['nicsk_dnssec_digesttype'] = "Digest-Typ";
$_LANG['nicsk_dnssec_digest'] = "Digest";
$_LANG['nicsk_dnssec_create'] = "Hinzufügen";
$_LANG['nicsk_dnssec_delete'] = "Löschen";
$_LANG['nicsk_dnssec_confirmdelete'] = "Möchten Sie diesen DS-Eintrag wirklich löschen?";
$_LANG['nicsk_dnssec_err_keytag'] = "Der Key Tag muss eine Zahl zwischen 0 und 65535 sein.";
$_LANG['nicsk_dnssec_err_algorithm'] = "Nicht unterstützter DNSSEC-Algorithmus.";
$_LANG['nicsk_dnssec_err_digesttype'] = "Nicht unterstützter Digest-Typ.";
$_LANG['nicsk_dnssec_err_digest'] = "Der Digest muss eine hexadezimale Zeichenkette mit der Länge sein, die der jeweilige Digest-Typ vorschreibt.";
$_LANG['nicsk_dnssec_err_notfound'] = "Der DS-Eintrag wurde nicht gefunden.";

$_LANG['nicsk_error_generic'] = "Die Domain-Registry ist derzeit nicht erreichbar. Bitte versuchen Sie es später erneut.";
$_LANG['nicsk_error_notmanageable'] = "Diese Domain kann derzeit nicht verwaltet werden.";
