<?php
// Holds the order in which Files' page puts rows into a folder's list (resources/js/order.js) to the one that list comes in
// (ServerFiles::listing, by PHP's strnatcasecmp): a file on its way up has its row from the start, and it would jump as the
// folder is read with it if the two weren't the same. Thousands of names made of what is in file names, each beside some
// others, and whole folders. Needs node, and nothing of the panel. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/order.php

/** What a line of the page's script comes to, with what it is given as `given`. */
$browser = function (string $does, mixed $given): mixed {
    $script = 'file://' . (DIRECTORY_SEPARATOR === '\\' ? '/' : '') . str_replace('\\', '/', realpath(__DIR__ . '/../plugins/livery/resources/js/order.js'));
    $node = proc_open(['node', '--input-type=module', '-e', 'import { byName, partsOf, withThem } from ' . json_encode($script, JSON_UNESCAPED_SLASHES) . ';
        let asked = ""; for await (const part of process.stdin.setEncoding("utf8")) asked += part;
        const given = JSON.parse(asked); process.stdout.write(JSON.stringify(' . $does . '));'], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
    fwrite($pipes[0], json_encode($given, JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $said = stream_get_contents($pipes[1]);
    proc_close($node);

    return json_decode($said, true);
};

$results = [];
mt_srand(20261224);
$bits = ['a', 'B', 'c', 'Z', 'Ab', 'world', 'World_nether', 'world_the_end', '1', '2', '10', '01', '001', '1.21', '1.9', '26.4.1', '-', '_', '.', ' ', '  ', "\u{00A0}", '(1)', '[x]', 'æ', 'ø', 'Å', 'é', '~', '+', "'", '&', '0', '00',
    '100', '99', 'jar', '.jar', '.yml', '.JSON', 'log-', '2026-12-24', '#', '%', '@', '!', '日本', '🦆'];
$names = ['server.properties', 'ops.json', 'plugins', '.git', '.hidden', 'a1', 'a01', 'a 1', 'a1b', 'a10b', 'a2b', 'world 1 copy', 'world 1.zip'];
while (count($names) < 4000) {
    $names[] = implode('', array_map(fn () => $bits[mt_rand(0, count($bits) - 1)], range(0, mt_rand(0, 4))));
}
$names = array_values(array_unique($names));

$pairs = array_map(fn () => [$names[array_rand($names)], $names[array_rand($names)]], range(1, 60000));
$is = $browser('given.map(([a, b]) => Math.sign(byName(partsOf(a), partsOf(b))))', $pairs);
$other = array_filter($pairs, fn (array $pair, int $at) => ($is[$at] ?? null) !== (strnatcasecmp(...$pair) <=> 0), ARRAY_FILTER_USE_BOTH);
$results['any two names are in the order PHP has them in'] = $other === [] ?: count($other) . ' of ' . count($pairs) . ', such as ' . json_encode(array_slice($other, 0, 5), JSON_UNESCAPED_UNICODE);

// Whole folders, as a server has them, half of whose rows go in later.
$listed = function (array $rows): array {
    usort($rows, fn (array $a, array $b) => [$a['kind'] !== 'folder', 0] <=> [$b['kind'] !== 'folder', 0] ?: strnatcasecmp($a['name'], $b['name']));

    return $rows;
};
$usual = ['banned-ips.json', 'banned-players.json', 'bukkit.yml', 'commands.yml', 'config', 'eula.txt', 'help.yml', 'libraries', 'logs', 'ops.json', 'permissions.yml', 'plugins', 'server.jar', 'server.properties', 'spigot.yml', 'usercache.json',
    'versions', 'whitelist.json', 'world', 'world_nether', 'world_the_end', 'World 2', 'world 10', '2026-12-23-1.log.gz', '2026-12-23-2.log.gz', '2026-12-23-10.log.gz', '2026-12-24-1.log.gz', 'latest.log', '.paper-remapped', 'Geyser-Spigot.jar',
    'EssentialsX-2.21.1.jar', 'EssentialsX-2.9.0.jar', 'Übersicht.txt', 'schematic (1).schem', 'schematic (2).schem', 'schematic (10).schem', 'schematic.schem'];
$wrong = [];
for ($time = 0; $time < 200; $time++) {
    shuffle($usual);
    $rows = array_map(fn (string $name) => ['name' => $name, 'kind' => str_contains($name, '.') && $name !== '.paper-remapped' ? 'text' : 'folder'], array_slice($usual, 0, mt_rand(2, count($usual))));
    $some = mt_rand(0, count($rows));
    $folders[] = [$listed(array_slice($rows, $some)), array_slice($rows, 0, $some)];
    $should[] = array_column($listed($rows), 'name');
}
$is = $browser('given.map(([list, some]) => withThem(list, some).map(({ name }) => name))', $folders);
$wrong = array_filter($should, fn (array $one, int $at) => ($is[$at] ?? null) !== $one, ARRAY_FILTER_USE_BOTH);
$results['and a folder with some more put in is as it comes with them'] = $wrong === [] ?: json_encode([array_first($wrong), $is[array_key_first($wrong)] ?? null], JSON_UNESCAPED_UNICODE);
$results['a row that has another name now goes by the one it stands there by'] = ($said = $browser('withThem(given, [{ name: "a-new-name.yml", as: "motd.txt", kind: "text" }]).map(({ name }) => name)', [['name' => 'config', 'kind' => 'folder'], ['name' => 'eula.txt', 'kind' => 'text'], ['name' => 'ops.json', 'kind' => 'text']])) === ['config', 'eula.txt', 'a-new-name.yml', 'ops.json'] ?: json_encode($said);

foreach ($results as $name => $ok) {
    echo $ok === true ? 'ok   ' : 'FAIL ', $name, $ok === true ? '' : ": $ok", "\n";
}
exit(array_all($results, fn (mixed $ok) => $ok === true) ? 0 : 1);
