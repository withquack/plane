<?php

namespace QuackHost\Livery;

use App\Http\Controllers\Api\Client\Servers\FileUploadController;
use App\Http\Middleware\Activity\ServerSubject;
use App\Http\Middleware\Api\Client\Server\AuthenticateServerAccess;
use App\Http\Requests\Api\Client\Servers\Files\UploadFileRequest;
use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

/**
 * Addresses to send files to, many in one answer. A machine takes each address once, so every file needs its own, and Pelican
 * gives one at a time and answers somebody no more than 256 times a minute: of a folder of 3,000 files, as one has who moves
 * in from another host, most came back as not there. Files asks here instead (resources/js/uploads.js).
 *
 * It lets in whom Pelican's own does, however the server is. What a key can ask says nothing of it (Requests): it is Files'.
 */
final class Uploads extends FileUploadController
{
    /** The most in one answer. */
    public const MANY = 100;

    public static function boot(): void
    {
        Route::middleware(['api', 'client-api', 'throttle:api.client', ServerSubject::class, AuthenticateServerAccess::class])
            ->get('api/client/servers/{server:uuid}/files/uploads', [self::class, 'many'])
            ->name('api:client:server.files.uploads');
    }

    /** So many of them (count), each good for one file, for a quarter of an hour. */
    public function many(UploadFileRequest $request, Server $server): JsonResponse
    {
        $count = min(max((int) $request->query('count', 1), 1), self::MANY);

        return new JsonResponse(['urls' => array_map(fn () => $this->getUploadUrl($server, $request->user()), range(1, $count))]);
    }
}
