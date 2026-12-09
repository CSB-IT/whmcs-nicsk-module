<?php

$_LANG['nicsk_legalform'] = "Jogi forma";
$_LANG['nicsk_legalform_dropdown']['Individual'] = "Magánszemély";
$_LANG['nicsk_legalform_dropdown']['Company'] = "Cég / egyéni vállalkozó";
$_LANG['nicsk_corpident'] = "Cégazonosító";
$_LANG['nicsk_corpident_desc'] = "Cégazonosító szám (IČO), a hivatalos cégnyilvántartásban szereplő szám vagy EU adószám";
$_LANG['nicsk_birthdate'] = "Születési dátum";
$_LANG['nicsk_birthdate_desc'] = "Magánszemélyek esetében kötelező, formátum: ÉÉÉÉ-HH-NN";

$_LANG['nicsk_dnssec_title'] = "DNSSEC";
$_LANG['nicsk_dnssec_intro'] = "Itt add meg az aláírt zónád DS rekordját. Az a domain, amelynek legalább egy DS rekordja van, a nyilvántartóban aláírtnak számít.";
$_LANG['nicsk_dnssec_success'] = "A DNSSEC beállítások mentése sikerült.";
$_LANG['nicsk_dnssec_dsrecords'] = "DS rekordok";
$_LANG['nicsk_dnssec_none'] = "Ennek a domainnek nincs DS rekordja.";
$_LANG['nicsk_dnssec_addrecord'] = "DS rekord hozzáadása";
$_LANG['nicsk_dnssec_keytag'] = "Kulcsazonosító (key tag)";
$_LANG['nicsk_dnssec_algorithm'] = "Algoritmus";
$_LANG['nicsk_dnssec_digesttype'] = "Digest típus";
$_LANG['nicsk_dnssec_digest'] = "Digest (lenyomat)";
$_LANG['nicsk_dnssec_create'] = "Hozzáadás";
$_LANG['nicsk_dnssec_delete'] = "Törlés";
$_LANG['nicsk_dnssec_confirmdelete'] = "Biztosan törlöd ezt a DS rekordot?";
$_LANG['nicsk_dnssec_err_keytag'] = "A kulcsazonosító 0 és 65535 közötti szám lehet.";
$_LANG['nicsk_dnssec_err_algorithm'] = "Nem támogatott DNSSEC algoritmus.";
$_LANG['nicsk_dnssec_err_digesttype'] = "Nem támogatott digest típus.";
$_LANG['nicsk_dnssec_err_digest'] = "A digest olyan hexadecimális karakterlánc legyen, amelynek hossza megfelel a digest típusának.";
$_LANG['nicsk_dnssec_err_notfound'] = "A DS rekord nem található.";

$_LANG['nicsk_error_generic'] = "A domainnyilvántartó most nem érhető el. Kérjük, próbáld újra később.";
$_LANG['nicsk_error_notmanageable'] = "Ez a domain most nem kezelhető.";
