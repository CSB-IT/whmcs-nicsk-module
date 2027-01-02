<?php

$_LANG['nicsk_legalform'] = "Forma giuridica";
$_LANG['nicsk_legalform_dropdown']['Individual'] = "Persona fisica";
$_LANG['nicsk_legalform_dropdown']['Company'] = "Azienda / ditta individuale";
$_LANG['nicsk_corpident'] = "Numero identificativo dell'azienda";
$_LANG['nicsk_corpident_desc'] = "Numero identificativo dell'azienda (IČO), numero nel registro ufficiale delle imprese o partita IVA UE";
$_LANG['nicsk_birthdate'] = "Data di nascita";
$_LANG['nicsk_birthdate_desc'] = "Obbligatoria per le persone fisiche, formato: AAAA-MM-GG";

$_LANG['nicsk_dnssec_title'] = "DNSSEC";
$_LANG['nicsk_dnssec_intro'] = "Aggiungi qui il record DS della tua zona firmata. Un dominio con almeno un record DS risulta firmato presso il registro.";
$_LANG['nicsk_dnssec_success'] = "Le impostazioni DNSSEC sono state salvate.";
$_LANG['nicsk_dnssec_dsrecords'] = "Record DS";
$_LANG['nicsk_dnssec_none'] = "Questo dominio non ha record DS.";
$_LANG['nicsk_dnssec_addrecord'] = "Aggiungi record DS";
$_LANG['nicsk_dnssec_keytag'] = "Identificativo della chiave (key tag)";
$_LANG['nicsk_dnssec_algorithm'] = "Algoritmo";
$_LANG['nicsk_dnssec_digesttype'] = "Tipo di digest";
$_LANG['nicsk_dnssec_digest'] = "Digest (impronta)";
$_LANG['nicsk_dnssec_create'] = "Aggiungi";
$_LANG['nicsk_dnssec_delete'] = "Elimina";
$_LANG['nicsk_dnssec_confirmdelete'] = "Vuoi davvero eliminare questo record DS?";
$_LANG['nicsk_dnssec_err_keytag'] = "L'identificativo della chiave deve essere un numero compreso tra 0 e 65535.";
$_LANG['nicsk_dnssec_err_algorithm'] = "Algoritmo DNSSEC non supportato.";
$_LANG['nicsk_dnssec_err_digesttype'] = "Tipo di digest non supportato.";
$_LANG['nicsk_dnssec_err_digest'] = "Il digest deve essere una stringa esadecimale della lunghezza richiesta dal suo tipo.";
$_LANG['nicsk_dnssec_err_notfound'] = "Il record DS non è stato trovato.";

$_LANG['nicsk_error_generic'] = "Al momento il registro dei domini non è raggiungibile. Riprova più tardi.";
$_LANG['nicsk_error_notmanageable'] = "Al momento questo dominio non può essere gestito.";
