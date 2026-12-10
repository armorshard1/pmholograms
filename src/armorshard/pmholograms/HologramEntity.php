<?php

declare(strict_types=1);

namespace armorshard\pmholograms;

use pocketmine\block\VanillaBlocks;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\Location;
use pocketmine\entity\NeverSavedWithChunkEntity;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\types\entity\EntityIds;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataCollection;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\player\Player;

use function strtolower;

/**
 * @internal
 */
final class HologramEntity extends Entity implements NeverSavedWithChunkEntity {
    /**
     * @param array<string, mixed> $usernames
     * @param array<string, mixed> $uuids
     */
    public function __construct(
        Location $location,
        private int $page,
        private HologramVisibility $visibility,
        private array $usernames,
        private array $uuids,
        private readonly PageViewerMap $viewMap,
    ) {
        parent::__construct($location);
    }

    protected function initEntity(CompoundTag $nbt): void {
        parent::initEntity($nbt);
        $this->setHasGravity(false);
        $this->setCanClimb(false);
        $this->setCanSaveWithChunk(false);
        $this->setNoClientPredictions(true);
        $this->setNameTagVisible(true);
        $this->setNameTagAlwaysVisible(true);
    }

    public function getPageIndex(): int {
        return $this->page;
    }

    public function setPageIndex(int $i): void {
        $this->page = $i;
    }

    public function spawnTo(Player $player): void {
        $uuid = $player->getUniqueId();
        if ($this->viewMap->get($uuid) === $this->page && $this->canView($player->getName(), $uuid->getBytes())) {
            parent::spawnTo($player);
        }
    }

    private function canView(string $name, string $rawUuid): bool {
        $name = strtolower($name);
        return match ($this->visibility) {
            HologramVisibility::BlockList => !isset($this->usernames[$name]) && !isset($this->uuids[$rawUuid]),
            HologramVisibility::AllowList => isset($this->usernames[$name]) || isset($this->uuids[$rawUuid]),
        };
    }

    protected function getInitialSizeInfo(): EntitySizeInfo {
        return new EntitySizeInfo(0.5, 0.5);
    }

    protected function getInitialDragMultiplier(): float {
        return 0.0;
    }

    protected function getInitialGravity(): float {
        return 0.0;
    }

    public static function getNetworkTypeId(): string {
        return EntityIds::FALLING_BLOCK;
    }

    public function isFireProof(): bool {
        return true;
    }

    public function canBeMovedByCurrents(): bool {
        return false;
    }

    protected function syncNetworkData(EntityMetadataCollection $properties): void {
        parent::syncNetworkData($properties);

        $properties->setInt(
            EntityMetadataProperties::VARIANT,
            TypeConverter::getInstance()
                ->getBlockTranslator()
                ->internalIdToNetworkId(VanillaBlocks::AIR()->getStateId()),
        );
    }

    public function attack(EntityDamageEvent $source): void {
        $source->call();
        if ($source->isCancelled()) {
            return;
        }

        $this->setLastDamageCause($source);
    }
}
