<?php

namespace QuackHost\Livery;

use App\Facades\Activity;
use App\Http\Controllers\Api\Client\Servers\CommandController;
use App\Http\Requests\Api\Client\Servers\SendCommandRequest;
use App\Models\Server;
use Illuminate\Http\Client\Response as Answer;
use Illuminate\Http\Response;

/**
 * The API's request to send a command, in the place of Pelican's own, which takes whatever the server's machine answers for a
 * command that was sent, also that the server isn't running. What the machine says is said here (MachineRefused), and only
 * what was sent is in Activity.
 */
final class KeyCommand extends CommandController
{
    public function index(SendCommandRequest $request, Server $server): Response
    {
        $command = $request->input('command');
        (new Answer($server->send($command)))->throw();
        Activity::event('server:console.command')->property('command', $command)->log();

        return $this->returnNoContent();
    }
}
