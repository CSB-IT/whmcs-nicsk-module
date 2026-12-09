<?php

namespace NicSk\Epp;

use NicSk\Vendor\Metaregistrar\EPP\eppInfoContactResponse;

/**
 * contact:info response that also reads the skContactIdent:infData extension:
 *
 *   <skContactIdent:infData>
 *     <skContactIdent:legalForm>CORP</skContactIdent:legalForm>
 *     <skContactIdent:identValue>
 *       <skContactIdent:corpIdent>12345678</skContactIdent:corpIdent>   (or persIdent: YYYY-MM-DD)
 *     </skContactIdent:identValue>
 *   </skContactIdent:infData>
 */
class InfoContactResponse extends eppInfoContactResponse
{
    /**
     * Postal info forms with loc first, so the parent getters (getContactName, getContactCity, ...)
     * and the decoded getters read the localised form. SK-NIC returns int first, and int can be
     * out of date on contacts updated before UpdateContactRequest sent both forms.
     *
     * @return \NicSk\Vendor\Metaregistrar\EPP\eppContactPostalInfo[]
     */
    public function getContactPostalInfo()
    {
        $postalInfo = parent::getContactPostalInfo();
        if (is_array($postalInfo) && count($postalInfo) > 1) {
            usort($postalInfo, function ($a, $b) {
                return ($a->getType() === \NicSk\Vendor\Metaregistrar\EPP\eppContact::TYPE_LOC ? 0 : 1)
                    <=> ($b->getType() === \NicSk\Vendor\Metaregistrar\EPP\eppContact::TYPE_LOC ? 0 : 1);
            });
        }
        return $postalInfo;
    }

    /**
     * CORP, PERS, or null when the registry sent no skContactIdent:infData.
     */
    public function getLegalForm(): ?string
    {
        $value = $this->identValue('legalForm');
        return $value === null ? null : strtoupper($value);
    }

    public function getCorpIdent(): ?string
    {
        return $this->identValue('corpIdent');
    }

    /**
     * Birth date (YYYY-MM-DD) of a PERS contact, if the registry has one.
     */
    public function getBirthDate(): ?string
    {
        return $this->identValue('persIdent');
    }

    /**
     * The identifier matching the legal form: corpIdent for CORP, persIdent for PERS.
     */
    public function getIdent(): ?string
    {
        return $this->getLegalForm() === ContactIdent::CORP ? $this->getCorpIdent() : $this->getBirthDate();
    }

    /**
     * Name, organisation, street lines, city and postcode without the HTML encoding that
     * eppContactPostalInfo applies to them.
     */
    public function getDecodedName(): string
    {
        return self::decode($this->getContactName());
    }

    public function getDecodedCompanyname(): string
    {
        return self::decode($this->getContactCompanyname());
    }

    /**
     * @return string[]
     */
    public function getDecodedStreets(): array
    {
        $postalInfo = $this->getContactPostalInfo();
        $streets = [];
        if (!empty($postalInfo[0])) {
            foreach ((array) $postalInfo[0]->getStreets() as $street) {
                $streets[] = self::decode($street);
            }
        }
        return $streets;
    }

    public static function decode($value): string
    {
        return html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');
    }

    private function identValue(string $localName): ?string
    {
        $nodes = $this->getElementsByTagNameNS(ContactIdent::NS, $localName);
        if ($nodes->length === 0) {
            return null;
        }
        $value = trim((string) $nodes->item(0)->nodeValue);
        return $value === '' ? null : $value;
    }
}
