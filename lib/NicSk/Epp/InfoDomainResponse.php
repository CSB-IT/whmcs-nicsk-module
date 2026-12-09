<?php

namespace NicSk\Epp;

use NicSk\Vendor\Metaregistrar\EPP\eppDnssecInfoDomainResponse;
use NicSk\Vendor\Metaregistrar\EPP\eppSecdns;

/**
 * domain:info response with the secDNS-1.1, rgp-1.0 and auxcontact-0.1 extensions read together.
 */
class InfoDomainResponse extends eppDnssecInfoDomainResponse
{
    const NS_RGP = 'urn:ietf:params:xml:ns:rgp-1.0';
    const NS_AUXCONTACT = 'urn:ietf:params:xml:ns:auxcontact-0.1';

    /**
     * Domain status names (s attribute values), e.g. ['ok'] or ['clientTransferProhibited'].
     *
     * @return string[]
     */
    public function getStatusNames(): array
    {
        $names = [];
        foreach ((array) $this->getDomainStatuses() as $status) {
            $names[] = (string) $status->getStatusname();
        }
        return $names;
    }

    public function hasStatus(string $status): bool
    {
        return in_array($status, $this->getStatusNames(), true);
    }

    /**
     * RGP statuses from rgp:infData, e.g. ['redemptionPeriod'].
     *
     * @return string[]
     */
    public function getRgpStatuses(): array
    {
        $statuses = [];
        foreach ($this->getElementsByTagNameNS(self::NS_RGP, 'rgpStatus') as $node) {
            $statuses[] = (string) $node->getAttribute('s');
        }
        return $statuses;
    }

    public function isInRedemption(): bool
    {
        return in_array('redemptionPeriod', $this->getRgpStatuses(), true);
    }

    /**
     * Auxiliary contacts from auxcontact:infData.
     *
     * @return array<int, array{type: string, id: string}>
     */
    public function getAuxContacts(): array
    {
        $contacts = [];
        foreach ($this->getElementsByTagNameNS(self::NS_AUXCONTACT, 'contact') as $node) {
            $contacts[] = [
                'type' => (string) $node->getAttribute('type'),
                'id' => trim((string) $node->nodeValue),
            ];
        }
        return $contacts;
    }

    /**
     * DS records as plain arrays, in the order the registry returned them.
     *
     * @return array<int, array{keyTag: string, alg: string, digestType: string, digest: string}>
     */
    public function getDsRecords(): array
    {
        $records = [];
        foreach ((array) $this->getKeydata() as $secdns) {
            /* @var eppSecdns $secdns */
            $records[] = [
                'keyTag' => (string) $secdns->getKeytag(),
                'alg' => (string) $secdns->getAlgorithm(),
                'digestType' => (string) $secdns->getDigestType(),
                'digest' => (string) $secdns->getDigest(),
            ];
        }
        return $records;
    }

    /**
     * Hostnames of the delegated nameservers, lower-case.
     *
     * @return string[]
     */
    public function getNameserverNames(): array
    {
        $names = [];
        foreach ((array) $this->getDomainNameservers() as $host) {
            $names[] = strtolower(rtrim((string) $host->getHostname(), '.'));
        }
        return $names;
    }

    /**
     * Admin and tech contact ids by type ('admin' => [...], 'tech' => [...]).
     *
     * @return array<string, string[]>
     */
    public function getContactIdsByType(): array
    {
        $contacts = [];
        foreach ((array) $this->getDomainContacts() as $handle) {
            $contacts[$handle->getContactType()][] = (string) $handle->getContactHandle();
        }
        return $contacts;
    }

    public function getDomainTransferDate()
    {
        return $this->queryPath('/epp:epp/epp:response/epp:resData/domain:infData/domain:trDate');
    }
}
