<?php

namespace QuackHost\Livery;

use App\Exceptions\Handler;
use App\Exceptions\Repository\FileExistsException;
use App\Exceptions\Repository\FileNotEditableException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * What the API says where a server's machine doesn't answer, or turns something down. Pelican says "An unexpected error was
 * encountered" to all of it, with a 500, so a program couldn't tell a file that isn't there from a machine that is away. The
 * screens have words of their own for each.
 */
final class MachineRefused
{
    public static function boot(ExceptionHandler $handler): void
    {
        // What somebody asked for and can't have is no fault of the panel's, for its log to keep.
        $handler->reportable(fn (Throwable $e) => (self::said($e, request())[0] ?? 500) < 500 ? false : null);

        $handler->renderable(function (Throwable $e, Request $request): ?JsonResponse {
            if (($said = self::said($e, $request)) === null) {
                return null;
            }
            [$status, $why] = $said;
            $answer = Handler::toArray($e);
            $answer['errors'][0] = ['status' => (string) $status, 'detail' => $why] + $answer['errors'][0];

            return new JsonResponse($answer, $status);
        });
    }

    /** @return ?array{0: int, 1: string} the answer's number, and why in words; nothing for what no machine said */
    private static function said(Throwable $e, Request $request): ?array
    {
        if (!$request->is('api/client/servers/*')) {
            return null;
        }
        if ($e instanceof RequestException) {
            $status = $e->response->status();
            $files = $request->is('*/files/*');

            return match (true) {
                $files && $status === 404 => [404, 'There is no such file or folder on the server.'],
                $files && $status === 403 => [403, 'QuackPlane keeps this file as the game needs it.'],
                $status === 502 => [502, 'The server isn\'t running, so it takes no command.'],
                in_array($status, [400, 409, 422], true) && is_string($its = $e->response->json('error')) => [$status, $its],
                default => [502, 'The server\'s machine couldn\'t do it. Ask again in a minute.'],
            };
        }

        return match (true) {
            $e instanceof ConnectionException => [504, 'The server\'s machine didn\'t answer. Ask again in a minute.'],
            $e instanceof FileNotFoundException => [404, 'There is no such file on the server.'],
            $e instanceof FileNotEditableException => [400, 'That is a folder, not a file.'],
            // Pelican takes every refusal to write for a name that is taken, and keeps nothing of what was said.
            $e instanceof FileExistsException => [400, 'It couldn\'t be written: something else has that name, the name is too long, or the server\'s storage is full.'],
            default => null,
        };
    }
}
