# Act animations: art wanted later (2.9.90)
The act animations (assets/actfx.js, assets/actfx.css, plan claude/plan-rebuild-final.md section 8) ship with emoji and CSS only. No art is needed to ship.
When there is art time, these would replace emoji. Pixel art, transparent PNG, the game palette, readable at 16 px (the 915 x 412 dock) and 20 px.

## 12 sprites, 32 x 32 (one frame each; the CSS moves them)
| # | Sprite | Replaces | Used by |
|---|---|---|---|
| 1 | hammer | 🔨 | `mend_board`, check win swing |
| 2 | crate | 📦 | crate hand-in stamp, 📦 tile in the Do here strip |
| 3 | scaffold | (none; banner text) | milestone 34 "Scaffolds up" |
| 4 | lantern string | 🏮 | `hang_lanterns` |
| 5 | stamp "Mended" | text stamp | latch Repairs |
| 6 | stamp "Stocked" | text stamp | latch Larder |
| 7 | stamp "Merry" | text stamp | latch Cheer |
| 8 | ribbon | 🎀 / 🎗️ | contest win / miss |
| 9 | ring | ⭕ | power |
| 10 | wheel | (none) | town act ok (instead of 🪙) |
| 11 | bell | (none) | gossip, quiz right |
| 12 | cart | 🛒 | milestone 15 "First cart" |

## 14 keepsakes (one per area, shown with the 100 "Rebuilt" banner)
One small object per area, 32 x 32: NA sap jar, CA granary key, NWE bridge plank, CB lamp oil flask, SE windmill sail, SA canoe paddle, EE hay fork,
MENA water wheel cog, CSA tea brick, WCA story stump, ESA pump handle, EA red lacquer chip, SEA stilt peg, OC lamp wick.

## Banner pieces (town banner, plan section 6.2)
- Scaffold strip (B 34+), repeating 32 x 16 tile.
- Bunting strip (B 75+), repeating 32 x 16 tile.
- Cart mark (B 15+), 16 x 16.

## Notes for the artist
- No text baked into the sprites except the three stamps (Mended, Stocked, Merry; uppercase, red ink on cream).
- Keep a 2 px clear border: the effects rotate and scale them (fxSwing, gvStamp, fxBurst).
- Reduced motion shows one still icon: each sprite must read on its own, without movement.
