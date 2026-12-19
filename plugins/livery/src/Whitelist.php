<?php

namespace QuackHost\Livery;

use App\Enums\SubuserPermission;
use App\Extensions\Features\FeatureSchemaInterface;
use App\Models\Server;
use App\Models\User;
use Filament\Actions\Action;

/**
 * A player turned away by a Minecraft server's whitelist, offered in at the console. Minecraft turns the whitelist on
 * for every new server (26.3's own default), so a new server's owner is turned away on their first join, and Pelican
 * said nothing of why. Now, while the console is open, the line that says so asks whether to let that player in by
 * name or to turn the whitelist off, which is what the owner would otherwise type there.
 *
 * Wings watches the console for the line and tells the page, which reads the player's name from it and offers them in over
 * the log's foot (resources/js/console.js, makeOffer). Features registers it, for every egg that asks for Minecraft's EULA.
 */
class Whitelist implements FeatureSchemaInterface
{
    /**
     * Paper's words, then Minecraft's own. Only the "lost connection" line of the two a refusal prints, so it is asked
     * once.
     *
     * @return string[]
     */
    public function getListeners(): array
    {
        return [
            'lost connection: you are not whitelisted on this server',
            'lost connection: you are not white-listed on this server',
        ];
    }

    public function getId(): string
    {
        return 'whitelist';
    }

    /** Who may type in the console, as letting a player in is a command typed there. */
    public function authorize(User $user, Server $server): bool
    {
        return $user->can(SubuserPermission::ControlConsole, $server);
    }

    /** Pelican asks each feature for a window to open. This one has none: the console offers the player in itself. */
    public function getAction(): Action
    {
        return Action::make($this->getId())->hidden();
    }
}
