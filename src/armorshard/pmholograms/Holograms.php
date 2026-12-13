<?php

declare(strict_types=1);

namespace armorshard\pmholograms;

use InvalidArgumentException;
use LogicException;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\EventPriority;
use pocketmine\event\world\WorldLoadEvent;
use pocketmine\event\world\WorldUnloadEvent;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use Ramsey\Uuid\UuidInterface;

use function get_debug_type;
use function is_string;
use function spl_object_id;
use function sprintf;
use function strtolower;

final class Holograms {
    /** @var array<int, Hologram> */
    private static array $holograms = [];
    private static ?PluginBase $plugin = null;

    /**
     * Initialize pmholograms.
     * @throws LogicException If pmholograms was already initialized.
     */
    public static function init(PluginBase $plugin): void {
        if (self::$plugin !== null) {
            throw new LogicException('pmholograms was already initialized');
        }
        self::$plugin = $plugin;
        $pm = $plugin->getServer()->getPluginManager();
        $pm->registerEvent(WorldLoadEvent::class, self::onWorldLoad(...), EventPriority::MONITOR, $plugin);
        $pm->registerEvent(WorldUnloadEvent::class, self::onWorldUnload(...), EventPriority::MONITOR, $plugin);
        $pm->registerEvent(EntityDamageEvent::class, self::onDamage(...), EventPriority::MONITOR, $plugin, true);
    }

    /**
     * Create and spawn a hologram.
     *
     * @param iterable<HologramPage> $pages
     * @param Vector3 $pos
     * @param string $worldName
     * @param HologramVisibility $visibility See {@see HologramVisibility}.
     * @param iterable<string|UuidInterface|Player> $playerList A list of usernames, {@see UuidInterface} or
     * {@see Player} objects. The list identifies all users to which the hologram will be shown (or not shown).
     * When a Player object is passed, its UUID is used automatically. A string is treated as a username.
     * Strings must be valid usernames as defined by PocketMine. See {@see Player::isValidUserName}.
     *
     * @return Hologram The new hologram object.
     *
     * @throws InvalidArgumentException if $playerList contains a value that is not a valid string,
     * {@see UuidInterface} or {@see Player}.
     */
    public static function createHologram(
        iterable $pages,
        Vector3 $pos,
        string $worldName,
        HologramVisibility $visibility,
        iterable $playerList,
    ): Hologram {
        $plugin = self::ensureInit();
        $usernames = [];
        $uuids = [];
        foreach ($playerList as $val) {
            match (true) {
                $val instanceof Player => $uuids[$val->getUniqueId()->getBytes()] = true,
                $val instanceof UuidInterface => $uuids[$val->getBytes()] = true,
                is_string($val) => Player::isValidUserName($val) //@phpstan-ignore-line function.alreadyNarrowedType
                    ? ($usernames[strtolower($val)] = true)
                    : throw new InvalidArgumentException(sprintf('Invalid username "%s" in $playerList', $val)),
                default => throw new InvalidArgumentException(sprintf(
                    'Invalid type "%s" for element of $playerList',
                    get_debug_type($val),
                )),
            };
        }
        $h = new Hologram(
            $pages,
            $plugin->getServer()->getWorldManager(),
            $pos,
            $worldName,
            $visibility,
            $usernames,
            $uuids,
        );
        self::$holograms[spl_object_id($h)] = $h;
        return $h;
    }

    /**
     * Destroy the given hologram.
     * @throws InvalidArgumentException When the given Hologram is not known to this class.
     * This usually means that it was created with new Hologram(), which is
     * unsupported. Use Holograms::createHologram() instead.
     * @throws LogicException If the pmholograms is not initialized.
     */
    public static function deleteHologram(Hologram $hologram): void {
        self::ensureInit();
        $id = spl_object_id($hologram);
        if (!isset(self::$holograms[$id])) {
            throw new InvalidArgumentException(sprintf('Untracked hologram with id %d', $id));
        }
        $hologram->delete();
        unset(self::$holograms[$id]);
    }

    private static function onWorldLoad(WorldLoadEvent $event): void {
        foreach (self::$holograms as $hologram) {
            $hologram->onWorldLoad($event->getWorld());
        }
    }

    private static function onWorldUnload(WorldUnloadEvent $event): void {
        foreach (self::$holograms as $hologram) {
            $hologram->onWorldUnload($event->getWorld());
        }
    }

    private static function onDamage(EntityDamageEvent $event): void {
        if (!$event instanceof EntityDamageByEntityEvent) {
            return;
        }
        $entity = $event->getEntity();
        if (!$entity instanceof HologramEntity) {
            return;
        }
        $damager = $event->getDamager();
        if (!$damager instanceof Player) {
            return;
        }
        foreach (self::$holograms as $hologram) {
            $hologram->onDamage($entity, $damager);
        }
    }

    private static function ensureInit(): PluginBase {
        if (self::$plugin === null) {
            throw new LogicException(
                'pmholograms has to be initialized with Holograms::init() before calling any other methods',
            );
        }
        return self::$plugin;
    }

    private function __construct() {
        throw new LogicException('Cannot construct Holograms class');
    }
}
