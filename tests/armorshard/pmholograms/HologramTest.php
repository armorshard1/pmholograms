<?php

declare(strict_types=1);

namespace armorshard\pmholograms;

use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function count;

final class HologramTest extends TestCase {
    public static function pageInsertProvider(): Generator {
        yield "append to empty" => [
            [],
            0,
        ];

        yield "append to non-empty (1)" => [
            [new HologramPage("test", "")],
            1,
        ];

        yield "append to non-empty (many)" => [
            [new HologramPage("test", ""), new HologramPage("test", ""), new HologramPage("test", "")],
            3,
        ];

        yield "middle (many)" => [
            [new HologramPage("test", ""), new HologramPage("test", ""), new HologramPage("test", "")],
            2,
        ];

        yield "first (1)" => [
            [new HologramPage("test", "")],
            0,
        ];

        yield "first (many)" => [
            [new HologramPage("test", ""), new HologramPage("test", ""), new HologramPage("test", "")],
            0,
        ];
    }

    #[DataProvider('pageInsertProvider')]
    public function testPageInsert(array $initialPages, int $index): void {
        $holo = new ReflectionClass(Hologram::class)->newInstanceWithoutConstructor();
        new ReflectionClass(Hologram::class)->getProperty("spawned")->setValue($holo, false);
        new ReflectionClass(Hologram::class)->getProperty("pages")->setValue($holo, $initialPages);

        $pagesBefore = $holo->getPages();
        $holo->insertPage($index, $page = new HologramPage("test", ""));
        $pagesAfter = $holo->getPages();

        //Check counts
        $this->assertSame(count($pagesBefore), count($pagesAfter) - 1);

        //Check that we inserted the page at the right spot
        $this->assertSame($pagesAfter[$index], $page);

        //Check all other pages
        foreach ($pagesBefore as $i => $p) {
            if ($i < $index) {
                $this->assertSame($p, $pagesAfter[$i]);
            } elseif ($i >= $index) {
                $this->assertSame($p, $pagesAfter[$i + 1]);
            }
        }
    }

    public static function pageRemoveProvider(): Generator {
        yield "middle (many)" => [
            [new HologramPage("test", ""), new HologramPage("test", ""), new HologramPage("test", "")],
            1,
        ];

        yield "last (many)" => [
            [new HologramPage("test", ""), new HologramPage("test", ""), new HologramPage("test", "")],
            2,
        ];

        yield "first (1)" => [
            [new HologramPage("test", "")],
            0,
        ];

        yield "first (many)" => [
            [new HologramPage("test", ""), new HologramPage("test", ""), new HologramPage("test", "")],
            0,
        ];
    }

    #[DataProvider('pageRemoveProvider')]
    public function testPageRemove(array $initialPages, int $index): void {
        $holo = new ReflectionClass(Hologram::class)->newInstanceWithoutConstructor();
        new ReflectionClass(Hologram::class)->getProperty("spawned")->setValue($holo, false);
        new ReflectionClass(Hologram::class)->getProperty("pages")->setValue($holo, $initialPages);

        $pagesBefore = $holo->getPages();
        $holo->removePage($index);
        $pagesAfter = $holo->getPages();

        //Check counts
        $this->assertSame(count($pagesBefore), count($pagesAfter) + 1);

        //Check pages
        foreach ($pagesBefore as $i => $p) {
            if ($i < $index) {
                $this->assertSame($p, $pagesAfter[$i]);
            } elseif ($i > $index) {
                $this->assertSame($p, $pagesAfter[$i - 1]);
            }
        }
    }
}
