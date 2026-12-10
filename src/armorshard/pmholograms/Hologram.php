<?php

declare(strict_types=1);

namespace armorshard\pmholograms;

use OutOfBoundsException;
use pocketmine\entity\Location;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use pocketmine\world\format\Chunk;
use pocketmine\world\World;
use pocketmine\world\WorldManager;
use Ramsey\Uuid\Uuid;

use function array_splice;
use function array_values;
use function assert;
use function count;
use function in_array;
use function is_array;
use function iterator_to_array;
use function max;
use function sprintf;

final class Hologram {
    /** @var list<HologramPage> */
    private array $pages;
    private PageViewerMap $viewMap;

    private bool $spawned;
    private ?HologramChunkListener $chunkListener;
    /**
     * We need to spawn an entity for each page
     * @var ?list<HologramEntity>
     */
    private ?array $entities;

    /**
     * @internal
     * Do not use in plugins. Use Holograms::createHologram() instead
     * @param iterable<HologramPage>   $pages
     * @param array<string, mixed> $usernames Lowercase usernames.
     * @param array<string, mixed> $uuids
     */
    public function __construct(
        iterable $pages,
        private readonly WorldManager $worldManager,
        public readonly Vector3 $pos,
        public readonly string $worldName,
        public readonly HologramVisibility $visibility,
        public readonly array $usernames,
        public readonly array $uuids,
    ) {
        $this->pages = array_values(is_array($pages) ? $pages : iterator_to_array($pages, false));
        $this->viewMap = new PageViewerMap();
        $world = $worldManager->getWorldByName($worldName);
        if ($world !== null) {
            $chunkListener = new HologramChunkListener($this->onChunkLoad(...), $this->onChunkUnload(...));
            $world->registerChunkListener($chunkListener, $pos->getFloorX() >> 4, $pos->getFloorZ() >> 4);
            $this->chunkListener = $chunkListener;
            if ($world->isChunkLoaded($pos->getFloorX() >> 4, $pos->getFloorZ() >> 4)) {
                $this->spawned = true;
                $this->entities = $this->createAndSpawnEntities($world);
            } else {
                $this->spawned = false;
                $this->entities = [];
            }
        } else {
            $this->spawned = false;
            $this->entities = null;
            $this->chunkListener = null;
        }
    }

    /**
     * Add the given page to the end of the page list.
     * @param HologramPage $page
     */
    public function appendPage(HologramPage $page): void {
        $this->insertPage(count($this->pages), $page);
    }

    /**
     * Insert the given page at the specified index. Shifts the page currently
     * at that position and any subsequent page to the right
     * @param int $index The page index must be between zero and the total number of pages (inclusive).
     * @param HologramPage $page
     * @return void
     * @throws OutOfBoundsException
     */
    public function insertPage(int $index, HologramPage $page): void {
        if ($index < 0 || $index > count($this->pages)) {
            throw new OutOfBoundsException(sprintf(
                'Page index %d is out of bounds. Must be in [0, %d].',
                $index,
                count($this->pages),
            ));
        }

        array_splice($this->pages, $index, 0, [$page]);

        //If we are not spawned, there is nothing else to do
        if (!$this->spawned) {
            return;
        }

        //We are spawned, create a new entity
        assert($this->entities !== null, 'We are spawned, $this->entities should be an array');
        $world = $this->worldManager->getWorldByName($this->worldName);
        assert($world !== null, 'We are spawned, world should be loaded');
        $ent = new HologramEntity(
            Location::fromObject($this->pos, $world),
            $index,
            $this->visibility,
            $this->usernames,
            $this->uuids,
            $this->viewMap,
        );
        $ent->setNameTag(self::getNameTagText($page));

        foreach ($this->viewMap->getViewers() as $uuid => $viewing) {
            if ($viewing >= $index) {
                $this->viewMap->set(Uuid::fromBytes($uuid), $viewing + 1);
            }
        }
        foreach ($this->entities as $entity) {
            if ($entity->getPageIndex() >= $index) {
                $entity->setPageIndex($entity->getPageIndex() + 1);
            }
        }

        $ent->spawnToAll();
        array_splice($this->entities, $index, 0, [$ent]);
    }

    /**
     * Set the content of the page at the given index.
     * @param int $index The page index must be between zero (inclusive) and the total number of pages (exclusive).
     * @param HologramPage $page
     * @return void
     * @throws OutOfBoundsException
     */
    public function setPage(int $index, HologramPage $page): void {
        if ($index < 0 || $index >= count($this->pages)) {
            throw new OutOfBoundsException(sprintf(
                'Page index %d is out of bounds. Must be in [0, %d).',
                $index,
                count($this->pages),
            ));
        }

        $this->pages[$index] = $page;

        //If we are not spawned, there is nothing else to do
        if (!$this->spawned) {
            return;
        }

        //We are spawned, modify existing entity
        assert($this->entities !== null, 'We are spawned, $this->entities should be an array');
        $this->entities[$index]->setNameTag(self::getNameTagText($page));
    }

    /**
     * Remove the page at the specified index. Shifts any subsequent page to
     * the left. Players who were viewing the given page at the time of removal
     * will automatically switch to the previous page if $index is not zero, or
     * to the next page otherwise.
     * @param int $index
     * @throws OutOfBoundsException
     */
    public function removePage(int $index): void {
        if ($index < 0 || $index >= count($this->pages)) {
            throw new OutOfBoundsException(sprintf(
                'Page index %d is out of bounds. Must be in [0, %d).',
                $index,
                count($this->pages),
            ));
        }
        array_splice($this->pages, $index, 1);

        //If we are not spawned, there is nothing else to do
        if (!$this->spawned) {
            return;
        }

        //We are spawned, despawn and remove entity
        assert($this->entities !== null, 'We are spawned, $this->entities should be an array');
        $this->entities[$index]->flagForDespawn();
        array_splice($this->entities, $index, 1);

        if ($this->pages === []) {
            assert($this->entities === [], 'If there are zero pages there should be zero entities');
            $this->viewMap->clear();
            return;
        }

        $newViewing = max(0, $index - 1);
        foreach ($this->viewMap->getViewers() as $uuid => $viewing) {
            if ($viewing === $index) {
                $this->viewMap->set(Uuid::fromBytes($uuid), $newViewing);
            } elseif ($viewing > $index) {
                $this->viewMap->set(Uuid::fromBytes($uuid), $viewing - 1);
            }
        }
        foreach ($this->entities as $entity) {
            if ($entity->getPageIndex() > $index) {
                $entity->setPageIndex($entity->getPageIndex() - 1);
            }
        }
        $this->entities[$newViewing]->respawnToAll();
    }

    /**
     * Set the given pages in one go. All existing pages are deleted.
     * @param iterable<HologramPage> $pages
     */
    public function setPages(iterable $pages): void {
        $this->pages = array_values(is_array($pages) ? $pages : iterator_to_array($pages, false));

        //Adjust viewer map
        $c = count($this->pages);
        if ($c === 0) {
            $this->viewMap->clear();
        } else {
            foreach ($this->viewMap->getViewers() as $uuid => $viewing) {
                if ($viewing >= $c) {
                    $this->viewMap->set(Uuid::fromBytes($uuid), $c - 1);
                }
            }
        }

        //We are spawned, despawn old entities and spawn new ones
        if (!$this->spawned) {
            return;
        }
        assert($this->entities !== null, 'We are spawned, $this->entities should be an array');
        foreach ($this->entities as $entity) {
            $entity->flagForDespawn();
        }
        $world = $this->worldManager->getWorldByName($this->worldName);
        assert($world !== null, 'We are spawned, world should be loaded');
        $this->entities = $this->createAndSpawnEntities($world);
    }

    /**
     * @return list<HologramPage>
     */
    public function getPages(): array {
        return $this->pages;
    }

    /**
     * @internal
     * Do not use in plugins. Use Holograms::deleteHologram() instead.
     */
    public function delete(): void {
        $this->spawned = false;
        foreach ($this->entities ?? [] as $ent) {
            $ent->flagForDespawn();
        }
        $this->entities = null;
        if ($this->chunkListener !== null) {
            $world = $this->worldManager->getWorldByName($this->worldName);
            if ($world !== null) {
                $world->unregisterChunkListener(
                    $this->chunkListener,
                    $this->pos->getFloorX() >> 4,
                    $this->pos->getFloorZ() >> 4,
                );
            }
            $this->chunkListener = null;
        }
        $this->viewMap->clear();
    }

    /**
     * @internal
     * Do not use in plugins
     */
    public function onWorldLoad(World $world): void {
        if ($world->getFolderName() === $this->worldName) {
            assert(!$this->spawned, 'World was unloaded, we should not be spawned');
            $chunkListener = new HologramChunkListener($this->onChunkLoad(...), $this->onChunkUnload(...));
            $world->registerChunkListener($chunkListener, $this->pos->getFloorX() >> 4, $this->pos->getFloorZ() >> 4);
            $this->entities = [];
            $this->chunkListener = $chunkListener;
        }
    }

    /**
     * @internal
     * Do not use in plugins
     */
    public function onWorldUnload(World $world): void {
        if ($world->getFolderName() === $this->worldName) {
            $this->spawned = false;
            $this->entities = null;
            $this->chunkListener = null;
        }
    }

    /**
     * @internal
     * Do not use in plugins
     */
    public function onDamage(HologramEntity $entity, Player $damager): void {
        if (!in_array($entity, $this->entities ?? [], true)) {
            return;
        }
        $currentPage = $this->viewMap->get($damager->getUniqueId());
        if ($damager->isSneaking()) {
            //Prev
            $nextPage = ($currentPage - 1 + count($this->pages)) % count($this->pages);
        } else {
            //Next
            $nextPage = ($currentPage + 1) % count($this->pages);
        }
        if ($nextPage !== $currentPage) {
            $this->viewMap->set($damager->getUniqueId(), $nextPage);
            $this->entities[$currentPage]->despawnFrom($damager);
            $this->entities[$nextPage]->spawnTo($damager);
        }
    }

    private static function getNameTagText(HologramPage $page): string {
        if ($page->title !== '') {
            if ($page->text !== '') {
                return $page->title . TextFormat::EOL . $page->text;
            } else {
                return $page->title;
            }
        } else {
            return $page->text;
        }
    }

    /**
     * @param World $world
     * @return list<HologramEntity>
     */
    private function createAndSpawnEntities(World $world): array {
        $entities = [];
        foreach ($this->pages as $pageIndex => $page) {
            $ent = new HologramEntity(
                Location::fromObject($this->pos, $world),
                $pageIndex,
                $this->visibility,
                $this->usernames,
                $this->uuids,
                $this->viewMap,
            );
            $ent->setNameTag(self::getNameTagText($page));
            $ent->spawnToAll();
            $entities[] = $ent;
        }
        return $entities;
    }

    private function onChunkUnload(int $chunkX, int $chunkZ, Chunk $chunk): void {
        assert($this->spawned, 'Chunk was loaded, we should be spawned');
        $this->spawned = false;
        $this->entities = [];
    }

    private function onChunkLoad(int $chunkX, int $chunkZ, Chunk $chunk): void {
        assert(!$this->spawned, 'Chunk was not loaded, we should not be spawned');
        assert(
            $this->entities === [],
            'We are not spawned and chunk is loaded, $this->entities should be an empty array',
        );
        $world = $this->worldManager->getWorldByName($this->worldName);
        assert($world !== null, 'We are not spawned and chunk is loaded, $this->world should not be null');
        $this->spawned = true;
        $this->entities = $this->createAndSpawnEntities($world);
    }
}
