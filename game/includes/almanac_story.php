<?php
declare(strict_types=1);
/** The Story chapter: Wren's prologue and letters to read again (this file); the running chapter with its steps stays journey_view.php, shown under the same bookmarks. */

const MBK_LETTER = 430;   // letters on one page of a letter

function mbk_story_load(): void
{
    require_once __DIR__ . '/journey.php';
    require_once __DIR__ . '/journey_v2.php';
}

function mbk_story(array $u, array $a): array
{
    mbk_story_load();
    $chapters = array_column(journey_chapters(), null, 'slug');
    if ($a['e'] === 'prologue') return mbk_letter($u, 'Before the first page', journey_prologue(), '', 'prologue', max(1, (int)$a['p']));
    if (isset($chapters[$a['e']])) {
        $c = $chapters[$a['e']];
        $row = journey_row((int)$u['id'], $c);
        if ($row) return mbk_letter($u, (string)$c['title'], (string)$c['intro'], $row['done_at'] ? journey_v2_letter($u, $c) : '', (string)$c['slug'], max(1, (int)$a['p']));
    }
    return mbk_story_index($u, $chapters);
}

/** Left: the chapters by region as wax seals. Right: where the story stands. */
function mbk_story_index(array $u, array $chapters): array
{
    $uid = (int)$u['id'];
    $rows = [];
    $doneN = 0;
    $last = array_key_last($chapters);
    foreach ($chapters as $slug => $c) {
        $row = journey_row($uid, $c);
        $st = $row ? ($row['done_at'] ? 'done' : 'now') : 'off';
        $doneN += (int)($st === 'done');
        $rows[$slug === $last ? 'The end' : (string)preg_replace('/^The /', '', (string)$c['region'])][] = '<a class="mbk-seal ' . $st . '" href="' . e($row ? mbk_url('story', ['e' => $slug]) : mbk_url('story')) . '" aria-label="' . e($c['title'] . ['done' => ', finished', 'now' => ', open', 'off' => ', not begun'][$st]) . '">' . e((string)$c['project_icon']) . '</a>';
    }
    $h = '<div class="mbk-seals"><div><b>Before</b><a class="mbk-seal done" href="' . e(mbk_url('story', ['e' => 'prologue'])) . '" aria-label="The prologue">🖋️</a></div>';
    foreach ($rows as $name => $seals) $h .= '<div><b>' . e((string)$name) . '</b>' . implode('', $seals) . '</div>';
    $cur = journey_current($u);
    $r = mbk_head('Where we are');
    if ($cur) {
        $st = journey_status($u, $cur);
        $n = count(array_filter($st['tasks'], fn(array $t): bool => (bool)$t[3]));
        $hint = journey_next_hint($u, $cur, $st);
        $r .= '<div class="mbk-plate story"><i class="mbk-ico">' . e((string)$cur['project_icon']) . '</i></div><h3 class="mbk-title">' . e((string)$cur['title']) . '</h3>' . mbk_bar($n, count($st['tasks']), $n . ' of ' . count($st['tasks']))
            . ($hint ? '<p class="mbk-p">' . e(trim((string)$hint[0])) . '</p>' : '') . mbk_btn(url('book.php?ch=Journey&j=' . (int)$cur['id']), 'Open the chapter', 'main');
    } else $r .= '<p class="mbk-p">' . ($doneN === count($chapters) ? 'Mended. I have run out of pages, which I am told is how you know.' : 'The next chapter begins when you walk into the next region.') . '</p>';
    return ['l' => mbk_head('Story', $doneN . ' of ' . count($chapters)) . $h . '</div>', 'r' => $r, 'next' => mbk_url('story', ['e' => 'prologue'])];
}

/** A text as two pages at a time; the letter at the end of a chapter follows its opening. */
function mbk_letter(array $u, string $title, string $intro, string $outro, string $slug, int $p): array
{
    $pages = mbk_cut($intro, MBK_LETTER);
    $first = count($pages);
    if ($outro !== '') $pages = array_merge($pages, mbk_cut($outro, MBK_LETTER));
    $spreads = (int)ceil(count($pages) / 2);
    $p = min($p, $spreads);
    $page = fn(int $i): string => isset($pages[$i]) ? mbk_head($i === 0 ? $title : ($i === $first ? 'And afterwards' : '')) . '<div class="mbk-text' . ($i === 0 ? ' first' : '') . '">' . mbk_paras($pages[$i]) . '</div>'
        : '<div class="mbk-plate story end"><i class="mbk-ico" aria-hidden="true">🖋️</i></div><p class="mbk-p cap">' . ($outro === '' && $slug !== 'prologue' ? 'The rest is not written yet. You are in the middle of it.' : 'Wren') . '</p>';
    return ['l' => $page(2 * $p - 2), 'r' => $page(2 * $p - 1), 'prev' => $p > 1 ? mbk_url('story', ['e' => $slug, 'p' => $p - 1]) : mbk_url('story'), 'next' => $p < $spreads ? mbk_url('story', ['e' => $slug, 'p' => $p + 1]) : '', 'up' => mbk_url('story')];
}

/** Cut a text into pages of at most $max letters, always at the end of a sentence. */
function mbk_cut(string $text, int $max): array
{
    $pages = [''];
    $len = 0;   // a new paragraph costs about a line
    foreach (preg_split('/\n\s*\n/', trim($text)) as $para) {
        foreach (preg_split('/(?<=[.!?”])\s+/u', $para) as $j => $s) {
            $n = mb_strlen($s) + ($j ? 1 : 45);
            if ($len > 0 && $len + $n > $max) { $pages[] = $s; $len = mb_strlen($s); continue; }
            $pages[count($pages) - 1] .= ($len === 0 ? '' : ($j ? ' ' : "\n\n")) . $s;
            $len += $n;
        }
    }
    return $pages;
}

/** The running chapter (book.php?ch=Journey, &j=chapter): journey_view() under the bookmarks. */
function mbk_story_live(array $u): void
{
    mbk_story_load();
    require_once __DIR__ . '/journey_view.php';
    page_header('Story');
    echo '<div class="mbk mbk-b-story live" lang="en">' . mbk_strip('story') . '<div class="mbk-live">';
    journey_view($u);
    echo '</div></div>';
    page_footer();
}
