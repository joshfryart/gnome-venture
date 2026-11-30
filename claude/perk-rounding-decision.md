# Perk rounding decision (2.9.89)

Owner: "Round up again: go back to at least 1 unit when a perk fires, and reword the percentages to be larger."

## Rule
- Old (2.9.84-2.9.88, perk plan s1): awards rounded down, the part under one unit carried per gnome and family
  (stop_prog location 0, k carry:<code>); shown numbers rounded down with no minimum.
- New (as before 2.9.84): `mark_more` / `mark_less` (stop_mark_hooks.php) round to the nearest unit, minimum 1 when the
  perk fires. The same rule for awards and shown numbers. `mark_more_kept` is now just `mark_more` (0 with marks off).
- Carry rows are never read or written. Rows an older save has stay in stop_prog and do nothing.
- Edge cases: a base of 0 gives 0. A free thing gets nothing. Stacked perks are summed (and capped) by mark_pct before rounding, so the minimum applies once.
  A buy price is never under 1 coin (mark_buy_price floor 1), and nor is a fast travel cost of 1 coin or more (floor 1). A sale stays under the buy-back floor.
  Walk minutes stay at 1 minute per section or more. XP gets +1 only when the award is at least 1.
- With marks off nothing changes.

## Typical bases (fresh install, tests probe)
Effective % = median over the bases of max(1, round(base x p / 100)) / base.
| Family | Base used | Median | 1% / 2% / 3% are really |
|---|---|---|---|
| F01 sell | sell price of one item | 44 coins | 2.3 / 2.4 / 3.1 (batch sales are larger) |
| F02 buy | base_price | 75 coins | 1.3 / 2.1 / 3.1 |
| F03 xp | stop act XP (win xp=) | 5 XP | 20 / 20 / 20 |
| F04 gxp | xp_per_harvest | 37 | 2.7 / 2.7 / 2.7 |
| F05 walk | route minutes 6, or game minutes 10 per section | 6 / 30 | mixed: 16.7 vs 3.3 (two bases: not raised) |
| F06 cook | cook seconds | 900 s | as stated |
| F07 meal | dish energy | 5 | 20 / 20 / 20 |
| F08 buff | boost minutes | 240 | as stated |
| F09 heal | rest heal 50 (% of max) | 50 | as stated |
| F12 water | water seconds | hours | as stated |
| F15 stopcoin | stop act coins (win c=) | 12 | 8.3 / 8.3 / 8.3 |
| F18 travel | travel_cost | 150 | 1.3 / 2 / 3.3 |
| F19 spot | spot chance | 12-16 | 7.1 / 7.1 / 7.1 |

## Figures raised (SIZE_RAISE in claude/tools_export_stop_perks.py)
A figure is raised only where even the cap is below the typical effect, so the minimum of 1 is the whole effect.
It is raised to the most a perk of its class may give: W = the family's world cap (stop_marks.php MARK_FAMILIES) shared by its W rows, P = MARK_PLACE_STACK.
- F03: W 1% -> 2% (up_with_the_lark) and 2% -> 3% (tailwind): together the world cap 5 (tests/stop_marks.php "the budget": the W rows of a family stay within its cap). P stays 2% (place cap 2).
- F07: W 2% -> 5%, P 2-3% -> 4%.
- F15: W 2% -> 8%, P 2-3% -> 4%.
- F19: W 1% -> 4%, P 2% -> 4%.
Other families keep their figure. F01 W, F02 W and F04 W are within 3x, F05 has two bases, and the rest are as stated.

## Effect text pattern (ROUND_UP in the exporter, applied last)
"<N>% <more|less|longer|faster> <thing>, at least 1 <unit>[, rest of the sentence]":
F01 / F02 / F15 ", at least 1 coin" (after an item bracket when there is one); F03 ", at least 1 XP"; F04 ", at least 1";
F05 ", at least 1 minute less"; F06 ", at least 1 second faster"; F07 ", at least 1 energy"; F08 ", at least 1 minute longer";
F09 ", at least 1 health point"; F12 ", at least 1 second longer"; F18 ", at least 1 coin less"; F19 ", at least 1 in 100 more".
The first "N%" of the text is still the row's size (stop_marks_rows). Chance families (F10, F11, F13, F14, F16, F17, F23)
and flat families (F20, F21, F22) do not round and are unchanged.

## Regenerating
`python3 claude/tools_export_stop_perks.py --db <fresh install>/data/game.sqlite`. Two stops (Cattailmere, Granitegate) keep
the slug '-' the committed file had (they are matched by name at run time).
