<?php

namespace QuackHost\Livery\Pages;

use App\Filament\Pages\Auth\Login as PelicanLogin;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\NotificationMailbox;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Support\Htmlable;
use QuackHost\Livery\ProviderAccount;

/**
 * Pelican's login page in QuackHost's words and order. It is "Log in", as the account menu on quack.host says it. Both
 * fields are needed, so neither is marked. The main action comes straight under the fields, a passkey, which Pelican
 * offers over HTTPS, is the second action under it, and the way to a new password is a link under both, not squeezed
 * onto the password's label.
 *
 * Where password login is off and one account provider is the only way in (QuackHost's account, at login.quack.host),
 * the page sends the browser straight to it, which sends it back logged in: nobody is asked which way to log in, or has
 * to know there is more than one site. The page stays only when the provider came back with a problem, which it shows
 * over one button to try again.
 */
class Login extends PelicanLogin
{
    public function mount(): void
    {
        parent::mount();

        $provider = ProviderAccount::onlyWayIn();
        $problem = app(NotificationMailbox::class)->hasPublishedNotifications();
        if ($provider && !$problem && !Filament::auth()->check()) {
            $this->redirect(route('auth.oauth.redirect', ['driver' => $provider]));
        }
    }

    public function getTitle(): string|Htmlable
    {
        return 'Log in';
    }

    public function getHeading(): string|Htmlable|null
    {
        return filled($this->userUndertakingMultiFactorAuthentication) ? parent::getHeading() : 'Log in';
    }

    /**
     * The field says it is a username, so a password manager fills it and the browser offers saved logins, not every
     * line ever typed into a text box: Pelican marks it "on", which Firefox answers with its whole form history.
     */
    protected function getLoginFormComponent(): Component
    {
        return parent::getLoginFormComponent()->label('Username or email')->markAsRequired(false)->autocomplete('username');
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->markAsRequired(false)->hint(null);
    }

    protected function getPasskeyFormComponent(): Component
    {
        return Actions::make([])->hidden();
    }

    /** With one way in, its button is the page's one action, and says what it does, not the provider's name. */
    protected function getOAuthFormComponent(): Component
    {
        $provider = ProviderAccount::onlyWayIn();

        if (!$provider) {
            return parent::getOAuthFormComponent();
        }

        return Actions::make([
            Action::make("oauth_$provider")->label('Log in')->url(route('auth.oauth.redirect', ['driver' => $provider], false)),
        ])->fullWidth();
    }

    protected function getAuthenticateFormAction(): Action
    {
        return parent::getAuthenticateFormAction()->label('Log in');
    }

    /** Without password login there is no password here to log in with or forget, and a passkey is the provider's. */
    protected function getFormActions(): array
    {
        if (config('auth.disable_password_login', false)) {
            return [];
        }

        return [
            ...parent::getFormActions(),
            Action::make('passkey')
                ->label('Log in with a passkey')
                ->color('gray')
                ->outlined()
                ->alpineClickHandler('window.authenticateWithPasskey()')
                ->extraAttributes(['type' => 'button'])
                ->hidden(fn () => !$this->request->isSecure()),
            Action::make('request_password_reset')
                ->label('Forgot your password?')
                ->link()
                ->url(fn () => filament()->getRequestPasswordResetUrl())
                ->visible(fn () => filament()->hasPasswordReset()),
        ];
    }
}
