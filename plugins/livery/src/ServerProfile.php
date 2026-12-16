<?php

namespace QuackHost\Livery;

use App\Filament\Pages\Auth\EditProfile;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;

/**
 * The profile at /server/profile. Pelican gives every panel a profile page drawn in the panel's own layout, the
 * server's panel too, whose list down the left can't be drawn without a server, so the page was a 500. Nothing links to
 * it: every way to the profile leads to the app's, at /profile. Here it leads there as well, with what was asked of it.
 */
final class ServerProfile
{
    public static function boot(): void
    {
        Event::listen(RouteMatched::class, function (RouteMatched $event) {
            if ($event->route->getName() === 'filament.server.auth.profile') {
                throw new HttpResponseException(redirect(EditProfile::getUrl($event->request->query(), panel: 'app')));
            }
        });
    }
}
