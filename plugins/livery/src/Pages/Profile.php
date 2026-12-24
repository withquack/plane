<?php

namespace QuackHost\Livery\Pages;

use App\Enums\CustomizationKey;
use App\Extensions\OAuth\OAuthService;
use App\Filament\Pages\Auth\EditProfile;
use App\Http\Middleware\RequireTwoFactorAuthentication;
use Filament\Auth\MultiFactor\MultiFactorChallenge;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Exceptions\HttpResponseException;
use QuackHost\Livery\ProviderAccount;

/**
 * Pelican's profile page, its sections in the navbar while it is open (see LiveryTheme), as a server's screens are, and
 * the page shows the open one, each field's label over it. Its actions are where a form's actions are
 * found: Save, and Cancel beside it, in words under the form. Pelican puts three unlabelled pictures in the page's
 * corner instead: back, save, and deleting the account, which does not belong beside saving a name.
 *
 * Two of Pelican's sections are left out: SSH keys, for logging in to a server's files over SFTP with a key, and
 * Customization, the console's font and the panel's layout, which QuackPlane settles for everyone. API keys are a page of
 * their own (ApiKeys).
 *
 * Where everyone logs in through an account provider that has a page for all of this (ProviderAccount::page), nothing here is
 * the panel's any more, so this leads to the API keys. Whoever the panel itself asks for a second factor keeps it, as it is
 * nowhere else.
 */
class Profile extends EditProfile
{
    /**
     * The sections, by the name Filament gives each in the page's address (?tab=). Two-factor authentication and
     * passkeys are part of the account's own page: they are how the account is logged into.
     */
    public const SECTIONS = [
        'account' => 'Account',
        'oauth' => 'OAuth',
        'activity' => 'Activity',
    ];

    private const LEFT_OUT = ['profile.tabs.ssh_keys', 'profile.tabs.customization', 'profile.tabs.api_keys'];

    /** The section the page opened on, by its key in SECTIONS, kept for the requests the page makes after. */
    public string $section = 'account';

    /** "Account", where Pelican says "Profile": what the reader keeps here is their account. */
    public function getTitle(): string|Htmlable
    {
        return 'Account';
    }

    public function getHeading(): string|Htmlable
    {
        return 'Account';
    }

    public function mount(): void
    {
        $section = explode('::', (string) request()->query('tab', 'account'))[0];
        if ($section === 'api-keys' || !self::isNeeded()) {
            throw new HttpResponseException(redirect(ApiKeys::getUrl(panel: 'app')));
        }
        parent::mount();

        $this->section = $section;
    }

    /** Whether its reader still finds here what is nowhere else. */
    private static function isNeeded(): bool
    {
        return ProviderAccount::page() === null || RequireTwoFactorAuthentication::isRequiredFor(user()) || MultiFactorChallenge::make()->hasEnabledProviders(user());
    }

    /** Whether it says with which other accounts its reader logs in. Where one is the only way in, it is never let go of, nor is it another's. */
    public static function hasOtherAccounts(): bool
    {
        return count(app(OAuthService::class)->getEnabled()) > 0 && ProviderAccount::onlyWayIn() === null;
    }

    public function form(Schema $schema): Schema
    {
        return parent::form($schema)
            ->components([
                Tabs::make()
                    ->persistTabInQueryString()
                    ->tabs($this->getTabs())
                    ->extraAttributes(['class' => 'lv-sections']),
            ])
            ->inlineLabel(false);
    }

    /** @return Tab[] */
    protected function getDefaultTabs(): array
    {
        $leftOut = array_map(fn (string $key) => trans($key), [...self::LEFT_OUT, ...(self::hasOtherAccounts() ? [] : ['profile.tabs.oauth'])]);

        $tabs = array_values(array_filter(
            parent::getDefaultTabs(),
            fn (Tab $tab) => !in_array($tab->getLabel(), $leftOut, true),
        ));

        // Two-factor authentication and passkeys join the account's own page, each under a title of its own.
        $account = collect($tabs)->first(fn (Tab $tab) => $tab->getLabel() === trans('profile.tabs.account'));
        $twoFactor = collect($tabs)->first(fn (Tab $tab) => $tab->getLabel() === trans('profile.tabs.2fa'));
        $passkeys = collect($tabs)->first(fn (Tab $tab) => $tab->getLabel() === trans('profile.tabs.passkeys'));
        if ($account) {
            $parts = fn (?Tab $tab) => $tab && is_array($components = $tab->getDefaultChildComponents()) ? $components : [];
            $account->schema([
                ...$parts($account),
                Section::make('Two-factor authentication')
                    ->contained(false)
                    ->visible(fn () => Filament::hasMultiFactorAuthentication())
                    ->schema($parts($twoFactor)),
                ...array_map(fn ($component) => $component instanceof Section ? $component->contained(false)->hidden(fn () => !request()->isSecure() || !ProviderAccount::passkeys()) : $component, $parts($passkeys)),
            ]);
            $tabs = array_values(array_filter($tabs, fn (Tab $tab) => $tab !== $twoFactor && $tab !== $passkeys));
        }

        // Activity is a list to read, made of a form's repeater: saving the profile would save the list too, and delete
        // every entry not in it as the page was drawn, which the log refuses. So the list is never saved.
        // And times are written in the timezone the browser says it is in (LiveryProvider), so the account does not
        // ask for one.
        $walk = function (array $components) use (&$walk) {
            foreach ($components as $component) {
                if ($component instanceof Repeater && $component->getName() === 'activity') {
                    $component->saveRelationshipsUsing(null);
                }

                if ($component instanceof Select && $component->getName() === 'timezone') {
                    $component->hidden();
                }

                // No language to choose: QuackPlane is in English, livery's own words with it, so another language
                // would turn only Pelican's half of each page.
                if ($component instanceof Select && $component->getName() === 'language') {
                    $component->hidden();
                }

                // Who they are is in its fields as the page is drawn, not once its scripts have started. Filament writes
                // an attribute as it is given.
                if ($component instanceof TextInput && in_array($component->getName(), ['username', 'email'], true)) {
                    $component->extraInputAttributes(fn (TextInput $component) => ['value' => e($component->getState())], merge: true);
                }

                if (is_object($component) && method_exists($component, 'getDefaultChildComponents') && is_array($children = $component->getDefaultChildComponents())) {
                    $walk($children);
                }
            }
        };

        foreach ($tabs as $tab) {
            $components = $tab->getDefaultChildComponents();
            $walk(is_array($components) ? $components : []);
        }

        return $tabs;
    }

    /** With Customization left out, a save keeps what the person had. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach ([
            CustomizationKey::ConsoleFont, CustomizationKey::ConsoleFontSize, CustomizationKey::ConsoleRows,
            CustomizationKey::ConsoleGraphPeriod, CustomizationKey::DashboardLayout, CustomizationKey::TopNavigation,
            CustomizationKey::ButtonStyle,
        ] as $key) {
            $data[$key->value] ??= $this->getUser()->getCustomization($key);
        }

        return parent::mutateFormDataBeforeSave($data);
    }

    protected function getDefaultHeaderActions(): array
    {
        return [];
    }

    /**
     * Only the account has fields to save; the other sections act on their own, a key or a code at a time. Pelican's
     * button style setting makes actions bare icons; these keep their words.
     */
    protected function getFormActions(): array
    {
        if ($this->section !== 'account') {
            return [];
        }

        return [
            $this->getSaveFormAction()->label('Save')->keyBindings(['mod+s'])->button(),
            $this->getCancelFormAction()->label('Cancel')->button(),
        ];
    }

    /** The name in the header is drawn once and kept between pages, so it is drawn again after a save. */
    public function save(): void
    {
        parent::save();

        $this->dispatch('refresh-topbar');
    }
}
