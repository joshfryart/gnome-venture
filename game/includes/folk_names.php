<?php
declare(strict_types=1);

/*
 * No two folk of a region share a first name, and nobody is called like a lead or somebody of Mossbottom (rework). The website draws its villagers' names from a hat
 * (stop_folk.php), and the data files know them by those names. So the rework keeps the files as they are and gives these folk their own name when a file is read:
 *   folk_new_name($slug, $slot, $name)   the name of a new villager
 *   folk_new_lines($lines)               the same people in the lines of a data file
 * Nettle Cobblefield of Cloverholt keeps hers: the errand Which Nettle? is about two villagers with that name. tests/lint5_names.php checks both.
 */

/** Village or haven => slot => [drawn name, name in the rework]. */
const FOLK_NEW = [
    'v-na-1-1' => [2 => ['Dorrit Snailwick', 'Effie Snailwick']], 'v-na-1-2' => [3 => ['Clover Brambleby', 'Lottie Brambleby']],
    'v-na-2-1' => [2 => ['Sorrel Rushworth', 'Corin Rushworth']], 'v-na-3-2' => [2 => ['Burdock Oakenpot', 'Mungo Oakenpot']],
    'v-na-4-1' => [1 => ['Moss Windlass', 'Otto Windlass'], 2 => ['Sorrel Fiddlewood', 'Nell Fiddlewood']], 'lm-na-1-haven-the-sugar-shack' => [1 => ['Rue Sedgemoor', 'Hob Sedgemoor']],
    'v-nwe-1-1' => [3 => ['Rue Cobblefield', 'Jem Cobblefield']], 'v-nwe-1-3' => [1 => ['Sorrel Honeycomb', 'Bess Honeycomb'], 3 => ['Nettle Mossgrove', 'Silas Mossgrove']],
    'v-nwe-2-1' => [1 => ['Willa Bumbleby', 'Maud Bumbleby'], 2 => ['Nettle Larkspur', 'Kit Larkspur']], 'v-nwe-3-1' => [2 => ['Pip Snailwick', 'Wilf Snailwick']], 'v-nwe-4-1' => [2 => ['Tilly Windlass', 'Una Windlass']],
    'v-ca-1-1' => [1 => ['Fennel Brambleby', 'Gus Brambleby'], 2 => ['Mabel Honeycomb', 'Tess Honeycomb'], 3 => ['Juniper Brambleby', 'Petra Brambleby']], 'v-ca-1-2' => [2 => ['Dorrit Hollowell', 'Nora Hollowell']],
    'v-ca-1-3' => [3 => ['Burdock Snailwick', 'Rufus Snailwick']], 'v-ca-3-1' => [3 => ['Juniper Peppercorn', 'Ivor Peppercorn']], 'v-ca-4-1' => [2 => ['Hazel Dewdrop', 'Hettie Dewdrop']],
    'lm-ca-1-haven-market-of-a-thousand-chilies' => [2 => ['Rue Dewdrop', 'Vera Dewdrop']],
    'v-cb-1-2' => [1 => ['Juniper Gillyflower', 'Cora Gillyflower']], 'v-cb-2-1' => [1 => ['Posy Honeycomb', 'Ada Honeycomb'], 2 => ['Rook Rushworth', 'Zeb Rushworth']], 'v-cb-3-1' => [3 => ['Bunty Teaspoon', 'Lettie Teaspoon']],
    'v-cb-4-1' => [2 => ['Pip Teaspoon', 'Enid Teaspoon']], 'lm-cb-1-haven-driftwood-tavern' => [1 => ['Hazel Hollowell', 'Morris Hollowell']],
    'v-sa-1-1' => [1 => ['Yarrow Snailwick', 'Agnes Snailwick'], 2 => ['Rue Burrowby', 'Felix Burrowby']], 'v-sa-2-2' => [1 => ['Hazel Acorncap', 'Winnie Acorncap'], 3 => ['Tansy Lanternby', 'Dora Lanternby']],
    'lm-sa-1-haven-gaucho-gnome-ranch' => [2 => ['Juniper Larkspur', 'Stan Larkspur'], 3 => ['Hazel Windlass', 'Olive Windlass']],
];

/** Drawn names that somebody in another village has too: only a line that names the village means ours. */
const FOLK_NEW_SHARED = ['Rue Burrowby', 'Pip Snailwick'];

function folk_new_name(string $slug, int $slot, string $name): string
{
    $r = FOLK_NEW[$slug][$slot] ?? null;
    return $r && $r[0] === $name && rw_on() ? $r[1] : $name;
}

/** @param string[] $lines */
function folk_new_lines(array $lines): array
{
    if (!rw_on()) return $lines;
    static $R = null;   // [a line about this place, drawn name, new name, drawn first name, new first name, shared]
    if ($R === null) foreach (FOLK_NEW as $slug => $slots) foreach ($slots as [$old, $new]) {
        $key = preg_match('/^v-([a-z]+)-(\d)-(\d)$/', $slug, $m) ? "$m[1]-v$m[2]$m[3]-" : $slug;   // how journey_errands_villages.txt calls a village
        $R[] = ['/^(?:[^|]*\|)?(?:' . $slug . '(?!\d)|' . $key . ')|' . $old . '@' . $slug . '/', $old, $new, strtok($old, ' '), strtok($new, ' '), in_array($old, FOLK_NEW_SHARED, true)];
    }
    $all = implode("\n", $lines);
    foreach ($R as [$place, $old, $new, $o1, $n1, $shared]) {
        if (!str_contains($all, $o1)) continue;
        $quests = [];
        foreach ([0, 1] as $pass) foreach ($lines as $i => $l) {
            $here = preg_match($place, $l) === 1; $named = str_contains($l, $old) && (!$shared || $here);
            $q = preg_match('/^[A-Z]\|([^|]+)\|/', $l, $m) ? $m[1] : '';
            if ($named && $q !== '') $quests[$q] = true;
            if ($named) $l = str_replace($old, $new, $l);
            if ($named || $here || isset($quests[$q])) $l = preg_replace("/\\b$o1\\b(?! [A-Z][a-z]|-)/u", $n1, $l);
            $lines[$i] = $l;
        }
    }
    return $lines;
}
