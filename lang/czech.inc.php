<?php

$_LANG['nicsk_legalform'] = "Právní forma";
$_LANG['nicsk_legalform_dropdown']['Individual'] = "Fyzická osoba";
$_LANG['nicsk_legalform_dropdown']['Company'] = "Firma / OSVČ";
$_LANG['nicsk_corpident'] = "IČO";
$_LANG['nicsk_corpident_desc'] = "Identifikační číslo (IČO), číslo v úředním obchodním rejstříku nebo DIČ platné v EU";
$_LANG['nicsk_birthdate'] = "Datum narození";
$_LANG['nicsk_birthdate_desc'] = "Povinné pro fyzické osoby, formát: RRRR-MM-DD";

$_LANG['nicsk_dnssec_title'] = "DNSSEC";
$_LANG['nicsk_dnssec_intro'] = "Zde přidejte DS záznam své podepsané zóny. Doména s alespoň jedním DS záznamem je v registru vedena jako podepsaná.";
$_LANG['nicsk_dnssec_success'] = "Nastavení DNSSEC bylo uloženo.";
$_LANG['nicsk_dnssec_dsrecords'] = "DS záznamy";
$_LANG['nicsk_dnssec_none'] = "Tato doména nemá žádné DS záznamy.";
$_LANG['nicsk_dnssec_addrecord'] = "Přidat DS záznam";
$_LANG['nicsk_dnssec_keytag'] = "Identifikátor klíče (key tag)";
$_LANG['nicsk_dnssec_algorithm'] = "Algoritmus";
$_LANG['nicsk_dnssec_digesttype'] = "Typ otisku (digest)";
$_LANG['nicsk_dnssec_digest'] = "Otisk (digest)";
$_LANG['nicsk_dnssec_create'] = "Přidat";
$_LANG['nicsk_dnssec_delete'] = "Smazat";
$_LANG['nicsk_dnssec_confirmdelete'] = "Opravdu chcete tento DS záznam smazat?";
$_LANG['nicsk_dnssec_err_keytag'] = "Identifikátor klíče musí být číslo od 0 do 65535.";
$_LANG['nicsk_dnssec_err_algorithm'] = "Nepodporovaný algoritmus DNSSEC.";
$_LANG['nicsk_dnssec_err_digesttype'] = "Nepodporovaný typ otisku.";
$_LANG['nicsk_dnssec_err_digest'] = "Otisk musí být hexadecimální řetězec o délce, kterou vyžaduje jeho typ.";
$_LANG['nicsk_dnssec_err_notfound'] = "DS záznam nebyl nalezen.";

$_LANG['nicsk_error_generic'] = "K registru domén se nepodařilo připojit. Zkuste to prosím později.";
$_LANG['nicsk_error_notmanageable'] = "Tuto doménu teď nelze spravovat.";
