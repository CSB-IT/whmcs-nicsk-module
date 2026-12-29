<?php

$_LANG['nicsk_legalform'] = "Forma jurídica";
$_LANG['nicsk_legalform_dropdown']['Individual'] = "Particular";
$_LANG['nicsk_legalform_dropdown']['Company'] = "Empresa / autónomo";
$_LANG['nicsk_corpident'] = "Número de identificación de la empresa";
$_LANG['nicsk_corpident_desc'] = "Número de identificación de la empresa (IČO), el número que figura en el registro mercantil oficial o un NIF-IVA de la UE";
$_LANG['nicsk_birthdate'] = "Fecha de nacimiento";
$_LANG['nicsk_birthdate_desc'] = "Obligatoria para particulares, formato: AAAA-MM-DD";

$_LANG['nicsk_dnssec_title'] = "DNSSEC";
$_LANG['nicsk_dnssec_intro'] = "Añade aquí el registro DS de tu zona firmada. Un dominio con al menos un registro DS consta como firmado en el organismo de registro.";
$_LANG['nicsk_dnssec_success'] = "La configuración de DNSSEC se ha guardado.";
$_LANG['nicsk_dnssec_dsrecords'] = "Registros DS";
$_LANG['nicsk_dnssec_none'] = "Este dominio no tiene registros DS.";
$_LANG['nicsk_dnssec_addrecord'] = "Añadir registro DS";
$_LANG['nicsk_dnssec_keytag'] = "Identificador de clave (key tag)";
$_LANG['nicsk_dnssec_algorithm'] = "Algoritmo";
$_LANG['nicsk_dnssec_digesttype'] = "Tipo de digest";
$_LANG['nicsk_dnssec_digest'] = "Digest (huella)";
$_LANG['nicsk_dnssec_create'] = "Añadir";
$_LANG['nicsk_dnssec_delete'] = "Eliminar";
$_LANG['nicsk_dnssec_confirmdelete'] = "¿Seguro que quieres eliminar este registro DS?";
$_LANG['nicsk_dnssec_err_keytag'] = "El identificador de clave debe ser un número entre 0 y 65535.";
$_LANG['nicsk_dnssec_err_algorithm'] = "Algoritmo DNSSEC no compatible.";
$_LANG['nicsk_dnssec_err_digesttype'] = "Tipo de digest no compatible.";
$_LANG['nicsk_dnssec_err_digest'] = "El digest debe ser una cadena hexadecimal con la longitud que exige su tipo.";
$_LANG['nicsk_dnssec_err_notfound'] = "No se ha encontrado el registro DS.";

$_LANG['nicsk_error_generic'] = "No se ha podido conectar con el registro de dominios. Inténtalo de nuevo más tarde.";
$_LANG['nicsk_error_notmanageable'] = "Este dominio no se puede gestionar en este momento.";
