<?php

declare(strict_types=1);

namespace armorshard\pmholograms;

use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use pocketmine\entity\Entity;
use pocketmine\entity\Location;
use pocketmine\world\Position;
use pocketmine\world\World;
use Ramsey\Uuid\Uuid;
use ReflectionClass;

use function count;

final class HologramTest extends TestCase {
    /** @var list<Entity> */
    private array $createdEntities = [];

    protected function tearDown(): void {
        foreach ($this->createdEntities as $entity) {
            new ReflectionClass(Entity::class)
                ->getProperty('closed')
                ->setValue($entity, true);
        }
        $this->createdEntities = [];
    }

    public static function pageInsertProvider(): Generator {
        yield 'append to empty' => [
            [],
            0,
        ];

        yield 'append to non-empty (1)' => [
            [new HologramPage('test', '')],
            1,
        ];

        yield 'append to non-empty (many)' => [
            [new HologramPage('test', ''), new HologramPage('test', ''), new HologramPage('test', '')],
            3,
        ];

        yield 'middle (many)' => [
            [new HologramPage('test', ''), new HologramPage('test', ''), new HologramPage('test', '')],
            2,
        ];

        yield 'first (1)' => [
            [new HologramPage('test', '')],
            0,
        ];

        yield 'first (many)' => [
            [new HologramPage('test', ''), new HologramPage('test', ''), new HologramPage('test', '')],
            0,
        ];
    }

    #[DataProvider('pageInsertProvider')]
    public function testPageInsert(array $initialPages, int $index): void {
        $holo = $this->makeHologram(false, $initialPages);

        $pagesBefore = $holo->getPages();
        $holo->insertPage($index, $page = new HologramPage('test', ''));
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
        yield 'middle (many)' => [
            [new HologramPage('test', ''), new HologramPage('test', ''), new HologramPage('test', '')],
            1,
        ];

        yield 'last (many)' => [
            [new HologramPage('test', ''), new HologramPage('test', ''), new HologramPage('test', '')],
            2,
        ];

        yield 'first (1)' => [
            [new HologramPage('test', '')],
            0,
        ];

        yield 'first (many)' => [
            [new HologramPage('test', ''), new HologramPage('test', ''), new HologramPage('test', '')],
            0,
        ];
    }

    #[DataProvider('pageRemoveProvider')]
    public function testPageRemove(array $initialPages, int $index): void {
        $holo = $this->makeHologram(false, $initialPages);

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

    public function testRemovePageRemapsViewerMap(): void {
        $pageA = new HologramPage('A', '');
        $pageC = new HologramPage('C', '');
        $e0 = $this->makeEntity(0);
        $e1 = $this->makeEntity(1);
        $e2 = $this->makeEntity(2);
        $viewMap = new PageViewerMap();
        $below = Uuid::uuid4();
        $at = Uuid::uuid4();
        $above = Uuid::uuid4();
        $viewMap->set($below, 0);
        $viewMap->set($at, 1);
        $viewMap->set($above, 2);

        $holo = $this->makeHologram(true, [$pageA, new HologramPage('B', ''), $pageC], [$e0, $e1, $e2], $viewMap);
        $holo->removePage(1);

        //Viewers below the removed page keep their page, viewers of the removed
        //page fall back to the previous page, and viewers above shift down
        $this->assertSame(0, $viewMap->get($below));
        $this->assertSame(0, $viewMap->get($at));
        $this->assertSame(1, $viewMap->get($above));
        $this->assertSame([$pageA, $pageC], $holo->getPages());
        $this->assertSame(0, $e0->getPageIndex());
        $this->assertSame(1, $e2->getPageIndex());
    }

    /**
     * @param list<HologramPage> $pages
     * @param list<HologramEntity> $entities
     */
    private function makeHologram(
        bool $spawned,
        array $pages,
        array $entities = [],
        ?PageViewerMap $viewMap = null,
    ): Hologram {
        $rc = new ReflectionClass(Hologram::class);
        $holo = $rc->newInstanceWithoutConstructor();
        $rc->getProperty('spawned')->setValue($holo, $spawned);
        $rc->getProperty('pages')->setValue($holo, $pages);
        $rc->getProperty('entities')->setValue($holo, $entities);
        $rc->getProperty('viewMap')->setValue($holo, $viewMap ?? new PageViewerMap());
        return $holo;
    }

    /**
     * Creates a fake HologramEntity. Only enough state is set up for
     * flagForDespawn() (through scheduleUpdate()) and respawnToAll() to work.
     */
    private function makeEntity(int $page): HologramEntity {
        $rc = new ReflectionClass(HologramEntity::class);
        $entity = $rc->newInstanceWithoutConstructor();
        $rc->getProperty('page')->setValue($entity, $page);
        $world = new ReflectionClass(World::class)->newInstanceWithoutConstructor();
        $location = new Location(0.0, 0.0, 0.0, null, 0.0, 0.0);
        new ReflectionClass(Position::class)
            ->getProperty('world')
            ->setValue($location, $world);
        new ReflectionClass(Entity::class)
            ->getProperty('location')
            ->setValue($entity, $location);
        new ReflectionClass(Entity::class)
            ->getProperty('id')
            ->setValue($entity, 0);
        $this->createdEntities[] = $entity;
        return $entity;
    }
}
