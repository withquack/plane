<?php

namespace QuackHost\Livery;

use App\Data\Api\Client\AllocationData;
use App\Exceptions\DisplayException;
use App\Facades\Activity;
use App\Http\Controllers\Api\Client\Servers\NetworkAllocationController;
use App\Http\Requests\Api\Client\Servers\Network\DeleteAllocationRequest;
use App\Http\Requests\Api\Client\Servers\Network\NewAllocationRequest;
use App\Models\Allocation;
use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The API's requests about a server's ports, in the place of Pelican's own: as on Settings (Network), one is opened by its
 * number, with what it is for, and the one players join by stays open. Pelican takes any out of a range, which no panel of ours
 * has; and it lets go of that one too, which another's server can have from then on.
 */
final class KeyPorts extends NetworkAllocationController
{
    /** As long as what a port is for can be, in letters, as in its field on Settings. */
    private const LONGEST = 40;

    /** @return array<array-key, mixed> */
    public function store(NewAllocationRequest $request, Server $server): array
    {
        throw_unless(config('panel.client_features.allocations.enabled') && $server->allocation, new DisplayException('No port can be opened on this server.'));

        $typed = fn (string $name) => is_scalar($it = $request->input($name)) && !is_bool($it) ? trim((string) $it) : '';
        [$port, $notes] = [$typed('port'), $typed('notes')];
        $allocation = DB::transaction(function () use ($server, $port, $notes) {
            // One after the other, as several asked for at once would each find room for themselves.
            Server::query()->whereKey($server->id)->lockForUpdate()->value('id');
            throw_if(($full = Network::full($server)) !== null, fn () => new DisplayException($full));
            $wrong = array_filter([
                'port' => Network::wrong($server, $port),
                'notes' => mb_strlen($notes) > self::LONGEST ? 'What it is for can have up to ' . self::LONGEST . ' letters: this has ' . mb_strlen($notes) . '.' : null,
            ]);
            throw_if($wrong !== [], fn () => ValidationException::withMessages($wrong));

            return Network::open($server, (int) $port, $notes);
        });
        Activity::event('server:allocation.create')->subject($allocation)->property('allocation', $allocation->address)->log();

        return $this->response->item($allocation)->transformWith(AllocationData::class)->toArray();
    }

    public function delete(DeleteAllocationRequest $request, Server $server, Allocation $allocation): JsonResponse
    {
        throw_if($allocation->id === $server->allocation_id, new DisplayException("Players join by port $allocation->port, so it stays open."));

        return parent::delete($request, $server, $allocation);
    }
}
