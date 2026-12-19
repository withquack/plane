<?php

namespace QuackHost\Livery\Livewire;

use Filament\Facades\Filament;
use Livewire\Attributes\Locked;
use QuackHost\Livery\Power;
use QuackHost\Livery\SupportPin;

/**
 * The account menu's support PIN (views/filament-panels/components/user-menu), for the parts that draw the menu: Show
 * makes one if the account has none in use and writes it there, with when it ends, and Hide takes it away again.
 */
trait ShowsSupportPin
{
    #[Locked]
    public ?string $supportPin = null;

    #[Locked]
    public string $supportPinEnds = '';

    public function showSupportPin(): void
    {
        if ($this->supportPin !== null) {
            $this->supportPin = null;

            return;
        }

        $pin = SupportPin::current(Filament::auth()->user());
        $this->supportPin = $pin->pin;
        $this->supportPinEnds = Power::when($pin->created_at->copy()->addDay(), 'today at ');
    }
}
