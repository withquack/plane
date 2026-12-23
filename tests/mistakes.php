<?php
// Holds what finds a mistake in a file of YAML or JSON to what it should say, in both its forms: PHP's (src/Mistake.php) and
// the browser's (resources/js/mistakes.js). First each mistake it knows and what is none, as the readers Minecraft's
// software has take them (SnakeYAML 2.2 and Gson 2.15, asked of each on December 23, 2026); then thousands of slips made in
// two whole files, of which both must say the same, and nearly always the line that was changed. Needs node, and nothing of
// the panel. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/mistakes.php
foreach (['Mistake', 'Mistakes/Yaml', 'Mistakes/Json'] as $one) {
    require_once __DIR__ . "/../plugins/livery/src/$one.php";
}

use QuackHost\Livery\Mistake;

/** What the browser's says of each of some [path, text]. */
$browser = function (array $files): array {
    $script = 'file://' . (DIRECTORY_SEPARATOR === '\\' ? '/' : '') . str_replace('\\', '/', realpath(__DIR__ . '/../plugins/livery/resources/js/mistakes.js'));
    $node = proc_open(['node', '--input-type=module', '-e', 'import { mistakeIn } from ' . json_encode($script, JSON_UNESCAPED_SLASHES) . ';
        let asked = ""; for await (const part of process.stdin.setEncoding("utf8")) asked += part;
        process.stdout.write(JSON.stringify(JSON.parse(asked).map(([path, text]) => mistakeIn(path, text))));'], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
    fwrite($pipes[0], json_encode($files, JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $said = stream_get_contents($pipes[1]);
    proc_close($node);

    return json_decode($said, true, flags: JSON_THROW_ON_ERROR);
};
$words = fn (?array $said) => $said === null ? 'nothing' : "line $said[line] $said[why]";

/* Each mistake, by what is said of it: texts that have it, each with the line it is said on -------------------------------- */

$long = str_repeat('honk', 300);
$yaml = [
    'begins with a tab, where only spaces go' => [["a: b\n\tc: d", 2], ["a:\n  b: c\n  \td: e", 3], ["a: b\n\t# Honk\nc: d", 2], ["a: b\n\t\nc: d", 2], ["a: [\n\t1\n]", 2]],
    'has a tab after its colon, where only a space goes' => [["a: b\nc:\td", 2]],
    'has a tab after its dash, where only a space goes' => [["a:\n-\tb", 2]],
    'has a tab after its text, where only a space goes' => [["a: \"b\"\t", 1], ["a: [1]\t# Honk", 1]],
    'has a tab in its brackets, where only spaces go' => [["a: [1,\t2]", 1]],
    'begins with a space that only looks like one' => [["\u{A0}a: b", 1], ["a:\n\u{3000}\u{3000}b: c", 2], ["a: b\n\u{A0}\nc: d", 2]],
    'has a space after its colon that only looks like one' => [["a:\u{A0}b", 1], ["'a':\u{202F}b", 1]],
    'has a space after its dash that only looks like one' => [["-\u{A0}a", 1]],
    'has a space at its end that only looks like one' => [["a: 'b'\u{A0}", 1]],
    "has a character in it that can't be seen, and can't be read" => [["a: b\nc: \x07", 2], ["# \x1b[0m\na: b", 1]],
    'has a text that begins with @ and has no quotes around it' => [['a: @everyone', 1], ["a:\n- @goose", 2], ['a: [@goose]', 1]],
    'has a text that begins with % and has no quotes around it' => [['a: %player% honks', 1]],
    'has a text that begins with & and has no quotes around it' => [['a: &6&lHonk', 1]],
    'has a text that begins with * and has no quotes around it' => [['a: *honk*', 1], ['a: *nobody', 1]],
    'has a text that begins with ! and has no quotes around it' => [['a: !important', 1]],
    'has a text that begins with ` and has no quotes around it' => [['a: `honk`', 1]],
    'has a text that begins with | and has no quotes around it' => [['a: | honk', 1]],
    'has a text that begins with - and has no quotes around it' => [['a: - honk', 1]],
    'has a text that begins with { and has no quotes around it' => [['a: {player} honks', 1]],
    'has a text that begins with [ and has no quotes around it' => [['a: [Pond] honks', 1]],
    'has a name that begins with % and has no quotes around it' => [["a: 1\n%player%: x", 2]],
    'has a colon in a text with no quotes around it' => [['a: Pond: honk', 1], ['a: honk:', 1], ['a: {b: c: d}', 1]],
    'has a quote in the middle of its text, which ends it there' => [["a: 'Don't honk'", 1], ['a: "Honk" now', 1], ['a: "The "best" pond"', 1], ['a: ["b" c]', 1]],
    'opens a quote that has no end' => [["a: 'b\nc: 'd'", 1], ["a: b\nc: \"d\ne: f", 2], ["a: [\"b, c]\nd: \"e\"", 1]],
    'has a single \\ in its text, where it takes two' => [['a: "C:\\Honk"', 1], ["a: \"b\n  \\d\"", 2], ["a: \"C:\\\"\nb: \"c\"", 1]],
    'opens a bracket that has no end' => [["a: [b, c\nd: e", 1], ['a: [b}', 1], ["a: {\nb: 1\nc: 2", 1]],
    'has no comma at its end' => [["a: [\n  'b'\n  'c'\n]", 2], ["a: {\n  b: 1\n  c: 2\n}", 2]],
    'has a comma missing in its brackets' => [['a: ["b" "c"]', 1], ['a: {b: c d: e}', 1]],
    'has a comma with nothing before it' => [['a: [b,,c]', 1]],
    'has a ? in a text with no quotes around it' => [['a: [honk?, b]', 1]],
    'has a bracket in a text with no quotes around it' => [['a: [b [c], d]', 1]],
    "has brackets that the rest isn't in" => [["{}\na: b", 1]],
    'has curly quotes around a text, where only straight ones count' => [['a: “Pond: honk”', 1]],
    'has no colon after its name' => [["a: b\nc\nd: e", 2], ["'a': 1\n'b'\n'c': 2", 2]],
    'has no space after its colon' => [["a: 1\nb:2\nc: 3", 2], ['"a":b', 1]],
    'has no name before its colon' => [["a: 1\n: b", 2]],
    'has no dash before it' => [["a:\n  - b\n  c\n  - d", 3], ["a:\n  - b\n  'c'", 3], ["a:\n  - b: 1\n  - b: 2\n  b: 3\n  - b: 4", 4], ["a:\n   'b'\n  - 'c'\n  - 'd'", 2]],
    "has a dash before it that doesn't belong there" => [["a: 1\n- b: 2\nc: 3", 2], ["- a: 1\nb: 2", 1]],
    // Where the reader trips over another line than the one that is off, it is that one that is said.
    "doesn't line up with the lines around it" => [
        ["a:\n  b: 1\n   c: 2\n  d: 3", 3], ["a:\n  b: 1\n c: 2\n  d: 3", 3], ["a:\n   b: 1\n  c: 2\n  d: 3\n  e: 4", 2], ["a:\n  - b\n - c", 3], ["a: |\n  b\n c", 3],
        ["a: 1\nb:\n c: 2\n  d: 3", 3], ["a:\n - b: 1\n    c: 2\n    d: 3", 2], ["a:\n- b\n- c\n   d: 1\ne: 2", 4],
    ],
    'has --- on it, which begins another file' => [["a: 1\n---\nb: 2", 2]],
    'has ... on it, which ends the file' => [["a: 1\n...\nb: 2", 2]],
    'has more after its ---, which goes on a line of its own' => [['--- a: 1', 1]],
];
$json = [
    'has a comma with nothing after it' => [["{\"a\": 1,\n}", 1], ['[1, 2,]', 1], ["{\"a\": 1},\n", 1]],
    'has a comma with nothing before it' => [['[1,,2]', 1], ['{,"a": 1}', 1]],
    'has no comma at its end' => [["{\n  \"a\": 1\n  \"b\": 2\n}", 2], ["[\n  {\"a\": 1}\n  {\"b\": 2}\n]", 2], ["[\n  1\n  2\n]", 2]],
    'has a comma missing in its brackets' => [['{"a": 1 "b": 2}', 1], ['["a" "b"]', 1]],
    'has no colon after its name' => [["{\n  \"a\"\n  \"b\": 1\n}", 2], ['{"a" 1}', 1]],
    'has no value after its colon' => [["{\n  \"a\":\n  \"b\": 1\n}", 2], ['{"a": , "b": 1}', 1]],
    'has no name before its colon' => [['{: 1}', 1]],
    'has no name before its bracket' => [['{{"a": 1}}', 1]],
    'has a colon where a comma goes' => [["{\n  \"a\": \"b\":\n  \"c\": 1\n}", 2]],
    'has a name in a list, with no { before it' => [['["a": 1]', 1]],
    'has a name with no { before it' => [['"a": 1', 1]],
    'opens a bracket that has no end' => [["{\"a\": {\n  \"b\": 1\n", 1], ['{"a": [1, 2}', 1], ["{\n  \"a\": {\n    \"b\": 1\n  \"c\": 2\n}", 2]],
    "closes a bracket that isn't open" => [["{\"a\": 1}\n}", 2], ['{"a": 1]', 1]],
    'closes a bracket too early' => [["{\n  \"a\": 1\n},\n\"b\": 2\n}", 3]],
    'is outside the brackets' => [["{\"a\": 1}\n{\"b\": 2}", 2]],
    'opens a quote that has no end' => [["{\"a\": \"b,\n\"c\": \"d\"}", 1], ["{\"a: 1,\n\"b\": 2}", 1]],
    'has a quote with no other before it' => [['{"a": b", "c": 1}', 1], ['{a": 1}', 1]],
    'has a quote in the middle of its text, which ends it there' => [['{"a": "The "best" pond"}', 1]],
    'has a single \\ in its text, where it takes two' => [['{"a": "C:\\Honk"}', 1], ["{\"a\": \"C:\\\",\n\"b\": 1}", 1]],
    'has a text with no quotes around it' => [['{"a": honk honk}', 1], ['{"a": minecraft:goose}', 1]],
    'has a name with no quotes around it' => [['{honk honk: 1}', 1]],
    'has a \\ with no quotes around it' => [['{"a": \\}', 1]],
    'has a / with no quotes around it' => [['{"a": /spawn}', 1]],
    'has curly quotes around a text, where only straight ones count' => [['{"a": “honk honk”}', 1]],
    'has a space in it that only looks like one' => [["{\"a\":\u{A0}1}", 1]],
    'opens a comment that has no end' => [["{\"a\": 1 /* honk\n}", 1]],
];
$right = [
    'yml' => [
        '', "# Honk\n", "a:\n   b\n  - c\n  - d", "\u{FEFF}a: b\r\nc: d\r\n", "a: b\n   \nc: d", "a: b\t# Honk", "a: \"b\"\nc: 'it''s'\nd: it's", "a:\n- b\n- c\nd: e", "a:\n  - b: 1\n    c: 2\n  - - d\n    - e", '- a',
        "a: honk\n  honk\n\n  honk\nb: c", "a:\n  honk\nb: c", "a: |\n  b: c\n    'd\n\n  @e\nf: g", "a: >-\n  b\nc: |2\n    d\n   e",
        "a: \"honk\n  honk: \\\n  honk\"\nb: c", "a: [b, 'c', {d: e, \"f\": g}, ]\nh: {i: {j: []}}", "a: [\n  b,\n  c\n]\nd: e", "a: {\n\"b\": 1,\n\"c\": 2\n}", 'a: http://honk.example:25565/#pond', 'a: 12:30:00 #1',
        'a: &6Honk', "a: &all\n  b: 1\nc:\n  <<: *all\n  d: *all", "a: !!str 1\nb: ! c", "? a long name\n: b\n? \"$long\"\n: c", "%YAML 1.1\n---\na: b\n...\n", "a: 1\na: 2", '{a: b}', "\"a b\": 1\n'c:d': 2\ne:f: 3\n[g]: 4",
        "a: \"\\x41\\u00e9\\n\\\"\"", "a: '\\d'\nb: \\d", "a: 🦆\u{200B}", str_repeat('- ', 102) . '@', 'a: ' . str_repeat('[', 102) . '@',
    ],
    'json' => [
        '', '{}', "\u{FEFF}{\"a\": [1, 2.5, -3e4, true, false, null, \"b\"]}", "// Honk\n{\"a\": 1, // honk\n/* honk\nhonk */ \"b\": [2,],}", "# Honk\n{a: 'b', c: d}", '{"a": "\\u00e9\\n\\\\ \\/ \\"b\\" // no comment, }"}', "{\"a\": \"b\nc\"}",
        '{"a": minecraft}', '{"a" = 1; "b" => 2}', "{\"a\": 1\n,\"b\": 2}", "{\"a\": 1}\n// Honk\n", str_repeat('[', 257) . ':',
    ],
    'txt' => ["a: b\n\tc: d"],
    'properties' => ['motd="honk'],
];

$cases = [];
foreach (['yml' => $yaml, 'json' => $json] as $kind => $mistakes) {
    foreach ($mistakes as $why => $texts) {
        foreach ($texts as [$text, $line]) {
            $cases[] = ["honk.$kind", $text, "line $line $why"];
        }
    }
}
foreach ($right as $kind => $texts) {
    foreach ($texts as $text) {
        $cases[] = ["honk.$kind", $text, 'nothing'];
    }
}
$results = [];
$said = $browser(array_map(fn (array $case) => array_slice($case, 0, 2), $cases));
foreach ($cases as $at => [$path, $text, $should]) {
    $php = $words(Mistake::in($path, $text));
    $js = $words($said[$at]);
    $results[substr($path, 5) . ', ' . mb_strimwidth(json_encode($text, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 0, 90, '…') . ": $should"] = ($php === $should && $js === $should) ?: "PHP: $php; the browser: $js";
}

/* Slips in whole files -------------------------------------------------------------------------------------------------------- */

$config = <<<'YAML'
    # The pond's settings. Colors begin with &, so put quotes around them.
    config-version: 12
    language: en_US

    pond:
      name: 'Smol Pond'
      motd: "&aHonk! &7You're in"
      address: play.quackhost.example:25565
      open: 06:00-22:30
      # How deep it is, in blocks.
      depth: 12.5
      ducks:
        max: 40
        names: [Nibbles, 'Sir Honk', "Lady Quack"]
        spawn: {x: 12, y: 64, z: -30, world: world}
        ages:
          young: 3
          grown: 21
      weather:
        enabled: true
        rain: -1
        messages:
          start: It rains on the pond, and nobody minds
          end: "The rain is over.\nHonk."

    rules:
      - Be kind to the geese
      - 'No bread: it is bad for them'
      - id: quiet
        from: 22
        to: 6
        worlds:
          - world
          - world_nether
      - id: feeding
        from: 12
        to: 13
        worlds: []

    greeting: |
      Welcome to the pond, %player%!
        It is @pond.
      Honk: once.
    farewell: >-
      Come back
      soon

    rewards:
    - honk
    - feather
    database:
      type: sqlite
      # password: honk
      pool:
        size: 4
        timeout: 5000
      tables: {ducks: pond_ducks,
        geese: pond_geese}
    debug: false
    YAML;
$list = <<<'JSON'
    {
      "format": 3,
      "pond": {
        "name": "Smol Pond",
        "motd": "§aHonk! §7You're \"in\"",
        "depth": 12.5,
        "open": true,
        "owner": null
      },
      "ducks": [
        {
          "id": 1,
          "name": "Nibbles",
          "at": [12, 64, -30]
        },
        {
          "id": 2,
          "name": "Sir Honk",
          "path": "ducks\\sir\\honk.nbt",
          "at": [
            1,
            2,
            3
          ]
        }
      ],
      "rules": {
        "quiet": { "from": 22, "to": 6 },
        "feeding": { "from": 12, "to": 13, "worlds": [] }
      },
      "debug": false
    }
    JSON;

/** One slip in a file, of a kind hands make: what it is now, and the line it was made on. */
$slip = function (string $text, string $signs, array $put): array {
    $lines = explode("\n", $text);
    do {
        $at = mt_rand(0, count($lines) - 1);
        $line = $lines[$at];
        $held = array_filter(str_split($line), fn (string $one) => str_contains($signs, $one));
        $now = match (mt_rand(0, 9)) {
            0, 1 => $held === [] ? $line : substr_replace($line, '', array_rand($held), 1),
            2, 3 => substr_replace($line, $put[array_rand($put)], mt_rand(0, strlen($line)), 0),
            4 => preg_replace_callback('/(: |- )(?=\S)/', fn (array $match) => $match[0] . $put[array_rand($put)], $line, 1),
            5 => str_repeat(' ', mt_rand(1, 4)) . $line,
            6 => preg_replace('/^ {1,' . mt_rand(1, 4) . '}/', '', $line),
            7 => preg_replace('/^(?: {2}|)/', "\t", $line),
            8 => preg_replace('/([:,]) /', '$1', $line, 1),
            9 => preg_replace('/(["\'])(.*)\1/', '$2', $line),
        };
    } while ($now === $line || !mb_check_encoding($now, 'UTF-8') || preg_match('/^\s*#/', $line));
    $lines[$at] = $now;

    return [implode("\n", $lines), $at + 1];
};

mt_srand(3);
foreach ([
    'yml' => [$config, '"\':-[]{},', ['"', "'", ':', ': ', '[', ']', '{', '}', '%', '@', '*', '&', '!', "\t", ',', '- ', '|', '`'], 95],
    // Where a bracket is missing, only the other of its pair can be told.
    'json' => [$list, '"[]{},:\\', ['"', ',', ':', '[', ']', '{', '}', 'a', '\\', "'"], 80],
] as $kind => [$text, $signs, $put, $most]) {
    $text = str_replace("\r\n", "\n", $text); // as git may check this file out
    $slips = array_map(fn () => $slip($text, $signs, $put), range(1, 2000));
    $files = array_map(fn (array $one) => ["pond.$kind", $one[0]], $slips);
    $php = array_map(fn (array $file) => Mistake::in(...$file), $files);
    $js = $browser($files);
    $apart = array_filter(array_keys($files), fn (int $at) => $words($php[$at]) !== $words($js[$at]));
    $ends = array_filter(array_keys($files), fn (int $at) => $words(Mistake::in("pond.$kind", str_replace("\n", "\r\n", $files[$at][1]))) !== $words($php[$at]));
    $results["$kind: and with lines that end as Windows ends them, too"] = $ends === [] ?: count($ends) . ' apart, as ' . json_encode($files[array_first($ends)][1]) . ': ' . $words($php[array_first($ends)]) . '; with them: ' . $words(Mistake::in("pond.$kind", str_replace("\n", "\r\n", $files[array_first($ends)][1])));
    $found = array_filter(array_keys($files), fn (int $at) => $php[$at] !== null);
    $onIt = array_filter($found, fn (int $at) => $php[$at]['line'] === $slips[$at][1]);
    $results["$kind: the whole file is right"] = Mistake::in("pond.$kind", $text) === null ?: $words(Mistake::in("pond.$kind", $text));
    $results["$kind: of 2,000 slips both say the same"] = $apart === [] ?: count($apart) . ' apart, as ' . json_encode($files[array_first($apart)][1]) . ', PHP: ' . $words($php[array_first($apart)]) . '; the browser: ' . $words($js[array_first($apart)]);
    $results["$kind: and of those that are mistakes, $most % or more on the line it was made on"] = count($found) > 900 && count($onIt) >= $most / 100 * count($found) ?: count($onIt) . ' of ' . count($found);
}

foreach ($results as $name => $result) {
    echo $result === true ? "ok   $name\n" : "FAIL $name: $result\n";
}
$passed = count(array_filter($results, fn ($result) => $result === true));
echo "$passed of " . count($results) . " passed\n";
exit($passed === count($results) ? 0 : 1);
