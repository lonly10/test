<?php

declare(strict_types=1);

namespace FlyPlugin;

use pocketmine\plugin\PluginBase;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat as TF;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\math\Vector3;

class Main extends PluginBase implements Listener {

    /** @var array<string, bool> */
    private array $flyingPlayers = [];

    public function onEnable(): void {
        $this->getLogger()->info("FlyPlugin ha sido activado correctamente.");
        $this->saveDefaultConfig();
        
        // Registrar eventos
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
    }

    public function onDisable(): void {
        // Desactivar el vuelo para todos los jugadores al desactivar el plugin
        foreach ($this->flyingPlayers as $playerName => $wasFlying) {
            $player = $this->getServer()->getPlayerExact($playerName);
            if ($player !== null && $player->isOnline()) {
                $player->setFlying(false);
            }
        }
        $this->flyingPlayers = [];
        $this->getLogger()->info("FlyPlugin ha sido desactivado.");
    }

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args): bool {
        if (strtolower($command->getName()) === "fly") {
            return $this->handleFlyCommand($sender, $args);
        }
        return false;
    }

    private function handleFlyCommand(CommandSender $sender, array $args): bool {
        // Si no hay argumentos, el jugador se aplica el vuelo a sí mismo
        if (empty($args)) {
            if (!$sender instanceof Player) {
                $sender->sendMessage(TF::RED . "Este comando solo puede ser usado por jugadores.");
                return true;
            }

            $this->toggleFly($sender, $sender);
            return true;
        }

        // Si hay argumentos, verificar permisos de administrador
        if (!$sender->hasPermission("flyplugin.command.fly.others")) {
            $sender->sendMessage(TF::RED . "No tienes permiso para usar el vuelo en otros jugadores.");
            return true;
        }

        $targetName = array_shift($args);
        $target = $this->getServer()->getPlayerExact($targetName);

        if ($target === null) {
            $sender->sendMessage(TF::RED . "Jugador no encontrado: " . $targetName);
            return true;
        }

        $this->toggleFly($sender, $target);
        return true;
    }

    private function toggleFly(CommandSender $issuer, Player $target): void {
        $playerName = $target->getName();

        // Alternar estado de vuelo
        $isFlying = $target->isFlying();
        $newState = !$isFlying;

        $target->setFlying($newState);

        // Configurar velocidad de vuelo si está configurada
        if ($this->getConfig()->exists("fly-speed")) {
            $flySpeed = (float) $this->getConfig()->get("fly-speed", 0.1);
            $target->setMovementSpeed($flySpeed);
        }

        // Guardar estado si está volando para restaurarlo al desactivar
        if ($newState) {
            $this->flyingPlayers[$playerName] = true;
        } else {
            unset($this->flyingPlayers[$playerName]);
        }

        // Reproducir sonido si está habilitado
        if ($this->getConfig()->get("sound-effect", true)) {
            $sound = $newState ? \pocketmine\network\mcpe\protocol\types\Sound::RANDOM_ORB : \pocketmine\network\mcpe\protocol\types\Sound::RANDOM_POP;
            // Nota: En PocketMine 5, la API de sonidos puede variar
        }

        // Mensajes
        if ($this->getConfig()->get("enable-message", true)) {
            $status = $newState ? TF::GREEN . "activado" : TF::RED . "desactivado";
            
            if ($issuer === $target) {
                $target->sendMessage(TF::YELLOW . "Tu modo de vuelo ha sido " . $status . ".");
            } else {
                $issuer->sendMessage(TF::YELLOW . "El vuelo de " . $target->getName() . " ha sido " . $status . ".");
                $target->sendMessage(TF::YELLOW . "Tu modo de vuelo ha sido " . $status . " por " . $issuer->getName() . ".");
            }
        }
    }

    /**
     * @param PlayerMoveEvent $event
     * @priority NORMAL
     */
    public function onPlayerMove(PlayerMoveEvent $event): void {
        $player = $event->getPlayer();
        
        // Prevenir que el jugador caiga si está volando y la opción está habilitada
        if ($this->getConfig()->get("no-fall-damage-while-flying", true) && 
            $player->isFlying() && 
            isset($this->flyingPlayers[$player->getName()])) {
            
            $from = $event->getFrom();
            $to = $event->getTo();
            
            if ($to !== null && $to->getY() < $from->getY()) {
                // El jugador está descendiendo mientras vuela, asegurarse de que no reciba daño por caída
                // Esto se maneja mejor en el evento de daño
            }
        }
    }

    /**
     * @param EntityDamageEvent $event
     * @priority HIGH
     */
    public function onEntityDamage(EntityDamageEvent $event): void {
        if ($event->getEntity() instanceof Player) {
            $player = $event->getEntity();
            
            // Prevenir daño por caída si el jugador está volando
            if ($this->getConfig()->get("no-fall-damage-while-flying", true) &&
                $player->isFlying() &&
                isset($this->flyingPlayers[$player->getName()]) &&
                $event->getCause() === EntityDamageEvent::CAUSE_FALL) {
                
                $event->cancel();
            }
        }
    }
}
