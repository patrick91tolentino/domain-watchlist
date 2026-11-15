<?php

declare(strict_types=1);

namespace App\Watchlist;

/**
 * A registered domain name: exactly a name and an extension, lowercase ASCII letters,
 * digits and hyphens only, so nothing else can reach a lookup URL (T7, T8).
 */
final readonly class DomainName
{
    private const string LABEL_CHARACTERS = 'abcdefghijklmnopqrstuvwxyz0123456789-';

    private const int MAX_LABEL_LENGTH = 63;

    private function __construct(
        public string $name,
        public string $extension,
    ) {}

    /**
     * The checks run in the order of D5 in A3.
     *
     * @param  list<string>  $extensions
     */
    public static function tryFromInput(string $input, array $extensions): self|NameRejection
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return NameRejection::Empty;
        }

        // Any byte outside ASCII, before lowercasing: mb_strtolower would turn the Kelvin sign into "k".
        if (preg_match('/[\x80-\xFF]/', $trimmed) === 1) {
            return NameRejection::NotAscii;
        }

        $name = strtolower($trimmed);
        $labels = explode('.', $name);

        $rejection = self::shapeRejection($name, $labels) ?? self::labelRejection($labels);
        if ($rejection !== null) {
            return $rejection;
        }

        if (count($labels) === 1) {
            return NameRejection::NoExtension;
        }

        if (! in_array($labels[1], $extensions, true)) {
            return NameRejection::UnsupportedExtension;
        }

        return new self($name, $labels[1]);
    }

    /**
     * @param  list<string>  $labels
     */
    private static function shapeRejection(string $name, array $labels): ?NameRejection
    {
        if (strpbrk($name, '/:?#@') !== false) {
            return NameRejection::LooksLikeUrl;
        }

        // Counting only the non-empty parts lets "shop..com" report its empty part.
        if (count(array_filter($labels, fn(string $label): bool => $label !== '')) > 2) {
            return NameRejection::Subdomain;
        }

        return in_array('', $labels, true) ? NameRejection::EmptyLabel : null;
    }

    /**
     * @param  list<string>  $labels
     */
    private static function labelRejection(array $labels): ?NameRejection
    {
        foreach ($labels as $label) {
            if (strspn($label, self::LABEL_CHARACTERS) !== strlen($label)
                || str_starts_with($label, '-')
                || str_ends_with($label, '-')) {
                return NameRejection::BadLabel;
            }
        }

        // At most two parts of 63 characters reach this point, so the 253 total can't be exceeded.
        foreach ($labels as $label) {
            if (strlen($label) > self::MAX_LABEL_LENGTH) {
                return NameRejection::TooLong;
            }
        }

        return null;
    }
}
