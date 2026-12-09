<?php

namespace NicSk\Epp;

use InvalidArgumentException;

/**
 * The sk-contact-ident-0.2 data of a contact: legal form (CORP / PERS) and its identifier.
 *
 * CORP: corpIdent is the company identifier (IČO for Slovak companies, the official register
 * number for foreign ones), at most 32 characters. PERS: persIdent is the birth date, an xs:date
 * (YYYY-MM-DD). The XSD makes identValue optional, but SK-NIC requires the full birth date of an
 * individual (its web interface does too), so new PERS contacts need one.
 */
class ContactIdent
{
    const NS = 'http://www.sk-nic.sk/xml/epp/sk-contact-ident-0.2';
    const CORP = 'CORP';
    const PERS = 'PERS';

    /** @var string */
    private $legalForm;

    /** @var string|null */
    private $ident;

    /**
     * @param bool $validate false for data read back from the registry, which is taken as it is
     *                       (e.g. an older contact without a company identifier or birth date)
     */
    public function __construct(string $legalForm, ?string $ident = null, bool $validate = true)
    {
        $legalForm = strtoupper(trim($legalForm));
        if (!in_array($legalForm, [self::CORP, self::PERS], true)) {
            throw new InvalidArgumentException('Invalid SK-NIC legal form: ' . $legalForm);
        }

        $ident = $ident === null ? null : trim($ident);
        if ($ident === '') {
            $ident = null;
        }

        if (!$validate) {
            // No further checks.
        } elseif ($legalForm === self::CORP) {
            if ($ident === null) {
                throw new InvalidArgumentException('A company (CORP) contact needs a company identifier.');
            }
            if (mb_strlen($ident) > 32) {
                throw new InvalidArgumentException('The company identifier can be at most 32 characters long.');
            }
        } elseif ($ident === null) {
            throw new InvalidArgumentException('An individual (PERS) contact needs a full birth date (YYYY-MM-DD).');
        } elseif (self::normalizeBirthDate($ident) !== $ident) {
            throw new InvalidArgumentException('The birth date must be a valid date in YYYY-MM-DD format.');
        }

        $this->legalForm = $legalForm;
        $this->ident = $ident;
    }

    public function getLegalForm(): string
    {
        return $this->legalForm;
    }

    public function getIdent(): ?string
    {
        return $this->ident;
    }

    public function isCorp(): bool
    {
        return $this->legalForm === self::CORP;
    }

    /**
     * Normalizes a birth date to YYYY-MM-DD. Accepts YYYY-MM-DD, YYYY.MM.DD, YYYY/MM/DD and
     * DD.MM.YYYY (with optional spaces). Returns null for an empty value. Throws for anything else,
     * including a bare year: persIdent is an xs:date and SK-NIC needs the full date.
     */
    public static function normalizeBirthDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $compact = preg_replace('/\s+/', '', $value);
        if (preg_match('/^(\d{4})[-.\/](\d{1,2})[-.\/](\d{1,2})\.?$/', $compact, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[-.\/](\d{1,2})[-.\/](\d{4})\.?$/', $compact, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            throw new InvalidArgumentException('The birth date must be a valid date in YYYY-MM-DD format.');
        }

        if (!checkdate($month, $day, $year) || $year < 1900 || mktime(0, 0, 0, $month, $day, $year) > time()) {
            throw new InvalidArgumentException('The birth date must be a valid date in YYYY-MM-DD format.');
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /**
     * The skContactIdent:create element for a contact:create command.
     */
    public function toCreateElement(\DOMDocument $document): \DOMElement
    {
        $create = $document->createElementNS(self::NS, 'skContactIdent:create');
        $create->appendChild($document->createElementNS(self::NS, 'skContactIdent:legalForm', $this->legalForm));

        if ($this->ident !== null) {
            $identValue = $document->createElementNS(self::NS, 'skContactIdent:identValue');
            $element = $document->createElementNS(self::NS, $this->isCorp() ? 'skContactIdent:corpIdent' : 'skContactIdent:persIdent');
            $element->appendChild($document->createTextNode($this->ident));
            $identValue->appendChild($element);
            $create->appendChild($identValue);
        }

        return $create;
    }
}
