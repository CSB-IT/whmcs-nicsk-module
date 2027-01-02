<?php
// Croatian texts, in the informal form (ti).

$_LANG['nicsk_legalform'] = "Pravni oblik";
$_LANG['nicsk_legalform_dropdown']['Individual'] = "Fizička osoba";
$_LANG['nicsk_legalform_dropdown']['Company'] = "Tvrtka / obrt";
$_LANG['nicsk_corpident'] = "Identifikacijski broj tvrtke";
$_LANG['nicsk_corpident_desc'] = "Identifikacijski broj tvrtke (IČO), broj iz službenog poslovnog registra ili PDV identifikacijski broj (PDV ID)";
$_LANG['nicsk_birthdate'] = "Datum rođenja";
$_LANG['nicsk_birthdate_desc'] = "Obvezno za fizičke osobe, format: GGGG-MM-DD";

$_LANG['nicsk_dnssec_title'] = "DNSSEC";
$_LANG['nicsk_dnssec_intro'] = "Ovdje dodaj DS zapis svoje potpisane zone. Domena s barem jednim DS zapisom u registru se vodi kao potpisana.";
$_LANG['nicsk_dnssec_success'] = "Postavke DNSSEC-a su spremljene.";
$_LANG['nicsk_dnssec_dsrecords'] = "DS zapisi";
$_LANG['nicsk_dnssec_none'] = "Ova domena nema DS zapisa.";
$_LANG['nicsk_dnssec_addrecord'] = "Dodaj DS zapis";
$_LANG['nicsk_dnssec_keytag'] = "Oznaka ključa (key tag)";
$_LANG['nicsk_dnssec_algorithm'] = "Algoritam";
$_LANG['nicsk_dnssec_digesttype'] = "Vrsta sažetka (digest)";
$_LANG['nicsk_dnssec_digest'] = "Sažetak (digest)";
$_LANG['nicsk_dnssec_create'] = "Dodaj";
$_LANG['nicsk_dnssec_delete'] = "Izbriši";
$_LANG['nicsk_dnssec_confirmdelete'] = "Želiš li zaista izbrisati ovaj DS zapis?";
$_LANG['nicsk_dnssec_err_keytag'] = "Oznaka ključa mora biti broj od 0 do 65535.";
$_LANG['nicsk_dnssec_err_algorithm'] = "DNSSEC algoritam nije podržan.";
$_LANG['nicsk_dnssec_err_digesttype'] = "Vrsta sažetka nije podržana.";
$_LANG['nicsk_dnssec_err_digest'] = "Sažetak mora biti heksadecimalni niz duljine koju zahtijeva njegova vrsta.";
$_LANG['nicsk_dnssec_err_notfound'] = "DS zapis nije pronađen.";

$_LANG['nicsk_error_generic'] = "Registar domena trenutačno nije dostupan. Pokušaj ponovno kasnije.";
$_LANG['nicsk_error_notmanageable'] = "Ovom domenom trenutačno nije moguće upravljati.";
