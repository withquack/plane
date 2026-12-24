<?php

namespace QuackHost\Livery;

use App\Models\Allocation;
use App\Models\Server;
use App\Services\Allocations\AssignmentService;
use Illuminate\Support\Facades\DB;

/**
 * A server's ports (Pelican's allocations), as QuackHost has them: another is opened by its number, chosen by the
 * server's owner, as a plugin's page says which it needs. Pelican's own button opens a random one from a range. They are
 * on Settings (Pages/ServerSettings), which keeps to the setting that allows it and to the server's limit of ports.
 */
final class Network
{
    public const LOWEST = 1024;

    public const HIGHEST = 65535;

    /** What Pelican has the port after the one players join by down as, where the game takes both (openBeside()). */
    public const BESIDE = 'Beside the port players join by';

    /** Why no more can be opened, or nothing. */
    public static function full(Server $server): ?string
    {
        return $server->allocations()->whereKeyNot(self::beside($server)?->id)->count() >= $server->allocation_limit
            ? "$server->allocation_limit ports are open, the most this server has. Close one to open another."
            : null;
    }

    /** What is wrong with a port asked for, or nothing: not one Wings itself listens on, nor another server's on this address. */
    public static function wrong(Server $server, string $typed): ?string
    {
        $rule = 'A port is a number from ' . self::LOWEST . ' to ' . self::HIGHEST;
        if ($typed === '') {
            return "Write the port's number, from " . self::LOWEST . ' to ' . self::HIGHEST . '.';
        }
        if (!ctype_digit($typed)) {
            return "$rule: “{$typed}” is not a number.";
        }

        $port = (int) $typed;
        if ($port < self::LOWEST) {
            return "$rule: $port is below it, among the ports kept for the system.";
        }
        if ($port > self::HIGHEST) {
            return "$rule: $port is above it.";
        }

        $node = $server->node;
        if (in_array($port, [$node->daemon_listen, $node->daemon_sftp, $node->daemon_connect], true)) {
            return "Port $port is the machine's own. Choose another.";
        }

        $taken = Allocation::withoutGlobalScopes()
            ->where('node_id', $server->node_id)
            ->where('ip', $server->allocation?->ip)
            ->where('port', $port)
            ->whereNotNull('server_id')
            ->value('server_id');

        return match ($taken) {
            null => null,
            $server->id => "$port is open already.",
            default => "Port $port is in use on this address. Choose another.",
        };
    }

    /**
     * The port after the one players join by, where the game takes that one too, and it is open for that. It comes and goes
     * with what the game takes it for, so it is none of the ports the server has to open, nor one to close.
     */
    public static function beside(Server $server): ?Allocation
    {
        $first = $server->allocation;

        return $first === null ? null : $server->allocations()->where('ip', $first->ip)->where('port', $first->port + 1)->where('notes', self::BESIDE)->first();
    }

    /** Opens it, or says why it can't be. One that is open already, for whatever that was, is that one from now on. */
    public static function openBeside(Server $server): ?string
    {
        $first = $server->allocation;
        if ($first === null) {
            return null;
        }
        $port = $first->port + 1;
        if ($server->allocations()->where('ip', $first->ip)->where('port', $port)->doesntExist() && self::wrong($server, (string) $port) !== null) {
            return "Port $port, which players need beside $first->port, isn't free on this address.";
        }
        self::open($server, $port, self::BESIDE);

        return null;
    }

    public static function closeBeside(Server $server): void
    {
        if ($its = self::beside($server)) {
            $server->releaseAllocations([$its->id], keepOne: true);
        }
    }

    /** Gives the server the port on its own address, making the port on the node first if it is not there yet. */
    public static function open(Server $server, int $port, ?string $notes): Allocation
    {
        return DB::transaction(function () use ($server, $port, $notes) {
            $primary = $server->allocation;
            $find = fn () => Allocation::withoutGlobalScopes()
                ->lockForUpdate()
                ->where('node_id', $server->node_id)
                ->where('ip', $primary->ip)
                ->where('port', $port)
                ->first();

            if (!$find()) {
                app(AssignmentService::class)->handle($server->node, [
                    'allocation_ip' => $primary->ip,
                    'allocation_alias' => $primary->ip_alias,
                    'allocation_ports' => [$port],
                ]);
            }

            // Made from a server's page, the port is already that server's: Filament gives what is made there to it.
            $allocation = $find();
            abort_if($allocation === null || !in_array($allocation->server_id, [null, $server->id], true), 409, "Port {$port} is in use on this address.");

            $allocation->update(['server_id' => $server->id, 'notes' => filled($notes) ? $notes : null]);

            return $allocation->refresh();
        });
    }
}
