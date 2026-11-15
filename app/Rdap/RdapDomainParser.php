<?php

declare(strict_types=1);

namespace App\Rdap;

use App\Watchlist\DomainName;
use Carbon\CarbonImmutable;
use DateTimeImmutable;

/**
 * Turns a decoded RDAP answer into a sanitised DomainRecord, or refuses it (T4, T11).
 */
final class RdapDomainParser
{
    // `D` stops `$` from accepting a trailing new line.
    private const string STATUS_PATTERN = '/^[a-z ]{1,64}$/D';

    private const int MAX_STATUSES = 20;

    private const int MAX_REGISTRAR_LENGTH = 120;

    // The fraction is dropped: PIR's varies in length (validation.md V4) and seconds are enough.
    private const string DATE_PATTERN = '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.\d{1,9})?(Z|[+-]\d{2}:\d{2})$/D';

    private const array DATED_EVENTS = ['registration', 'expiration'];

    /**
     * @param  array<mixed>  $json
     *
     * @throws UnexpectedRdapResponse
     */
    public function parse(array $json, DomainName $requested): DomainRecord
    {
        if (($json['objectClassName'] ?? null) !== 'domain') {
            throw new UnexpectedRdapResponse('The answer is not a domain object.');
        }

        $ldhName = $json['ldhName'] ?? null;
        if (! is_string($ldhName) || strtolower($ldhName) !== $requested->name) {
            throw new UnexpectedRdapResponse('The answer is for another domain.');
        }

        $dates = $this->eventDates($json['events'] ?? []);

        return new DomainRecord(
            name: $requested->name,
            registeredAt: $dates['registration'] ?? null,
            expiresAt: $dates['expiration'] ?? null,
            statuses: $this->statuses($json['status'] ?? []),
            registrar: $this->registrar($json['entities'] ?? []),
        );
    }

    /**
     * @return array<string, CarbonImmutable>  the first date of each event action in DATED_EVENTS
     */
    private function eventDates(mixed $events): array
    {
        if (! is_array($events)) {
            throw new UnexpectedRdapResponse('The events are not a list.');
        }

        $dates = [];
        foreach ($events as $event) {
            $action = is_array($event) ? ($event['eventAction'] ?? null) : null;
            $date = is_array($event) ? ($event['eventDate'] ?? null) : null;
            if (! is_string($action) || ! in_array($action, self::DATED_EVENTS, true) || $date === null) {
                continue;
            }

            $dates[$action] ??= $this->date($date);
        }

        return $dates;
    }

    private function date(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || preg_match(self::DATE_PATTERN, $value, $parts) !== 1) {
            throw new UnexpectedRdapResponse('An event date is not in RFC 3339 form.');
        }

        // createFromFormat rolls 30 February over to March; the warning is the only sign of it.
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $parts[1] . $parts[2]);
        if ($date === false || DateTimeImmutable::getLastErrors() !== false) {
            throw new UnexpectedRdapResponse('An event date is not a real date.');
        }

        return CarbonImmutable::instance($date)->utc();
    }

    /**
     * @return list<string>
     */
    private function statuses(mixed $statuses): array
    {
        if (! is_array($statuses)) {
            return [];
        }

        $kept = [];
        foreach ($statuses as $status) {
            $lowered = is_string($status) ? strtolower($status) : '';
            if (preg_match(self::STATUS_PATTERN, $lowered) === 1) {
                $kept[] = $lowered;
            }
        }

        return array_slice($kept, 0, self::MAX_STATUSES);
    }

    private function registrar(mixed $entities): ?string
    {
        if (! is_array($entities)) {
            return null;
        }

        foreach ($entities as $entity) {
            $roles = is_array($entity) ? ($entity['roles'] ?? null) : null;
            if (is_array($entity) && is_array($roles) && in_array('registrar', $roles, true)) {
                return $this->sanitised($this->vcardFullName($entity['vcardArray'] ?? null));
            }
        }

        return null;
    }

    private function vcardFullName(mixed $vcard): ?string
    {
        $properties = is_array($vcard) ? ($vcard[1] ?? null) : null;
        if (! is_array($properties)) {
            return null;
        }

        foreach ($properties as $property) {
            $value = is_array($property) ? ($property[3] ?? null) : null;
            if (is_array($property) && ($property[0] ?? null) === 'fn' && is_string($value)) {
                return $value;
            }
        }

        return null;
    }

    private function sanitised(?string $text): ?string
    {
        // Cc is C0, DEL and C1; Cf is the invisible format characters, such as U+202E, which reverses
        // the text after it. preg_replace returns null on invalid UTF-8, which is refused too.
        $stripped = $text === null ? null : preg_replace('/[\p{Cc}\p{Cf}]+/u', '', $text);
        if ($stripped === null) {
            return null;
        }

        $capped = mb_substr(trim($stripped), 0, self::MAX_REGISTRAR_LENGTH);

        return $capped === '' ? null : $capped;
    }
}
