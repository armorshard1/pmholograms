<?php

declare(strict_types=1);

namespace armorshard\pmholograms;

use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use pocketmine\event\RegisteredListener;
use pocketmine\math\Vector3;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginManager;
use pocketmine\Server;
use ReflectionClass;

final class HologramsTest extends TestCase {
    public function testCannotBeUsedBeforeInit(): void {
        $this->expectException(LogicException::class);
        Holograms::createHologram([], new Vector3(0, 0, 0), "test", HologramVisibility::BlockList, []);
    }

    public function testDeleteThrowsOnUntrackedHologram(): void {
        $this->expectException(InvalidArgumentException::class);
        $listener = $this->createStub(RegisteredListener::class);

        $pluginManager = $this->createStub(PluginManager::class);
        $pluginManager->method("registerEvent")->willReturn($listener);

        $server = $this->createStub(Server::class);
        $server->method("getPluginManager")->willReturn($pluginManager);

        $pluginBase = $this->getStubBuilder(PluginBase::class)
           ->disableOriginalConstructor()
           ->getStub();
        new ReflectionClass(PluginBase::class)->getProperty("server")->setValue($pluginBase, $server);

        Holograms::init($pluginBase);
        $holo = new ReflectionClass(Hologram::class)->newInstanceWithoutConstructor();
        Holograms::deleteHologram($holo);
    }
}
