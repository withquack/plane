<?php

// What a deployment tells livery, from its environment, and the games it names. Pelican reads this file as
// config('livery').
return [
    // Where a browser goes once logged out: the account provider's own log out, when people log in only through it, so
    // that logging out of the panel logs out there too. Without it, the panel's login page. The other way round, logging
    // out at the provider logs out here, is SingleLogout's, at /livery/logout/{provider}, and needs nothing set here.
    'logout_url' => env('LIVERY_LOGOUT_URL'),

    // Where whoever logs in only through the account provider looks after their account there: the account menu leads to it, and
    // the panel's own page for it, which has no more to say then, gives way to API keys (Pages\Profile). Without it, the
    // account menu leads to the panel's page.
    'account_url' => env('LIVERY_ACCOUNT_URL'),

    // Where the account provider gives and checks the support PIN of whoever logs in through it, so a person has one PIN
    // in every account menu (ProviderPins). Without it, the panel keeps PINs of its own.
    'support_pin_url' => env('LIVERY_SUPPORT_PIN_URL'),

    // The Client Portal, where servers are ordered and their size is changed (Portal). And whether a server can be handed over
    // there to someone on its staff: without it, nothing here says that it can.
    'portal_url' => env('LIVERY_PORTAL_URL', 'https://client.quack.host'),
    'portal_hands_over' => (bool) env('LIVERY_PORTAL_HANDS_OVER', false),

    // Where it is told whether something of ours is down, which a server's console leads to while nothing answers it.
    'status_url' => env('LIVERY_STATUS_URL', 'https://status.quack.host'),

    // Which company a page and an email are from, as the last line of each: its name, number, register and place, as Norway
    // has one say them on its websites and in its letters (foretaksregisterloven § 7-2). Without it, neither has the line. On
    // a page the name leads to where its address, email and telephone number are.
    'company' => env('LIVERY_COMPANY'),
    'company_url' => env('LIVERY_COMPANY_URL', 'https://quack.host/terms-of-service/#1-who-we-are'),

    // The games, by the UUID of the egg a server runs: what its players call the game, the port it has unless told
    // otherwise, and how its address is said to a player (Game.php). "own": the address alone while the port is the
    // game's usual one, as the game finds it by itself. "apart": the port after the address, as the game asks for it in
    // a field of its own. "with": the port always in the address, as the game takes none without it. And how often it
    // saves its world by itself, in minutes, as it ships, which is the most play a forced stop can lose (Minecraft's 6000
    // ticks, Valheim's 1800 seconds); left out where the game gives no figure we are sure of. And, where the game's maker
    // wants whoever runs a server logged in before anyone can join it (Login.php), the page for that, up to the code the
    // server's log gives, the file the server keeps the login in, and how many days each start renews it for. And what of
    // its files, beside what its start command runs, is its own software, which it can't start without (starts). And the
    // folder it keeps its logs in, where it keeps any, for what its console had no connection for (logs). And what its
    // server is called, where the egg's own name for it is another (software). An egg not named here goes by its own name,
    // with its port in its address, and has files but no world we know of.
    'games' => [
        // Paper, Fabric, NeoForge and Forge. Paper puts its libraries there again at each start; Fabric's jar starts Minecraft's.
        '5da37ef6-58da-4169-90a6-e683e1721247' => ['name' => 'Minecraft: Java Edition', 'port' => 25565, 'says' => 'own', 'saves' => 5, 'logs' => 'logs'],
        '78b02ebb-fec8-49c5-943c-ca4aa117b693' => ['name' => 'Minecraft: Java Edition', 'port' => 25565, 'says' => 'own', 'saves' => 5, 'logs' => 'logs', 'starts' => ['minecraft-server.jar', 'libraries']],
        '28e62947-18cc-4f5e-8b49-8dac9476bda9' => ['name' => 'Minecraft: Java Edition', 'port' => 25565, 'says' => 'own', 'saves' => 5, 'logs' => 'logs', 'starts' => ['libraries']],
        '1a8f6e1b-03d6-4db0-b9ef-f989c7a0cfcd' => ['name' => 'Minecraft: Java Edition', 'port' => 25565, 'says' => 'own', 'saves' => 5, 'logs' => 'logs', 'starts' => ['libraries']],
        'a03036b8-8c1b-4c8a-80be-018baad3dcaf' => ['name' => 'Minecraft: Bedrock Edition', 'port' => 19132, 'says' => 'apart', 'software' => 'Bedrock Dedicated Server'],
        'e83700ed-d145-454a-add1-230e027c72ee' => ['name' => 'Terraria', 'port' => 7777, 'says' => 'own', 'software' => "Terraria's own server"],
        '6dfb0986-d542-47a4-aea6-c89255926d64' => ['name' => 'Hytale', 'port' => 5520, 'says' => 'with', 'software' => "Hytale's own server", 'login' => [
            'page' => 'https://oauth.accounts.hytale.com/oauth2/device/verify?user_code=', 'keeps' => '.hytale-auth.json', 'days' => 30,
        ]],
        'af693402-1618-49e0-8678-0818aae9b92e' => ['name' => 'Valheim', 'port' => 2456, 'says' => 'with', 'saves' => 30, 'starts' => ['valheim_server_Data'], 'software' => 'Valheim Dedicated Server'],
    ],
];
