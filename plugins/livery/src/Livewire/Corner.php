<?php

namespace QuackHost\Livery\Livewire;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Livewire\Concerns\HasUserMenu;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The admin side's top right corner, and an error page's: Fly home, then the account, where quack.host has its Log in
 * button. On the admin side the goose and the name head the list down the left, so of Filament's bar along the top this
 * is all it keeps; everywhere else the navbar (Navbar) has both. A component of its own, as Filament's bar is, because
 * the account menu's items are read from the component that draws it.
 */
class Corner extends Component implements HasActions, HasSchemas
{
    use HasUserMenu;
    use InteractsWithActions;
    use InteractsWithSchemas;
    use ShowsSupportPin;

    /** Saving the account dispatches this, so a new name shows here at once. */
    #[On('refresh-topbar')]
    public function refresh(): void {}

    public function render(): View
    {
        return view('livery::corner');
    }
}
