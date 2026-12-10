<?php

declare(strict_types=1);

namespace armorshard\pmholograms;

use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use pocketmine\entity\Entity;
use Ramsey\Uuid\Uuid;
use ReflectionClass;
use ReflectionMethod;

use function in_array;

final class HologramEntityTest extends TestCase {
    private const string NAME = 'TestUser';
    /** Lowercased NAME */
    private const string STORED_NAME = 'testuser';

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

    /**
     * @return Generator<string, array{HologramVisibility, list<string>, bool}>
     */
    public static function visibilityMatrixProvider(): Generator {
        // visibility, lists the viewer is in, expected visible
        yield 'allowlist - in neither' => [HologramVisibility::AllowList, [], false];
        yield 'allowlist - in usernames' => [HologramVisibility::AllowList, ['usernames'], true];
        yield 'allowlist - in uuids' => [HologramVisibility::AllowList, ['uuids'], true];
        yield 'allowlist - in both' => [HologramVisibility::AllowList, ['usernames', 'uuids'], true];
        yield 'blocklist - in neither' => [HologramVisibility::BlockList, [], true];
        yield 'blocklist - in usernames' => [HologramVisibility::BlockList, ['usernames'], false];
        yield 'blocklist - in uuids' => [HologramVisibility::BlockList, ['uuids'], false];
        yield 'blocklist - in both' => [HologramVisibility::BlockList, ['usernames', 'uuids'], false];
    }

    #[DataProvider('visibilityMatrixProvider')]
    public function testVisibilityMatrix(HologramVisibility $visibility, array $lists, bool $expectedVisible): void {
        $uuid = Uuid::uuid4();
        $rc = new ReflectionClass(HologramEntity::class);
        $entity = $rc->newInstanceWithoutConstructor();
        $this->createdEntities[] = $entity;
        $rc->getProperty('visibility')->setValue($entity, $visibility);
        $rc->getProperty('usernames')->setValue(
            $entity,
            in_array('usernames', $lists, true) ? [self::STORED_NAME => true] : [],
        );
        $rc->getProperty('uuids')->setValue(
            $entity,
            in_array('uuids', $lists, true) ? [$uuid->getBytes() => true] : [],
        );

        $canView = new ReflectionMethod(HologramEntity::class, 'canView');
        $this->assertSame($expectedVisible, $canView->invoke($entity, self::NAME, $uuid->getBytes()));
    }
}
