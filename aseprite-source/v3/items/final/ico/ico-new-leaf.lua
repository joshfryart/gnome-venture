-- ico-new-leaf (2.9.82, Opus): the "New to you" badge of the stop perk Known at the Stalls (Maplewold Market, Cheer).
-- A fresh green leaf on the diagonal, tip upper right, a tiny stem lower left, a 1 px midrib (vein) down its middle.
-- 16 x 16, hard pixels, transparent; 1 px ink outline #2b1c26 outside only (art-style-guide-v3 rule 2); moss ramp of
-- Hearth Pop 50: base #7cc35a on the lit upper-left half, shade #3f9150 on the lower-right half (light from the upper left),
-- hi #c4e07a for the rim highlight along the lit edge and for the midrib. It sits in a corner of an item square at 16 CSS px,
-- so it is drawn for 1x and written again at 2x (nearest) for hi-dpi screens.
--
-- Run (headless): tools/export_leaf.sh   or   aseprite -b --script-param out=<dir> --script ico-new-leaf.lua
-- Writes <dir>/ico-new-leaf.png (16x16) and <dir>/ico-new-leaf-2x.png (32x32), and ico-new-leaf.aseprite next to this script.
local here = debug.getinfo(1, "S").source:match("^@(.*)[/\\][^/\\]*$") or "."
local out = app.params["out"] or (here .. "/../../../../../game/assets/img/ico")

local INK = "#2b1c26"
local legend = {
  o = INK,          -- outline
  h = "#c4e07a",    -- moss hi: rim highlight
  v = "#c4e07a",    -- moss hi: the midrib
  b = "#7cc35a",    -- moss base: lit half
  s = "#3f9150",    -- moss shade: lower-right half
  t = "#3f9150",    -- stem
}
local rows = {
  "................",
  "............oo..",
  ".........ooobvo.",
  ".......oohhbvso.",
  "......ohhbbvso..",
  ".....ohbbbvsso..",
  "....ohbbbvssso..",
  "...obbbbvssso...",
  "...obbbvsssso...",
  "..obbbvsssso....",
  "..obbvsssso.....",
  "..obvsssso......",
  "..ovsssoo.......",
  ".otoooo.........",
  "oto.............",
  "oo..............",
}

local function hex(h)
  return Color{ r = tonumber(h:sub(2, 3), 16), g = tonumber(h:sub(4, 5), 16), b = tonumber(h:sub(6, 7), 16), a = 255 }
end

local spr = Sprite(16, 16, ColorMode.RGB)
spr.layers[1].name = "leaf"
local img = spr.cels[1].image
for y = 1, #rows do
  local r = rows[y]
  assert(#r == 16, "row " .. y .. " is " .. #r .. " wide")
  for x = 1, 16 do
    local c = legend[r:sub(x, x)]
    if c then img:drawPixel(x - 1, y - 1, hex(c)) end
  end
end
-- the palette: exactly the colours used (transparent first)
local pal = Palette(5)
pal:setColor(0, Color{ r = 0, g = 0, b = 0, a = 0 })
pal:setColor(1, hex(INK)); pal:setColor(2, hex("#c4e07a")); pal:setColor(3, hex("#7cc35a")); pal:setColor(4, hex("#3f9150"))
spr:setPalette(pal)

app.fs.makeAllDirectories(out)
spr:saveAs(here .. "/ico-new-leaf.aseprite")
spr:saveCopyAs(out .. "/ico-new-leaf.png")
app.command.SpriteSize{ ui = false, width = 32, height = 32, method = "nearest" }
spr:saveCopyAs(out .. "/ico-new-leaf-2x.png")
spr:close()
print("ico-new-leaf: wrote " .. out .. "/ico-new-leaf.png and ico-new-leaf-2x.png")
