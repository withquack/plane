{{--
    Filament 5.11.4's user menu (vendor/filament/filament/resources/views/components/user-menu.blade.php), unchanged but
    for its width, the buttons that open it, who is logged in at its top, and the support PIN and the keys between its ways
    out and logging out, each marked "livery" below. LiveryProvider puts this ahead of Filament's own.
    When Filament moves to a new version, copy its file again and make the same change.
--}}
@props([
    'position' => null,
])

@php
    use Filament\Actions\Action;
    use Filament\Enums\UserMenuPosition;
    use Filament\Support\Facades\FilamentView;
    use Filament\Support\Icons\Heroicon;
    use Filament\Support\View\ComponentAttributeBag;
    use Filament\View\PanelsIconAlias;
    use Filament\View\PanelsRenderHook;
    use Illuminate\Support\Arr;

    $user = filament()->auth()->user();

    // livery: the name on the account they log in with, where the panel was told it.
    $userName = $user instanceof \App\Models\User ? \QuackHost\Livery\People::name($user) : filament()->getUserName($user);

    $items = $this->getUserMenuItems();

    $itemsBeforeAndAfterThemeSwitcher = collect($items)
        ->groupBy(fn (Action $item): bool => $item->getSort() < 0, preserveKeys: true)
        ->all();
    $itemsBeforeThemeSwitcher = $itemsBeforeAndAfterThemeSwitcher[true] ?? collect();
    $itemsAfterThemeSwitcher = $itemsBeforeAndAfterThemeSwitcher[false] ?? collect();

    $hasProfileHeader = $itemsBeforeThemeSwitcher->has('profile') &&
        blank(($item = Arr::first($itemsBeforeThemeSwitcher))->getUrl()) &&
        (! $item->hasAction());

    if ($itemsBeforeThemeSwitcher->has('profile')) {
        $itemsBeforeThemeSwitcher = $itemsBeforeThemeSwitcher->prepend($itemsBeforeThemeSwitcher->pull('profile'), 'profile');
    }

    $multiGroupAfterTheme = $this->hasMultipleUserMenuItemGroups();
    $afterThemeItemGroups = $multiGroupAfterTheme ? $this->getUserMenuItemGroupsAfterTheme() : [];

    $position ??= filament()->getUserMenuPosition();

    $isSidebarCollapsibleOnDesktop = filament()->isSidebarCollapsibleOnDesktop();
@endphp

{{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_BEFORE) }}

<x-filament::dropdown
    {{-- livery: 20rem wide, as the drawing's account menu. --}}
    width="xs"
    :placement="($position === UserMenuPosition::Topbar) ? 'bottom-end' : 'top-end'"
    :teleport="$position === UserMenuPosition::Topbar"
    :attributes="
        \Filament\Support\prepare_inherited_attributes($attributes)
            ->class(['fi-user-menu'])
    "
>
    <x-slot name="trigger">
        @if ($position === UserMenuPosition::Topbar)
            {{-- livery: the account button as quack.host's Log in button, with the person's name in place of "Log in"
                 and GooseQuack looking at them, drawn into the page so its bill can open. --}}
            <button type="button" class="fi-user-menu-trigger lv-account">
                <span class="lv-account-name">{{ $userName }}</span>
                {!! \QuackHost\Livery\LiveryAvatar::drawing($user) !!}
            </button>
        @else
            {{-- livery: the account at the foot of the list, as the person in the drawing's rail: GooseQuack looking at
                 them, then their name. Its bill opens while pointed at. --}}
            <button type="button" class="fi-user-menu-trigger lv-account">
                {!! \QuackHost\Livery\LiveryAvatar::drawing($user) !!}
                <span class="fi-user-menu-trigger-text">{{ $userName }}</span>
            </button>
        @endif
    </x-slot>

    {{-- livery: who is logged in. --}}
    <div class="lv-menu-who">
        {!! \QuackHost\Livery\LiveryAvatar::drawing($user) !!}
        <span>
            <span>{{ $userName }}</span>
            <span>{{ $user->email }}</span>
        </span>
    </div>

    @if ($hasProfileHeader)
        @php
            $item = $itemsBeforeThemeSwitcher['profile'];
            $itemColor = $item->getColor();
            $itemIcon = $item->getIcon();

            unset($itemsBeforeThemeSwitcher['profile']);
        @endphp

        {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_PROFILE_BEFORE) }}

        <x-filament::dropdown.header :color="$itemColor" :icon="$itemIcon">
            {{ $item->getLabel() }}
        </x-filament::dropdown.header>

        {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER) }}
    @endif

    @if ($itemsBeforeThemeSwitcher->isNotEmpty())
        <x-filament::dropdown.list>
            @foreach ($itemsBeforeThemeSwitcher as $key => $item)
                @if ($key === 'profile')
                    {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_PROFILE_BEFORE) }}

                    {{ $item }}

                    {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER) }}
                @else
                    {{ $item }}
                @endif
            @endforeach
        </x-filament::dropdown.list>
    @endif

    {{-- livery: the support PIN, shown in place, with when it ends and where it is for, so it is read out to support and
         typed nowhere else; then the header's keys. Not on the page of an address that is gone: a press is checked by the
         address it is made at, so none was shown there. --}}
    @if (method_exists($this, 'showSupportPin') && ! view()->shared('liveryGone'))
        <div class="lv-menu-pin">
            <button type="button" wire:click="showSupportPin" aria-expanded="{{ $this->supportPin ? 'true' : 'false' }}">
                <span class="lv-menu-item"><span><span class="lv-menu-name">Support PIN</span><span @class(['lv-menu-does', 'lv-wrong' => $this->supportPinSilent]) role="status">{{ $this->supportPinSilent ?: 'Shows support it is your account' }}</span></span><span class="lv-menu-show">{{ $this->supportPin ? 'Hide' : 'Show' }}</span></span>
            </button>
            <div aria-live="polite">
                @if ($this->supportPin)
                    <p class="lv-menu-digits">{{ substr($this->supportPin, 0, 3) }} {{ substr($this->supportPin, 3) }}</p>
                    <p>Read it to support on Discord or in a conversation in the Client Portal, and type it nowhere else. It ends {{ $this->supportPinEnds }}, once support has checked it or after three wrong tries.</p>
                @endif
            </div>
        </div>
    @endif
    <p class="lv-menu-keys">Keys: <kbd>0</kbd> your servers, @if (method_exists($this, 'keys') && $keys = $this->keys())<kbd>1</kbd> @if ($keys > 1)to <kbd>{{ $keys }}</kbd> @endif this server's {{ $this->keyed() }}, @endif<kbd>L</kbd> this menu</p>

    @if (filament()->hasDarkMode() && (! filament()->isDarkModeForced()) && filament()->hasThemeSwitcher())
        <x-filament::dropdown.list>
            <x-filament-panels::theme-switcher />
        </x-filament::dropdown.list>
    @endif

    @if ($multiGroupAfterTheme && $afterThemeItemGroups !== [])
        @foreach ($afterThemeItemGroups as $afterThemeGroup)
            <x-filament::dropdown.list>
                @foreach ($afterThemeGroup as $key => $item)
                    @if ($key === 'profile')
                        {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_PROFILE_BEFORE) }}

                        {{ $item }}

                        {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER) }}
                    @else
                        {{ $item }}
                    @endif
                @endforeach
            </x-filament::dropdown.list>
        @endforeach
    @elseif ($itemsAfterThemeSwitcher->isNotEmpty())
        <x-filament::dropdown.list>
            @foreach ($itemsAfterThemeSwitcher as $key => $item)
                @if ($key === 'profile')
                    {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_PROFILE_BEFORE) }}

                    {{ $item }}

                    {{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER) }}
                @else
                    {{ $item }}
                @endif
            @endforeach
        </x-filament::dropdown.list>
    @endif
</x-filament::dropdown>

{{ FilamentView::renderHook(PanelsRenderHook::USER_MENU_AFTER) }}
