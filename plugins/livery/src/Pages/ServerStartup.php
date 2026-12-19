<?php

namespace QuackHost\Livery\Pages;

use App\Enums\SubuserPermission;
use App\Facades\Activity;
use App\Filament\Components\Forms\Fields\StartupVariable;
use App\Filament\Server\Pages\Console;
use App\Filament\Server\Pages\Startup;
use App\Models\Server;
use App\Services\Servers\ReinstallServerService;
use Exception;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;

/**
 * Pelican's startup page, saying what each setting does when:
 * - a variable only the game's installer reads (a game's version, its build) says that a change to it takes effect when
 *   the server is reinstalled, and Reinstall stands at the page's head;
 * - a variable's rules, behind an orange picture on each, are left to the field to enforce.
 * LiveryProvider puts this in Pelican's page's place.
 */
class ServerStartup extends Startup
{
    public function form(Schema $schema): Schema
    {
        // The variables are fields of a repeater, made only as its items are, so they are changed as each is made.
        StartupVariable::configureUsing(fn (StartupVariable $variable) => $variable
            ->hintIcon(null)
            ->helperText(fn (StartupVariable $variable) => trim($variable->getVariableDesc() . ' ' . (self::installOnly($variable->getVariableEnv())
                ? 'The installer reads this: reinstall the server for a change to take effect.'
                : ''))));

        return parent::form($schema);
    }

    /**
     * Whether a variable is the installer's alone: its script names it, and nothing that runs as the server starts does,
     * neither the startup command nor the files Wings writes the egg's settings into (Bedrock's server.properties). One
     * that none of them names is read by the game or its image as it starts (Hytale's), so a restart is enough. An egg
     * with AUTO_UPDATE runs on an image that installs the game again at every start, from the installer's own variables.
     */
    public static function installOnly(?string $env): bool
    {
        /** @var Server $server */
        $server = Filament::getTenant();
        $egg = $server->egg;
        $named = fn (?string $text) => (bool) preg_match('/\b' . preg_quote($env, '/') . '\b/', (string) $text);

        return filled($env)
            && $named($egg->copy_script_install)
            && !$named($server->startup)
            && !$named($egg->inherit_config_files)
            && !$egg->variables->contains('env_variable', 'AUTO_UPDATE');
    }

    /** @return Action[] */
    protected function getHeaderActions(): array
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return [
            Action::make('reinstall')
                ->label('Reinstall')
                ->button()
                ->color('gray')
                ->outlined()
                ->authorize(fn () => user()?->can(SubuserPermission::SettingsReinstall, $server))
                ->requiresConfirmation()
                ->modalHeading('Reinstall ' . $server->name . '?')
                ->modalDescription("The server stops, and its game's installer runs again with the settings on this page. Your worlds and files stay.")
                ->modalSubmitActionLabel('Reinstall')
                ->action(function (ReinstallServerService $reinstall) use ($server) {
                    try {
                        $reinstall->handle($server);
                    } catch (Exception $exception) {
                        report($exception);

                        Notification::make()->title('The reinstall did not start')->body($exception->getMessage())->danger()->send();

                        return;
                    }

                    Activity::event('server:settings.reinstall')->log();

                    Notification::make()->title('Reinstalling')->success()->send();

                    $this->redirect(Console::getUrl());
                }),
        ];
    }
}
