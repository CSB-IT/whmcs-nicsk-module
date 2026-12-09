<?php
/**
 * .sk / .org.sk additional domain fields. Include this file from
 * [WHMCS]/resources/domains/additionalfields.php:
 *
 *     include ROOTDIR . '/modules/registrars/nicsk/additionaldomainfields.inc.php';
 *
 * SK-NIC (sk-contact-ident-0.2) needs the legal form of the registrant: a company (CORP) with its
 * company identifier (IČO, register number or EU VAT number), or an individual (PERS) with the full birth date.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

$additionaldomainfields['.sk'][] = [
    'Name' => 'legalForm',
    'LangVar' => 'nicsk_legalform',
    'Type' => 'dropdown',
    'Options' => 'Individual|' . ($_LANG['nicsk_legalform_dropdown']['Individual'] ?? 'Individual')
        . ',Company|' . ($_LANG['nicsk_legalform_dropdown']['Company'] ?? 'Company / sole trader'),
    'Default' => 'Individual',
    'Required' => true,
];

$additionaldomainfields['.sk'][] = [
    'Name' => 'corpIdent',
    'LangVar' => 'nicsk_corpident',
    'Type' => 'text',
    'Size' => '32',
    'Default' => '',
    'Description' => $_LANG['nicsk_corpident_desc'] ?? 'Company ID (IČO), the number in the official business register, or an EU VAT number',
    'Required' => [
        'legalForm' => ['Company'],
    ],
];

$additionaldomainfields['.sk'][] = [
    'Name' => 'birthDate',
    'LangVar' => 'nicsk_birthdate',
    'Type' => 'text',
    'Size' => '10',
    'Default' => '',
    'Description' => $_LANG['nicsk_birthdate_desc'] ?? 'Required for individuals, format: YYYY-MM-DD',
    'Required' => [
        'legalForm' => ['Individual'],
    ],
];

$additionaldomainfields['.org.sk'] = $additionaldomainfields['.sk'];
