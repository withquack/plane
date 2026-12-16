<?php

// What a deployment tells livery, from its environment. Pelican reads this file as config('livery').
return [
    // Where a browser goes once logged out: the account provider's own log out, when people log in only through it, so
    // that logging out of the panel logs out there too. Without it, the panel's login page. The other way round, logging
    // out at the provider logs out here, is SingleLogout's, at /livery/logout/{provider}, and needs nothing set here.
    'logout_url' => env('LIVERY_LOGOUT_URL'),
];
