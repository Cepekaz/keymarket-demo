<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog;

use App\Catalog\TextNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextNormalizerTest extends TestCase
{
    #[DataProvider('names')]
    public function testNormalizesTextForSearch(string $input, string $expected): void
    {
        self::assertSame($expected, TextNormalizer::normalize($input));
    }

    /** @return iterable<string, array{string, string}> */
    public static function names(): iterable
    {
        yield 'typographic apostrophe, hyphen, trademark' => ["Marvel\u{2019}s Spider-Man\u{2122} Remastered", 'marvels spider man remastered'];
        yield 'accents' => ["God of War Ragnar\u{F6}k", 'god of war ragnarok'];
        yield 'registered sign' => ["Pok\u{E9}mon\u{AE} Legends", 'pokemon legends'];
        yield 'abbreviation with dots' => ['S.T.A.L.K.E.R. 2: Heart of Chornobyl', 'stalker 2 heart of chornobyl'];
        yield 'domain-like platform name' => ['Battle.net Key', 'battlenet key'];
        yield 'thousands separator' => ['Warhammer 40,000: Space Marine 2', 'warhammer 40000 space marine 2'];
        yield 'extra spaces and case' => ['  ELDEN   RING  ', 'elden ring'];
        yield 'only symbols' => ['!!! ???', ''];
    }

    public function testWordsAreUniqueAndLimited(): void
    {
        self::assertSame(['gta', 'v', 'pc'], TextNormalizer::words('gta v gta pc steam', 3));
        self::assertSame([], TextNormalizer::words(''));
    }
}
