<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

/**
 * Atlas labels for ROM maps that have a confirmed location.
 *
 * @internal
 */
final class MapNames {
    // The NES stores numeric map destinations. These atlas labels describe
    // the locations in the shared map layout, including alternate map states.
    private const REGIONS = [
        ['Altair', 0, 5], ['Altair shops', 15, 17], ['Gatrea', 6, 6], ['Paloom', 7, 7],
        ['Poft', 8, 8], ['Bafsk', 9, 9], ['Salamand', 10, 10], ['Mysidia', 11, 11],
        ['Chocobo Forest', 12, 12], ['Rebel Camp', 13, 13],
        ['Gatrea shops', 18, 19], ['Paloom shops', 20, 22], ['Josef’s house', 23, 23], ['Poft airship office', 24, 24],
        ['Poft shops', 25, 27], ['Bafsk shops', 28, 30], ['Salamand shops', 31, 33],
        ['Fynn pub', 34, 34], ['Scott’s room', 35, 35], ['Mysidia shops', 36, 37],
        ['Fynn spell shop', 38, 38], ['Fynn shops', 39, 39], ['Mysidia statue', 42, 42],
        ['Bafsk Cave', 45, 48], ['Tropical Island', 50, 62], ['Fynn', 64, 64],
        ['Castle Fynn', 65, 87], ['Castle Deist', 88, 91], ['Altair rebel hideout', 94, 94],
        ['Kashuan Keep', 96, 106], ['Coliseum', 107, 112], ['Castle Palamecia', 113, 127],
        ['Paul’s house', 128, 128], ['Deist Cavern', 129, 145], ['Mysidian Tower', 146, 165],
        ['Cyclone', 166, 178], ['Semitt Falls', 179, 188], ['Leviathan', 189, 191],
        ['Dreadnought', 192, 203], ['Cave of Mysidia', 204, 214], ['Snow Cavern', 215, 223],
        ['Jade Passage', 224, 236], ['Pandaemonium', 237, 250],
        ['Paul’s treasure room', 251, 251], ['Coliseum', 252, 254], ['Castle Fynn epilogue', 255, 255],
    ];
    
    public static function get(int $map): string {
        if ($map >= 80 && $map <= 84) {
            return 'Castle Fynn B' . ($map - 79);
        }
        foreach (self::REGIONS as [$name, $first, $last]) {
            if ($map >= $first && $map <= $last) {
                return $name;
            }
        }
        return "Map $map";
    }
}
