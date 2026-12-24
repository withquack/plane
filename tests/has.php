<?php
// Holds the stylesheets to what livery.css says at its top: a rule that goes on after a :has() ends in a class, an id or an
// attribute. In Chrome one that ends in *, or in :first-child alone, has the whole page's styles worked out again at each
// change on it, and nothing looks wrong: it is only slow, and the more so the more is on the page. Livery's own, and those of
// every other plugin of the panel it is run in. What a change costs in a browser is measured by tarmac's
// tests/rig/restyled.cjs. And their scripts to what kept.js says: Safari before 16.4, as on an iPad with iPadOS 15, runs
// nothing of one with a pattern that looks back. Nor does it know a width asked for as a range, so to a script that asks so
// every window is a narrow one; in a stylesheet Vite writes it the older way. Needs nothing of the panel. From .local/panel,
// after ./local.sh:
//   ../php/php.exe ../../tests/has.php

/** Some text in its parts, at each of some signs that stands in no brackets. */
$parts = function (string $text, string $signs): array {
    [$parts, $deep] = [[''], 0];
    foreach (str_split($text) as $sign) {
        $deep += ['(' => 1, '[' => 1, ')' => -1, ']' => -1][$sign] ?? 0;
        $deep === 0 && str_contains($signs, $sign) ? $parts[] = '' : $parts[array_key_last($parts)] .= $sign;
    }

    return array_values(array_filter(array_map(trim(...), $parts), fn (string $part) => $part !== ''));
};
$joins = " \n\r\t>+~";

/** Every selector of a stylesheet, with what it is nested in written out. */
$selectors = function (string $css) use ($parts): array {
    preg_match_all('~"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[{};]|[^"\'{};]+~s', preg_replace('~/\*.*?\*/~s', '', $css), $found);
    [$all, $in, $words] = [[], [['']], ''];
    foreach ($found[0] as $piece) {
        if ($piece === '{') {
            $over = end($in);
            if (str_starts_with(trim($words), '@')) {
                // In @media and its like the rules go on as they were. In @keyframes or @font-face there are none.
                $in[] = preg_match('~^@(media|container|supports|layer)\b~', trim($words)) ? $over : [];
            } else {
                $own = array_map(fn (string $outer) => array_map(fn (string $one) => str_contains($one, '&') ? str_replace('&', $outer, $one) : ltrim("$outer $one"), $parts($words, ',')), $over);
                array_push($all, ...$in[] = array_merge(...$own));
            }
        } elseif ($piece === '}') {
            array_pop($in);
        }
        $words = in_array($piece, ['{', '}', ';'], true) ? '' : $words . $piece;
    }

    return $all;
};

/** Whether the end of a selector has a name of its own: a class, an id or an attribute, or each of the :is() it may be has one. */
$named = function (string $end) use (&$named, $parts, $joins): bool {
    // What it is not, what it holds and its place among others name nothing.
    $end = preg_replace('~:(?!is\b|where\b)[\w-]+(\((?:[^()]++|(?1))*\))~', '', $end);
    if (preg_match('~[.#\[]~', preg_replace('~(\((?:[^()]++|(?1))*\))~', '', $end))) {
        return true;
    }
    preg_match_all('~:(?:is|where)(\((?:[^()]++|(?1))*\))~', $end, $some);

    return array_any($some[1], fn (string $list) => array_all($parts(substr($list, 1, -1), ','), fn (string $one) => $named(array_last($parts($one, $joins)))));
};

/** Those of some selectors that go on after a :has(), and of them those that end in nothing with a name. */
$after = fn (array $selectors) => array_values(array_filter($selectors, fn (string $one) => str_contains(implode(' ', array_slice($parts($one, $joins), 0, -1)), ':has(')));
$wrong = fn (array $selectors) => array_values(array_unique(array_filter($after($selectors), fn (string $one) => !$named(array_last($parts($one, $joins))))));

$results = [];
foreach ([
    '.a:has(.b) > * {}' => ['.a:has(.b) > *'],
    '.a:has(.b) { color: red; & > :first-child { top: 0 } }' => ['.a:has(.b) > :first-child'],
    "@media (width < 42rem) {\n  .a:not(:has(.b)) {\n    & .c > div:has(.d) { top: 0 }\n    top: 0;\n  }\n}" => ['.a:not(:has(.b)) .c > div:has(.d)'],
    '.a:has(.b) .c, .a:has(.b) > span:not([hidden]) {}' => ['.a:has(.b) > span:not([hidden])'],
    '.a { .b:has(> i) + & svg, & .c {} }' => ['.b:has(> i) + .a svg'],
    '.a:has(.b) :is(.c, div) {}' => ['.a:has(.b) :is(.c, div)'],
    '.a:has(.b) {} .a > div:has(.b, .c > *) {} .a > * {} /* .a:has(.b) > * {} */' => [],
    '.a:has(> *) .c {} .a:has(.b) > [data-c]:first-child {} .a:has(.b) :is(.c, p #d):hover {} .a:has(.b)::before { content: "{" }' => [],
    '@keyframes a { from { top: 0 } to { top: 1px } } @font-face { src: url("a:has(b) > *{") }' => [],
] as $css => $should) {
    $results["read, $css"] = ($is = $wrong($selectors($css))) === $should ?: 'it finds ' . json_encode($is, JSON_UNESCAPED_SLASHES);
}

$files = array_unique(array_map(realpath(...), [...glob(__DIR__ . '/../plugins/*/resources/css/*.css'), ...glob('plugins/*/resources/css/*.css')]));
foreach ($files as $file) {
    $all = $selectors(file_get_contents($file));
    if (($found = count(array_unique($after($all)))) || basename($file) === 'livery.css') {
        $results[basename(dirname($file, 3)) . '/' . basename($file) . ', where ' . ($found === 1 ? 'one goes' : "$found go") . ' on after a :has()'] = match (true) {
            $found === 0 => 'it has some, and none was read',
            ($bad = $wrong($all)) !== [] => 'these end in nothing with a name: ' . implode('; ', $bad),
            default => true,
        };
    }
}

/** A script without its comments. */
$bare = fn (string $script) => preg_replace(['~/\*.*?\*/~s', '~(?<=\s)//.*~'], '', $script);
/** Whether a pattern in a script looks back, (?<=) or (?<!). */
$back = fn (string $script) => (bool) preg_match('~\(\?<[=!]~', $bare($script));
/** Whether a script asks for a width as a range, matchMedia('(width >= 66rem)'), and not as (min-width: 66rem). */
$ranged = fn (string $script) => (bool) preg_match('~matchMedia\(\s*([\'"`])(?:(?!\1).)*[<>]~s', $bare($script));
$results['a pattern that looks back is found, and a group with a name, or a comment, is none'] = $back('a.match(/(?<!b)c/)') && $back('new RegExp("(?<=\\d) ")') && !$back("/* (?<=) */ a.match(/(?<name>b)/); // (?<!b)\n");
$results['a width asked for as a range is found, and one asked for the older way, or a comparison, is none'] = $ranged("matchMedia('(width >= 66rem)')") && $ranged('window.matchMedia("(42rem <= width)")') && !$ranged("matchMedia('(min-width: 66rem)').matches && a > b // matchMedia('(width < 42rem)')\n");
$scripts = [];
foreach (array_unique(array_map(realpath(...), [...glob(__DIR__ . '/../plugins/*/resources/js/*.js'), ...glob('plugins/*/resources/js/*.js')])) as $file) {
    $scripts[basename(dirname($file, 3)) . '/' . basename($file)] = file_get_contents($file);
}
foreach (['has a pattern that looks back' => $back, 'asks for a width as a range' => $ranged] as $what => $has) {
    $bad = array_keys(array_filter($scripts, $has));
    $results['none of ' . count($scripts) . " scripts $what"] = match (true) {
        !isset($scripts['livery/console.js']) => 'none was read',
        $bad !== [] => 'these do: ' . implode(', ', $bad),
        default => true,
    };
}

foreach ($results as $name => $ok) {
    echo $ok === true ? 'ok    ' : 'FAIL  ', preg_replace('~\s+~', ' ', $name), $ok === true ? '' : ": $ok", "\n";
}
exit(array_all($results, fn (mixed $ok) => $ok === true) ? 0 : 1);
