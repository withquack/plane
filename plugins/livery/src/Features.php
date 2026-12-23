<?php

namespace QuackHost\Livery;

use App\Extensions\Features\FeatureService;

/**
 * Pelican's console features (what the console offers when a server prints a line it knows), and livery's: the
 * whitelist (Whitelist.php), for every egg that asks for Minecraft's EULA, which is every Minecraft Java server's. An
 * egg names its features itself, so without this an egg would have to be changed, and an egg updated from its source
 * would lose it again. Wings learns the line to watch for when the server next starts. LiveryProvider puts this in
 * Pelican's service's place.
 *
 * Four of Pelican's are left out. Minecraft's EULA, as the first Start accepts it (Eula.php). A window for a newer Java,
 * which opened for a plugin too that Paper runs on without, said that the server couldn't start, and changed its Java
 * among all there are, with no backup: Java is Settings', which offers what the server's version runs on, and one press on
 * the console after a crash for want of it (Fix). And two that open over the log to say that memory, processes or room on
 * the machine ran out, and to tell its administrator so, which is us: the log says it, and what it crashed of (Fix).
 */
class Features extends FeatureService
{
    private const LEFT_OUT = ['eula', 'java_version', 'pid_limit', 'steam_disk_space'];

    public static function from(FeatureService $pelican): self
    {
        $features = new self();

        foreach (array_diff_key($pelican->getAll(), array_flip(self::LEFT_OUT)) as $schema) {
            $features->register($schema);
        }

        $features->register(new Whitelist());

        return $features;
    }

    public function getActiveSchemas(?array $features = []): array
    {
        $features ??= [];

        if (in_array('eula', $features, true)) {
            $features[] = 'whitelist';
        }

        return parent::getActiveSchemas($features);
    }
}
