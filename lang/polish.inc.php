<?php

$_LANG['nicsk_legalform'] = "Forma prawna";
$_LANG['nicsk_legalform_dropdown']['Individual'] = "Osoba fizyczna";
$_LANG['nicsk_legalform_dropdown']['Company'] = "Firma / jednoosobowa działalność gospodarcza";
$_LANG['nicsk_corpident'] = "Numer identyfikacyjny firmy";
$_LANG['nicsk_corpident_desc'] = "Numer identyfikacyjny firmy (IČO), numer w oficjalnym rejestrze przedsiębiorców lub numer VAT UE";
$_LANG['nicsk_birthdate'] = "Data urodzenia";
$_LANG['nicsk_birthdate_desc'] = "Wymagana w przypadku osób fizycznych, format: RRRR-MM-DD";

$_LANG['nicsk_dnssec_title'] = "DNSSEC";
$_LANG['nicsk_dnssec_intro'] = "Dodaj tutaj rekord DS swojej podpisanej strefy. Domena z co najmniej jednym rekordem DS jest w rejestrze traktowana jako podpisana.";
$_LANG['nicsk_dnssec_success'] = "Ustawienia DNSSEC zostały zapisane.";
$_LANG['nicsk_dnssec_dsrecords'] = "Rekordy DS";
$_LANG['nicsk_dnssec_none'] = "Ta domena nie ma rekordów DS.";
$_LANG['nicsk_dnssec_addrecord'] = "Dodaj rekord DS";
$_LANG['nicsk_dnssec_keytag'] = "Identyfikator klucza (key tag)";
$_LANG['nicsk_dnssec_algorithm'] = "Algorytm";
$_LANG['nicsk_dnssec_digesttype'] = "Typ skrótu (digest)";
$_LANG['nicsk_dnssec_digest'] = "Skrót (digest)";
$_LANG['nicsk_dnssec_create'] = "Dodaj";
$_LANG['nicsk_dnssec_delete'] = "Usuń";
$_LANG['nicsk_dnssec_confirmdelete'] = "Czy na pewno chcesz usunąć ten rekord DS?";
$_LANG['nicsk_dnssec_err_keytag'] = "Identyfikator klucza musi być liczbą od 0 do 65535.";
$_LANG['nicsk_dnssec_err_algorithm'] = "Nieobsługiwany algorytm DNSSEC.";
$_LANG['nicsk_dnssec_err_digesttype'] = "Nieobsługiwany typ skrótu.";
$_LANG['nicsk_dnssec_err_digest'] = "Skrót musi być ciągiem szesnastkowym o długości wymaganej dla jego typu.";
$_LANG['nicsk_dnssec_err_notfound'] = "Nie znaleziono rekordu DS.";

$_LANG['nicsk_error_generic'] = "Nie udało się połączyć z rejestrem domen. Spróbuj ponownie później.";
$_LANG['nicsk_error_notmanageable'] = "Tą domeną nie można teraz zarządzać.";
