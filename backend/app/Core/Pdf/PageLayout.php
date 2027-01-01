<?php

namespace App\Core\Pdf;

/**
 * Layout of a letter in mm (Auftrag 39 F): margins of page 1 and of the following pages, and the address field in the
 * window of a C5 envelope. The defaults and the area of the page number are the ones of the guide docs/briefpapier/
 * (values.json there; a test keeps both the same).
 */
final readonly class PageLayout
{
    public const DEFAULTS = [
        'topFirst' => 100,
        'topFollowing' => 35,
        'bottom' => 25,
        'left' => 20,
        'right' => 20,
        'addressLeft' => 20,
        'addressTop' => 50,
        'addressWidth' => 75,
        'addressHeight' => 30,
    ];

    /**
     * The area at the bottom right that a letterhead leaves free for the page number (Auftrag 88), in mm: its size and
     * the distance of its lower edge from the edge of the page. Its right edge is the right margin of the text. Fixed, so
     * that the guide can promise it; wide enough for «Seite 99 von 99» in every font of PdfFonts.
     */
    public const PAGE_NUMBER = [
        'pageNumberWidth' => 30,
        'pageNumberHeight' => 6,
        'pageNumberBottom' => 8,
    ];

    /** The least bottom margin: what a printer needs; with a page number the text ends above its area. */
    public static function minBottom(bool $withPageNumber): float
    {
        return $withPageNumber ? self::PAGE_NUMBER['pageNumberBottom'] + self::PAGE_NUMBER['pageNumberHeight'] : 5;
    }

    public function __construct(
        public float $topFirst = self::DEFAULTS['topFirst'],
        public float $topFollowing = self::DEFAULTS['topFollowing'],
        public float $bottom = self::DEFAULTS['bottom'],
        public float $left = self::DEFAULTS['left'],
        public float $right = self::DEFAULTS['right'],
        public float $addressLeft = self::DEFAULTS['addressLeft'],
        public float $addressTop = self::DEFAULTS['addressTop'],
        public float $addressWidth = self::DEFAULTS['addressWidth'],
        public float $addressHeight = self::DEFAULTS['addressHeight'],
    ) {}

    /**
     * @param  array<string, mixed>|null  $values  keys as in DEFAULTS; missing ones take the default
     */
    public static function fromArray(?array $values): self
    {
        $merged = array_merge(self::DEFAULTS, array_intersect_key(array_filter($values ?? [], 'is_numeric'), self::DEFAULTS));

        return new self(...array_map('floatval', $merged));
    }

    /**
     * @return array<string, float>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
