-- What makes a region's villages its own: colours, sky, far country, roofs, walls, flags and trees on top of the stop scenes in aseprite-source/v3.
-- REGIONS[look] = { pal = function(L, rp), back = function(T), roof = function(T, m, r, y0), wall = function(T, b, wallM, gableM), flags = {..}, haze = "#..", tree = function(T, x, yb, h, seed) }
-- T = the frame's own tools (c, L, px, rect, poly, line, fill, part, hline, vline, hash, mix, HP, W, H, HZ ...). look = <landscape>_<style>.
local floor, sin, abs, max, min = math.floor, math.sin, math.abs, math.max, math.min
local REGIONS = {}

-- ---------------------------------------------------------------- shared brushes

local function set(L, t) for k, v in pairs(t) do L[k] = v end end

-- banks of cloud with a flat foot: { x, y, w } each
local function clouds(T, list, top, under)
  local c = T.c
  for _, cl in ipairs(list) do
    local x, y, w = cl[1], cl[2], cl[3]
    local m = c:rrect(x, y - 5, x + w, y, 3):add(c:rrect(x + w // 5, y - 10, x + w * 3 // 4, y - 3, 4)):add(c:rrect(x + w // 2, y - 13, x + w * 3 // 4 + 3, y - 6, 3))
    T.fill(m, top) T.hline(x + 2, x + w - 2, y, under)
    m:each(function(xx, yy) if yy == y - 1 and T.hash(xx // 5, yy, 9) < .5 then T.px(xx, yy, under) end end)
  end
end

-- a ragged streak of mist
local function mist(T, y0, y1, col, share, seed)
  for y = y0, y1 do for x = 0, T.W - 1 do if T.hash(x // 13, y, seed or 25) < share then T.px(x, y, col) end end end
end

-- one mountain: lit left flank, shaded right flank, optional snow to `snow` px below the top; r = { hi, base, shade }, s = { hi, shade }
local function peak(T, cx, top, half, yb, r, snow, s, seed)
  for x = cx - half, cx + half do
    local jag = floor(3 * T.hash(x // 4, 1, seed) + 2 * T.hash(x // 9, 2, seed))
    local y0 = floor(top + abs(x - cx) * (yb - top) / half + .5) + (abs(x - cx) > 3 and jag or 0)
    for y = y0, yb do
      local lit = x + floor(4 * T.hash(y // 3, 3, seed)) < cx + 1
      local v = T.hash((x + (lit and y or -y)) // 5, y // 4, seed + 1)
      local h = lit and (v > .7 and r[1] or r[2]) or (v > .75 and r[2] or r[3])
      if snow and y - top < snow + floor(6 * T.hash(x // 3, 5, seed)) - abs(x - cx) * .12 then h = lit and s[1] or s[2] end
      T.px(x, y, h)
    end
  end
end

-- a hill line filled down to the horizon; returns f
local function hill(T, f, col, speck, seed)
  local m = T.c:terrain(f, col, T.HZ)
  if speck then m:each(function(x, y) if (x + y * 3) % 23 == 0 or T.hash(x // 2, y, seed) < .05 then T.px(x, y, speck) end end) end
  return m
end

local function flock(T, x, y, col) for _, b in ipairs({ { 0, 0 }, { 9, 5 }, { -8, 6 }, { 17, 9 } }) do
  T.px(x + b[1], y + b[2], col) T.px(x + b[1] - 1, y + b[2] - 1, col) T.px(x + b[1] + 1, y + b[2] - 1, col) end end

-- ---------------------------------------------------------------- Mistmoor: rain, slate, heather, a ring of standing stones

local moor = {}
function moor.pal(L, rp)
  set(L, {
    ground = rp("#b9cf86 #90b064 #6f8f54 #4e6c48 #33483a"), groundFar = "#b4c592",
    road = rp("#c0c3d2 #9c9fb4 #7b7e95 #5b5f78 #40435a"), stone = rp("#b9bccd #9094aa #6e738b #50556e #35394f"),
    plaster = rp("#f4f0ea #d9d6d6 #b4b2bc #888899 #565568"), wall2 = rp("#c9d4dc #a3b2c0 #7f8fa2 #5e6d83 #3e4a60"),
    timber = rp("#94807e #6d5b60 #50424b #392f3a #241d28"),
    tile = rp("#a4b1ca #7989a8 #5d6b8b #44506e #2c344c"), roof2 = rp("#b79fc0 #8c7299 #6b5578 #4e3e5c #33283f"),
    accent = rp("#8fd0c4 #529c98 #3c757a #2c555e #1c3642"), board = rp("#d8bfa0 #b4977a #90755f #6b5549 #453733"),
    foliage = rp("#bfd482 #8fb05e #6a8a4c #4a6642 #2f4236"), foliage2 = rp("#ecbcec #c78ad0 #9a64aa #6e4880 #463056"),
    leaf = rp("#b3c98a #86a366 #647f52 #485f45 #2e4034"), farTree = rp("#a9a6b8 #918ea6 #7b7893 #67657f #54526a"),
    shadow = "#5a7350", shadowRoad = "#6b6e86",
  })
end
moor.haze = "#c4bfd0"
moor.flags = { "accent", "awnB", "roof2", "tile" }
local function standing(T, cx, yb, s, col)   -- a ring of stones on a hill top; s = size of the middle stone
  local list = { { -26, 1, .62 }, { -17, -1, .85 }, { -8, -2, .9 }, { 3, -2, 1 }, { 12, -1, .8 }, { 21, 1, .66 } }
  for i, q in ipairs(list) do
    local x, y, h = cx + floor(q[1] * s / 13), yb + q[2], floor(s * q[3])
    local w = max(2, floor(h * .36))
    for yy = y - h, y do for xx = x, x + w do
      if not (yy == y - h and (xx == x or (i % 2 == 0 and xx == x + w))) then T.px(xx, yy, xx == x and col.hi or (xx >= x + w and col.deep or (T.hash(xx, yy, 5) < .18 and col.shade or col.base))) end
    end end
    if i == 3 then for xx = x - 1, cx + floor(12 * s / 13) - 5 do T.px(xx, y - h - 1, col.hi) T.px(xx, y - h, col.base) T.px(xx, y - h + 1, col.deep) end end   -- the lintel
  end
end
moor.standing = standing
function moor.back(T)
  local c, L, HZ = T.c, T.L, T.HZ
  c:stripes(0, HZ, { "#8391c0", "#9ba7d0", "#bdb9d8", "#e2c9d0", "#fbdcb8" }, { 3, 3, 3, 2, 2 })
  for y = 14, 62 do for x = 0, T.W - 1 do if (x + y * 2) % 34 < 1 and T.hash((x + y * 2) // 34, y // 9, 31) < .5 then T.px(x, y, y < 40 and "#a7a7c6" or "#c2bad0") end end end   -- rain
  clouds(T, { { 60, 34, 86 }, { 196, 26, 70 }, { 284, 40, 96 }, { 398, 28, 60 }, { 150, 58, 54 }, { 0, 56, 46 } }, "#dcd6e2", "#a8a3c2")
  clouds(T, { { 330, 62, 60 }, { 232, 50, 40 } }, "#ece4e6", "#bcb2c8")
  hill(T, function(x) return HZ - 24 + 9 * sin(x / 47 + 2) + 4 * sin(x / 17) end, "#a7a3bf")
  hill(T, function(x) return HZ - 15 + 7 * sin(x / 33 + .6) + 3 * sin(x / 11 + 1) end, "#918fae", "#a19dba", 3)
  mist(T, HZ - 16, HZ - 10, "#cbc6d6", .34)
  local tor = function(x) return HZ - 4 - 25 * math.exp(-((x - 336) / 44) ^ 2) - 15 * math.exp(-((x - 118) / 46) ^ 2) + 2 * sin(x / 13) end
  local m = hill(T, tor, "#86a07c")
  m:each(function(x, y) local v = T.hash(x // 6, y // 2, 12) if v < .3 then T.px(x, y, (x + y) % 3 == 0 and "#cf9bd6" or "#aa7cb8") elseif v > .82 then T.px(x, y, "#93a28c") end end)   -- heather
  standing(T, 334, HZ - 27, 15, T.rp("#d6d3e2 #a9a8c0 #87869f #66667f"))
  standing(T, 112, HZ - 17, 9, T.rp("#c9c5d8 #a3a1b8 #87859e #6c6b84"))
  mist(T, HZ - 7, HZ - 1, "#cfcbd8", .3, 26)
  T.far()
end
function moor.roof(T, m, r, y0)   -- slates in courses, a wet shine here and there
  m:each(function(x, y)
    local row = (y - y0) // 4 local ry, rx = (y - y0) % 4, (x + (row % 2) * 3) % 6
    local v = T.hash((x + (row % 2) * 3) // 6, row, 61)
    T.px(x, y, (ry == 3 or rx == 0) and r.deep or (ry == 0 and v > .45 and r.hi or (v < .28 and r.shade or (v > .93 and "#b98fae" or r.base))))
  end)
end
function moor.wall(T, b, wallM)   -- granite, whitewashed high up
  local L, x0, x1 = T.L, b.x0, b.x1
  local top = b.yb - b.wh
  local low = T.rect(x0, b.yb - floor(b.wh * .42), x1, b.yb)
  T.fill(low, L.stone.base) T.courses(low, b.yb - floor(b.wh * .42), 4, 8, L.stone)
  for y = top + 3, b.yb, 5 do for _, x in ipairs({ x0, x1 - 3 }) do T.fill(T.rect(x, y, x + 3, y + 2), (y // 5) % 2 == 0 and L.stone.hi or L.stone.shade) end end
  T.hline(x0, x1, top + 4, L.timber.base) T.hline(x0, x1, top + 5, L.timber.shade)
end
function moor.upper(T, m, x0, y0, x1, y1)   -- the inn's first floor: squared granite, no timber frame
  local L = T.L
  T.fill(m, L.stone.base) T.courses(m, y0, 6, 12, L.stone)
  m:each(function(x, y) if T.hash(x // 12, y // 6, 31) < .16 then local h = (y - y0) % 6 > 0 and (x + ((y - y0) // 6 % 2) * 6) % 12 > 0 if h then T.px(x, y, L.stone.shade) end end end)
  T.hline(x0, x1, y0, L.stone.deep)
end
REGIONS.grassland_mistmoor = moor

-- ---------------------------------------------------------------- Maizehollow: painted walls, clay tiles, maize to the foot of a smoking volcano

local maize = {}
function maize.pal(L, rp)
  set(L, {
    ground = rp("#d3dc7e #a9c05a #82a048 #5b7a3c #3b5432"), groundFar = "#c6d284",
    road = rp("#fbdcb4 #e8b98c #c8906c #98665a #684240"), stone = rp("#ffe3c2 #f3bd94 #d08f70 #9c6356 #643c40"),
    plaster = rp("#ffd0c4 #f59f98 #d47580 #a0506a #64324c"), wall2 = rp("#9fd6f6 #57a6e0 #3c7dba #2d5b8c #1e3b60"),
    timber = rp("#b98a5a #8c603a #67442c #4a2f23 #2d1c18"),
    tile = rp("#ffb27e #ea7f4e #c05a3c #8c3e34 #57262a"), roof = rp("#ffe07a #f0b840 #c88e30 #946328 #5e3d1e"), roof2 = rp("#ff9e88 #dc6450 #ae4444 #7a303a #4a1e2a"),
    accent = rp("#8eeadc #35bfb4 #268f92 #1e6870 #14404c"), awnA = rp("#ff9acb #ee4f9c #bd357f #862a64 #521c42"), awnB = rp("#fffbe8 #fdeec2 #e2cc98 #b49c7c #70605a"),
    foliage = rp("#b6e07a #74bd4c #4c9444 #356c3e #21452e"), foliage2 = rp("#ffa8d6 #ef66ac #c23e8c #8a2c6c #561e48"),
    leaf = rp("#c2e67c #86c252 #5a9644 #3e6e3c #26482c"), farTree = rp("#a5cf94 #84b680 #6a9c74 #568268 #43685a"),
    shadow = "#6f8450", shadowRoad = "#b07e6e",
  })
end
maize.haze = "#dcecdc"
maize.flags = { "awnA", "roof", "accent", "tile", "wall2" }
maize.picado = true
local function volcano(T, cx, top, half, yb)
  peak(T, cx, top, half, yb, { "#a3a7cc", "#8a8fbb", "#7077a6" }, 9, { "#fbf6f2", "#cfd0e6" }, 17)
  for x = cx - 4, cx + 4 do for y = top - 1, top + 1 do T.px(x, y, y > top and "#8a8fbb" or "#e98a5c") end end   -- the crater
  for i = 0, 7 do   -- the plume
    local r, x, y = 3 + i // 2, cx + i * 5 + floor(2 * sin(i)), top - 4 - i * 4
    local m = T.c:ellipse(x, y, r + 1, r) T.fill(m, i < 2 and "#e9cfc4" or "#f4ebe2")
    m:each(function(xx, yy) if not m:has(xx + 1, yy + 1) then T.px(xx, yy, "#cbc6cc") end end)
  end
end
maize.volcano = volcano
-- rows of maize standing in front of the hills: tall stalks, a gold cob here and there
local function maizeRows(T, x0, x1, yb, h, seed)
  for x = x0, x1, 3 do
    local t = h - floor(3 * T.hash(x, 1, seed))
    T.vline(x, yb - t, yb, "#4f9040") T.vline(x + 1, yb - t + 2, yb, "#3c7538")
    for k = 2, t - 2, 3 do local s = (k // 3 + x) % 2 == 0 and 1 or -1 T.px(x + s, yb - k, "#8cc458") T.px(x + 2 * s, yb - k - 1, "#b4d968") end
    T.px(x, yb - t - 1, "#f0d27c") T.px(x, yb - t, "#d8b45c")
    if T.hash(x, 2, seed) < .45 then T.px(x + 1, yb - t // 2, "#ffd35c") T.px(x + 1, yb - t // 2 - 1, "#f0ac34") end
  end
end
function maize.back(T)
  local c, L, HZ = T.c, T.L, T.HZ
  c:stripes(0, HZ, { "#36adc6", "#5cc3cf", "#8ed8d3", "#c2e9d4", "#ecf3d2" }, { 3, 3, 3, 2, 2 })
  clouds(T, { { 208, 32, 46 }, { 52, 36, 34 }, { 408, 34, 44 }, { 262, 60, 28 } }, "#fffdf4", "#c8e6df")
  hill(T, function(x) return HZ - 18 + 7 * sin(x / 41 + 1) + 3 * sin(x / 15) end, "#a9c6c8")
  volcano(T, 330, 58, 74, HZ)
  peak(T, 140, 74, 58, HZ, { "#a9b4d0", "#97a4c4", "#8390b4" }, nil, nil, 23)
  hill(T, function(x) return HZ - 11 + 5 * sin(x / 31 + 2) + 2 * sin(x / 9) end, "#93c088", "#a8cf92", 4)
  hill(T, function(x) return HZ - 5 + 3 * sin(x / 23) end, "#7bb163", "#92c471", 5)
  T.far()
  maizeRows(T, 16, 222, HZ + 1, 11, 7) maizeRows(T, 258, 463, HZ + 1, 11, 8)
end
function maize.roof(T, m, r, y0)   -- rounded clay tiles running down the slope
  m:each(function(x, y)
    local k, ry = x % 4, (y - y0 + (x // 4) % 2 * 2) % 5
    T.px(x, y, ry == 4 and r.deep or (k == 0 and r.shade or (k == 1 and r.hi or (k == 3 and T.hash(x // 4, (y - y0) // 5, 6) < .35 and r.shade or r.base))))
  end)
end
function maize.wall(T, b, wallM)   -- bright lime wash, a white band under the eaves, a painted foot with diamonds
  local L, x0, x1 = T.L, b.x0, b.x1
  local top, foot = b.yb - b.wh, b.wall == L.wall2 and L.roof or L.wall2
  T.hline(x0, x1, top + 4, L.awnB.hi) T.hline(x0, x1, top + 5, L.awnB.shade)
  local fh = max(4, floor(b.wh * .2))
  for y = b.yb - fh, b.yb do for x = x0, x1 do
    local d = abs((x - x0) % 10 - 5) + abs(y - (b.yb - fh // 2))
    T.px(x, y, y == b.yb - fh and L.awnB.base or (d <= fh // 2 - 1 and L.awnB.base or foot.base))
  end end
end
function maize.upper(T, m, x0, y0, x1, y1)   -- a blue floor over a pink one, white corners, a frieze
  local L = T.L
  T.part(m, L.wall2, { nopop = true })
  m:each(function(x, y)
    if x < x0 + 3 or x > x1 - 3 then T.px(x, y, (y - y0) % 6 < 3 and L.awnB.hi or L.awnB.base) end
    if y >= y0 + 3 and y <= y0 + 9 then
      local d = abs((x - x0) % 12 - 6) + abs(y - y0 - 6)
      T.px(x, y, (y == y0 + 3 or y == y0 + 9) and L.awnB.base or (d <= 1 and L.roof.hi or (d <= 3 and L.awnA.base or L.wall2.shade)))
    end
  end)
end
REGIONS.grassland_maizehollow = maize

-- ---------------------------------------------------------------- Rainroot: snow peaks, terraces, dry stone, thatch of mountain grass, violet jacarandas

local andes = {}
function andes.pal(L, rp)
  set(L, {
    ground = rp("#c9cf88 #a2b064 #7f904e #5c6c40 #3e4a32"), groundFar = "#bcc58c",
    road = rp("#d8d2da #b3acb9 #8f8899 #6b6579 #494459"), stone = rp("#cdc7d4 #a19bae #7e788f #5c576f #3f3b52"),
    plaster = rp("#f6e2bc #ddbd8c #b8946a #876654 #54403e"), wall2 = rp("#e6b48c #c98a64 #a2664c #74463c #482c2c"),
    timber = rp("#a47c58 #7b583e #5a3f30 #402c25 #281b19"),
    tile = rp("#ecdca0 #cbb572 #a18a54 #746142 #4b3d2e"), roof2 = rp("#dcc48c #b49a62 #8c7549 #64523a #403429"),
    accent = rp("#7fd4e8 #3298c4 #27729c #1f5376 #15334c"), awnA = rp("#ff8f7c #e0394a #ac2a48 #781f40 #48142c"),
    foliage = rp("#b2d88a #7db25e #5a8c4e #406746 #294434"), foliage2 = rp("#dcc2fa #ae8ae2 #8562bc #5e4592 #3c2c62"),
    leaf = rp("#c4de84 #92b45a #698c48 #4a693e #2f452e"), farTree = rp("#a2b8a4 #869f92 #6e8782 #5a7072 #475a62"),
    shadow = "#66704e", shadowRoad = "#7a7488",
  })
end
andes.haze = "#cfe0ea"
andes.flags = { "awnA", "roof", "foliage", "accent", "foliage2" }
local function terraces(T, x0, x1, y0, yb, seed)   -- stepped fields cut in the hillside: a green tread, a stone wall
  for y = y0, yb do
    local k = (y - y0) % 5
    local a, b = x0 + (yb - y) * 1.1 + 4 * T.hash((y - y0) // 5, 1, seed), x1 - (yb - y) * 1.1 - 4 * T.hash((y - y0) // 5, 2, seed)
    local crop = ({ "#a9c468", "#c8c266", "#8db35c", "#b8a8c8" })[((y - y0) // 5 + seed) % 4 + 1]
    for x = floor(a), floor(b) do
      T.px(x, y, k == 4 and "#5f7a5e" or (k == 3 and ((x + y) % 4 == 0 and "#7d7a8c" or "#a19cab") or (k == 0 and T.mix(crop, "#fbfcfe", .22) or (T.hash(x // 2, y, seed) < .2 and T.mix(crop, "#3c5a40", .25) or crop))))
    end
  end
end
andes.terraces = terraces
local function llama(T, x, yb, col, dark, flip)
  local s = flip and -1 or 1
  local function r(a, b, y0, y1, h) for xx = min(a, b), max(a, b) do for yy = y0, y1 do T.px(x + xx * s, yb + yy, h) end end end
  r(0, 8, -7, -3, col) r(0, 8, -3, -3, dark) r(7, 8, -13, -8, col) r(9, 10, -13, -11, col) r(7, 7, -15, -14, col) r(-1, -1, -7, -5, dark)
  r(1, 1, -2, 0, dark) r(3, 3, -2, 0, col) r(6, 6, -2, 0, dark) r(8, 8, -2, 0, col) r(2, 6, -8, -7, "#e0394a") r(3, 3, -8, -6, "#f0b840") r(5, 5, -8, -6, "#3298c4")
  T.px(x + 9 * s, yb - 13, "#281b19") T.px(x + 10 * s, yb - 11, dark)
end
andes.llama = llama
function andes.back(T)
  local c, L, HZ = T.c, T.L, T.HZ
  c:stripes(0, HZ, { "#4f8fd0", "#74abdf", "#a0c9ea", "#c9e1ee", "#e8f0ea" }, { 3, 3, 3, 2, 2 })
  clouds(T, { { 214, 28, 40 }, { 386, 26, 54 }, { 40, 30, 40 } }, "#fbfcfe", "#c4dcf0")
  local rock, snow = { "#a9b2d2", "#8f99c0", "#737ea8" }, { "#fbfcfe", "#c6d4ee" }
  peak(T, 34, 56, 70, HZ, rock, 14, snow, 41) peak(T, 208, 50, 74, HZ, rock, 17, snow, 42) peak(T, 316, 38, 84, HZ, rock, 24, snow, 43) peak(T, 430, 54, 74, HZ, rock, 16, snow, 44)
  mist(T, HZ - 26, HZ - 21, "#dfeaf2", .3)
  hill(T, function(x) return HZ - 13 + 6 * sin(x / 37 + 1) + 3 * sin(x / 13) end, "#86a58c", "#97b594", 3)
  terraces(T, 268, 404, HZ - 23, HZ, 2) terraces(T, 70, 190, HZ - 18, HZ, 5)
  hill(T, function(x) return HZ - 3 + 2 * sin(x / 19) end, "#93a968", "#a9bd78", 5)
  T.far()
  -- a condor turning over the valley
  for _, q in ipairs({ { 0, 0 }, { 1, 0 }, { 2, 0 }, { 3, -1 }, { 4, -1 }, { 5, -2 }, { 6, -2 }, { 7, -2 }, { 8, -1 } }) do T.px(268 + q[1], 54 + q[2], "#39405e") T.px(268 - q[1], 54 + q[2], "#39405e") if q[1] < 5 then T.px(268 + q[1], 55 + q[2], "#39405e") T.px(268 - q[1], 55 + q[2], "#39405e") end end
end
function andes.front(T) llama(T, 268, 152, "#f7ead2", "#b39a78") llama(T, 204, 148, "#b98a64", "#7a543e", true) end
function andes.wall(T, b, wallM)   -- fitted field stone below, a woven band under the eaves
  local L, x0, x1, top = T.L, b.x0, b.x1, b.yb - b.wh
  local h = floor(b.wh * .55)
  local low = T.rect(x0, b.yb - h, x1, b.yb)
  low:each(function(x, y)
    local row = (y - b.yb + h) // 5 local w = 7 + floor(4 * T.hash(row, 3, 8)) local u = (x - x0 + row * 5) local i = u // w
    local e = (y - b.yb + h) % 5 == 0 or u % w == 0
    local v = T.hash(i, row, 9)
    T.px(x, y, e and L.stone.deep or ((y - b.yb + h) % 5 == 1 and L.stone.hi or (v < .3 and L.stone.shade or L.stone.base)))
  end)
  local cloth = { L.awnA.base, L.roof.hi, L.accent.base, L.roof.hi }
  for x = x0, x1 do for y = 4, 7 do T.px(x, top + y, (y == 4 or y == 7) and L.awnA.shade or cloth[((x + (y == 5 and 0 or 2)) // 2) % 4 + 1]) end end
end
function andes.upper(T, m, x0, y0, x1, y1)   -- clay wall with a woven frieze and dark beam ends
  local L = T.L
  T.part(m, L.wall2, { nopop = true })
  m:each(function(x, y) if T.hash(x // 3, y // 2, 44) < .08 then T.px(x, y, L.wall2.hi) end end)
  local cloth = { L.awnA.base, L.roof.hi, L.accent.base, L.awnB.base, L.foliage2.base }
  for y = y0 + 4, y0 + 12 do for x = x0, x1 do
    local d = (abs((x - x0) % 16 - 8) + abs(y - y0 - 8))
    T.px(x, y, (y == y0 + 4 or y == y0 + 12) and L.awnA.deep or cloth[(d // 2) % 5 + 1])
  end end
  for x = x0 + 4, x1 - 4, 11 do T.fill(T.rect(x, y0 + 1, x + 2, y0 + 3), L.timber.deep) T.px(x, y0 + 1, L.timber.hi) end
end
REGIONS.grassland_rainroot = andes

-- ---------------------------------------------------------------- the other lands: the scene keeps its shape, the region gives light, colours and a landmark

local function also(base, t) local r = { flags = base.flags, haze = base.haze, picado = base.picado } for k, v in pairs(t) do r[k] = v end return r end
local STONES = "#cfcbdc #a3a1b8 #83819a #636279"

local function rain(T, y0, y1, a, b) for y = y0, y1 do for x = 0, T.W - 1 do if (x + y * 2) % 34 < 1 and T.hash((x + y * 2) // 34, y // 9, 31) < .5 then T.px(x, y, y < (y0 + y1) / 2 and a or b) end end end end

REGIONS.coast_mistmoor = also(moor, { opts = { noSun = true }, haze = "#c3c3d2",
  pal = function(L, rp)
    set(L, { sky = { "#8391c0", "#9ba7d0", "#bdb9d8", "#e0c8d2", "#f8dcbc" }, cloud = { top = "#dedae6", mid = "#c9c6d8", shade = "#b2b0c8", under = "#9996b4" },
      hillMid = "#8f9a78", hillMidShade = "#74806a", ridgeMid = "#7d8a86", mist = "#cbc9d8", mist2 = "#d6d3de",
      ground = rp("#b8c886 #92a868 #708a58 #50684a #35463c"), groundFar = "#aebb90", road = rp("#c4c6d4 #a0a3b6 #7e8197 #5d617a #41445b"), stone = rp("#bcbfcf #9598ad #73778f #545972 #383c52"),
      sea = rp("#aac2d8 #7a9cc0 #5a7ea6 #426084 #2c4060"), water = rp("#b8d6e0 #7eaac6 #5886a8 #406486 #2a4060"), foam = "#e4e4ee", chalk = rp("#c4c2d2 #a4a3b8 #86869e #686982 #4b4c64"),
      sand = rp("#dcd3cc #c2b8b4 #a59c9e #847d84 #5e5962"), wetSand = rp("#b8b0b2 #9c9499 #7e7880 #605c68 #43404c"), marram = rp("#cbc79a #a8a67a #878660 #676850 #45483c"),
      timber = rp("#a39a9c #7f7679 #60585e #443e47 #29252e"), roof = rp("#a0adc6 #7486a4 #5a6888 #424d6a #2a3248"), roof2 = rp("#b79fc0 #8c7299 #6b5578 #4e3e5c #33283f"),
      leaf = rp("#b3c08c #8c9c6a #6b7c54 #4e5e48 #333f36"), foliage = rp("#c7aed0 #9d7eae #7a5d8c #593f69 #392a48"), foliage2 = rp("#aac684 #7e9e5e #5c7a4c #425c42 #2b3c34"), shadow = "#6c7d60", shadowRoad = "#707289" })
  end,
  mid = function(T) rain(T, 14, 74, "#a5a5c2", "#bab5cb") standing(T, 74, 72, 13, T.rp(STONES)) standing(T, 440, 73, 9, T.rp(STONES)) mist(T, 88, 93, "#c6c4d4", .3) end })

REGIONS.forest_mistmoor = also(moor, { opts = { noSun = true }, haze = "#bfbfd0",
  pal = function(L, rp)
    set(L, { sky = { "#8391c0", "#9ba7d0", "#bdb9d8", "#e0c8d2", "#f8dcbc" }, cloud = { top = "#d8d3e0", under = "#a5a1c0" }, hillFar = "#8f92aa", hillMid = "#6d7f82", hillMidShade = "#5b6b74",
      ridgeFar = "#7e829e", ridgeMid = "#4b5d6c", mist = "#c6c4d4", mist2 = "#d6d2dc", farTree = rp("#9ba4b6 #7a879e #616e86 #4c586e #39435a"),
      ground = rp("#b8be90 #969c72 #767a5c #565a4c #393c3c"), groundFar = "#a8b098", mossGround = rp("#a9c280 #82a060 #627e4e #486044 #2f4036"), duff = "#7b6a80",
      road = rp("#c0c3d2 #9c9fb4 #7b7e95 #5b5f78 #40435a"), stone = rp("#b9bccd #9094aa #6e738b #50556e #35394f"),
      foliage = rp("#9cc49a #6c9c7a #4a7a66 #335a52 #1f3a39"), foliage2 = rp("#8ea8bc #66829c #4a6480 #354a64 #203046"), needle = rp("#c79ecb #9b72a4 #775482 #563c62 #372742"), fern = rp("#a9c494 #7f9e74 #5e7c5e #44604c #2b4038"),
      roof = rp("#a0adc6 #7486a4 #5a6888 #424d6a #2a3248"), roof2 = rp("#b79fc0 #8c7299 #6b5578 #4e3e5c #33283f"), timber = rp("#94807e #6d5b60 #50424b #392f3a #241d28"), shadow = "#57545f", shadowRoad = "#6b6e86" })
  end,
  mid = function(T) rain(T, 14, 80, "#a2a1be", "#bdb7ca")
    T.c:terrain(function(x) return T.HZ + 2 - 34 * math.exp(-((x - 306) / 50) ^ 2) end, "#7f8b94", T.HZ) standing(T, 304, T.HZ - 31, 13, T.rp(STONES)) mist(T, T.HZ - 14, T.HZ - 8, "#c6c4d4", .36) end })

REGIONS.tundra_mistmoor = also(moor, { opts = { noSun = true }, haze = "#c8c4da",
  pal = function(L, rp)
    set(L, { sky = { "#6f709e", "#8a87b0", "#a8a0c2", "#c6b6cc", "#e0cbcf" }, cloud = { top = "#d6cee0", under = "#9d96bc" }, hillFar = "#aeb0cc", mist = "#d2cfe0", mist2 = "#c2bfd6",
      aurora = { "#93c8bc", "#a99fd4", "#83bdb8", "#b9a5d8" }, wall2 = rp("#c9b0d2 #9a7eaa #785e8a #574268 #382a46"), roof = rp("#a0adc6 #7486a4 #5a6888 #424d6a #2a3248"), roof2 = rp("#a4b0c8 #7c8aa8 #5f6b8a #454f6c #2c344c"),
      board = rp("#d6c4b4 #b3a093 #8f7d76 #6b5c5b #46393f"), stone = rp("#bfc1d2 #9699b0 #74788f #555a72 #3a3e55"), accent = rp("#9ad8cc #58a69e #3f7d80 #2c5a62 #1c3844"), road = rp("#c8cad8 #a4a7bc #82859c #61647c #444760") })
  end,
  mid = function(T) T.c:terrain(function(x) return T.HZ + 2 - 36 * math.exp(-((x - 306) / 46) ^ 2) end, "#ccd0e4", T.HZ) standing(T, 304, T.HZ - 33, 14, T.rp("#c4c2d6 #9290aa #73718c #56546e")) mist(T, T.HZ - 12, T.HZ - 8, "#dddae8", .3) end })

-- Sunsprinkle: turquoise water, white sand, palms, paint faded by the sun
local sun = { haze = "#d6f0ea", flags = { "awnA", "gold", "accent", "roof2", "leaf" } }
local function palms(T, list)   -- far palms: a leaning trunk, a tuft of fronds
  for i, p in ipairs(list) do
    local x, yb, h = p[1], p[2], p[3]
    for k = 0, h do T.px(x + floor((k / h) ^ 2 * 3), yb - k, k % 3 == 0 and "#a88a6c" or "#c2a684") end
    local tx, ty = x + 3, yb - h
    for s = -1, 1, 2 do for k = 1, 7 do T.px(tx + s * k, ty - 1 + floor(k * k / 12), "#5fae6c") T.px(tx + s * k, ty + floor(k * k / 7), "#3f8c5c") if k < 5 then T.px(tx + s * k, ty - k + (k > 2 and 1 or 0), "#86c878") end end end
  end
end
REGIONS.coast_sunsprinkle = also(sun, {
  pal = function(L, rp)
    set(L, { sky = { "#3aa3dc", "#5cb8e4", "#84cdea", "#aee0ec", "#d2efe8" }, cloud = { top = "#fbfcfa", mid = "#e6f4f4", shade = "#c4e2ea", under = "#a8d4e2" }, mist = "#dcf4f0",
      sea = rp("#8ee8e0 #3cc4cc #22a0c0 #1c78a6 #145078"), water = rp("#b4f2e8 #5ed4d0 #30a8bc #247c9c #185470"), foam = "#fafcf8", chalk = rp("#fdeed6 #f2d5b0 #d8b08c #ac8670 #7a5c54"),
      sand = rp("#fff6e2 #f8e6c4 #e2c79c #bc9e78 #866c54"), wetSand = rp("#ecd8b4 #d4bc94 #b0987a #887460 #5c4e44"), hillMid = "#f0d9a4", hillMidShade = "#d6b880", marram = rp("#c8e08a #94c464 #689c4c #48743e #2c4a2c"),
      ground = rp("#f4e4b4 #dfc88c #baa066 #8c7448 #5c4a34"), groundFar = "#e6dca4", leaf = rp("#c8f07c #84cc58 #4ea04c #347444 #20482e"), ridgeMid = "#6cb878", foliage = rp("#a8e484 #62bc60 #389054 #24684a #164234"), foliage2 = rp("#ff9cb4 #f05c84 #c03c6c #8a2a54 #561c3a"),
      road = rp("#fbead0 #e6cda6 #c4a680 #987e66 #665248"), stone = rp("#f8ead0 #dcc6a4 #b49c84 #887268 #5a4a4a"), plaster = rp("#fdfaf0 #f4ecd8 #d8ccb8 #aca094 #706660"), wall2 = rp("#ffc4b0 #f8937c #d06c62 #9a4a50 #622e38"),
      timber = rp("#c8a27c #a07a58 #785840 #543c30 #342422"), roof = rp("#fae09a #e0b85c #b88c40 #8a6432 #583e24"), roof2 = rp("#86e4dc #38b8b8 #268e98 #1c686e #124248"), awnA = rp("#ff9c8c #fa5c60 #c83c52 #902a44 #581a2e"), accent = rp("#8cecdc #36c4b4 #289890 #1e6e6e #144648"),
      shadow = "#c0a274", shadowRoad = "#a8927e" })
  end,
  mid = function(T) palms(T, { { 24, 70, 14 }, { 44, 72, 11 }, { 66, 74, 15 }, { 98, 78, 12 }, { 398, 77, 13 }, { 424, 75, 16 }, { 448, 73, 12 } }) end })
local function lagoon(T)   -- a strip of sea and a green island on the horizon, over the far canopy
  local HZ = T.HZ
  peak(T, 330, HZ - 46, 62, HZ - 14, { "#8cc4a8", "#6cae9a", "#54948c" }, nil, nil, 61)
  for y = HZ - 16, HZ - 7 do for x = 0, T.W - 1 do T.px(x, y, y == HZ - 16 and "#2f9cba" or (T.hash(x // 5, y, 62) < .16 and "#d8f8f0" or (y < HZ - 12 and "#3cb8cc" or "#7ee0d8"))) end end
  palms(T, { { 60, HZ - 4, 20 }, { 88, HZ - 4, 15 }, { 262, HZ - 4, 17 }, { 392, HZ - 4, 19 }, { 420, HZ - 4, 14 } })
end
REGIONS.rainforest_sunsprinkle = also(sun, { opts = { noSun = true },
  pal = function(L, rp)
    set(L, { sky = { "#46acde", "#6cc0e4", "#96d4e6", "#c0e6e4", "#e2f2da" }, cloud = { top = "#fbfcf4", under = "#c0e4e4" }, hillFar = "#7cc0ac", hillMid = "#5cb07c", hillMidShade = "#48986e", ridgeFar = "#68b2a0", ridgeMid = "#40966c", mist = "#d6f2e4", mist2 = "#e8f8ea",
      ground = rp("#ecc890 #cfa26c #a87c50 #7a5840 #4e382e"), groundFar = "#9cc47c", soil = rp("#c89468 #a06e4c #7a523c #563a30 #362420"), duff = "#a87c54", litter = rp("#ffb06a #e4803e #b45c30 #7e4028 #4e281c"),
      road = rp("#f8e8cc #e0caa4 #bca280 #907a66 #605048"), stone = rp("#eee4cc #ccbea0 #a49684 #7a6e66 #50484a"), plaster = rp("#fdf8ea #f2e6cc #d2c4a8 #a49884 #6a6054"), wall2 = rp("#ffc0c4 #f48e9c #cc6880 #944a62 #5e2e42"),
      roof2 = rp("#8cecd8 #40c0b4 #2c9490 #206c6c #144446"), foliage2 = rp("#ffa8c0 #f4648c #c44070 #8c2c56 #581e3a"), awnA = rp("#ff9c8c #fa5c60 #c83c52 #902a44 #581a2e"), water = rp("#b8f4e8 #62d8d0 #34acb8 #267e96 #18546c"), shadow = "#8a6a4c", shadowRoad = "#a08c7c" })
  end, mid = lagoon })

REGIONS.wetland_sunsprinkle = also(sun, {   -- the mangroves
  pal = function(L, rp)
    set(L, { sky = { "#5fb4d8", "#86c8dc", "#acd8dc", "#cee6d8", "#e8f0d0" }, cloud = { top = "#fbfcf0", under = "#c4e0dc" }, hillFar = "#92c4ac", hillMid = "#6cb084", hillMidShade = "#579a76", ridgeFar = "#7cb49e", ridgeMid = "#4a9270", mist = "#dcf0e0", mist2 = "#ecf6e6",
      water = rp("#c4f2e4 #64ccc4 #3a9fac #2c748c #1c4c64"), ground = rp("#d8d488 #b0b060 #868a4a #5e643a #3c422c"), groundFar = "#bcc884", sedgeGround = rp("#b8d47c #8cb45a #689248 #4a6c3c #30482c"), mossGround = rp("#b0d078 #84b058 #608c48 #446a3c #2c482c"),
      foliage = rp("#b4e07c #74b858 #4a8c4c #326644 #1e4032"), foliage2 = rp("#c8ea94 #8ec464 #609c50 #427244 #2a4a34"), willow = rp("#ccec9a #94cc74 #64a45c #44784a #2c4e38"), willowBark = rp("#c4a484 #98785e #725646 #503a34 #322526"),
      wall2 = rp("#8ce4dc #48bcc0 #328e9c #266874 #18424e"), plaster = rp("#fdf6e0 #f2e2c0 #d2c09c #a49478 #6a5e50"), timber = rp("#bc9874 #927054 #6c503e #4a3630 #2e2222"), roof2 = rp("#ffb090 #f07c60 #c4564c #8c3c40 #562630"), awnA = rp("#ff9c8c #fa5c60 #c83c52 #902a44 #581a2e"),
      road = rp("#f4e6c8 #dac8a2 #b4a080 #8a7664 #5a4c46"), stone = rp("#eae2cc #c6bca2 #9c9484 #726c66 #4a484a"), shadow = "#6e744c", shadowRoad = "#98887a" })
  end,
  mid = function(T) palms(T, { { 36, T.HZ - 8, 20 }, { 68, T.HZ - 8, 15 }, { 284, T.HZ - 8, 17 }, { 404, T.HZ - 8, 20 }, { 436, T.HZ - 8, 15 } }) end })

REGIONS.rainforest_rainroot = also(andes, { opts = { noSun = true }, haze = "#c8dce4",
  pal = function(L, rp)
    set(L, { sky = { "#6d9fcc", "#8fb8da", "#b2d0e4", "#d0e2e8", "#e6eee6" }, cloud = { top = "#f4f8f6", under = "#bcd2e0" }, hillFar = "#7fa8a4", hillMid = "#4a8a72", hillMidShade = "#3c7664", ridgeFar = "#6a9896", ridgeMid = "#38705e", mist = "#dce8ea", mist2 = "#ecf2ee",
      ground = rp("#a89a72 #847650 #655a40 #484032 #2e2a24"), groundFar = "#7c9c70", soil = rp("#94765e #725846 #564036 #3c2c2a #261c1c"), duff = "#5e5a40", litter = rp("#d8b0f0 #a884d0 #805ca8 #5a3e7c #382850"),
      road = rp("#d8d2da #b3acb9 #8f8899 #6b6579 #494459"), stone = rp("#cdc7d4 #a19bae #7e788f #5c576f #3f3b52"), plaster = rp("#f6e2bc #ddbd8c #b8946a #876654 #54403e"), wall2 = rp("#e6b48c #c98a64 #a2664c #74463c #482c2c"),
      roof = rp("#ecdca0 #cbb572 #a18a54 #746142 #4b3d2e"), roof2 = rp("#dcc48c #b49a62 #8c7549 #64523a #403429"), awnA = rp("#ff8f7c #e0394a #ac2a48 #781f40 #48142c"), accent = rp("#7fd4e8 #3298c4 #27729c #1f5376 #15334c"),
      foliage2 = rp("#dcc2fa #ae8ae2 #8562bc #5e4592 #3c2c62"), shadow = "#474636", shadowRoad = "#706a80" })
  end,
  mid = function(T) local HZ = T.HZ
    local rock, snow = { "#a9b2d2", "#8f99c0", "#737ea8" }, { "#fbfcfe", "#c6d4ee" }
    peak(T, 60, 50, 70, HZ - 6, rock, 14, snow, 41) peak(T, 306, 40, 84, HZ - 6, rock, 22, snow, 43) peak(T, 430, 56, 60, HZ - 6, rock, 13, snow, 44)
    terraces(T, 232, 380, HZ - 26, HZ - 4, 2) terraces(T, 60, 190, HZ - 20, HZ - 4, 5) mist(T, HZ - 30, HZ - 24, "#e4eef2", .42) mist(T, HZ - 14, HZ - 11, "#e4eef2", .25) end })

REGIONS.mountain_rainroot = also(andes, { haze = "#cfe0ea",
  pal = function(L, rp)
    set(L, { sky = { "#4f8fd0", "#74abdf", "#a0c9ea", "#c9e1ee", "#e8f0ea" }, cloud = { top = "#fafcfe", under = "#c4dcf0" }, hillFar = "#94a68e", hillMid = "#a4a868", hillMidShade = "#8c9058", ridgeFar = "#7f9a86", ridgeMid = "#6c8460",
      peakFar = rp("#b9bcdc #9aa0c8 #828ab6 #6a72a0 #585e8a"), peak = rp("#c0b2c0 #a08fa4 #806f8a #61536e #463c52"),
      ground = rp("#dccf88 #b9ab62 #93874c #6c643e #484430"), groundFar = "#c4c088", mossGround = rp("#c4c878 #a2aa58 #7e8848 #5e683c #40482e"), road = rp("#d8d2da #b3acb9 #8f8899 #6b6579 #494459"), stone = rp("#cdc7d4 #a19bae #7e788f #5c576f #3f3b52"),
      plaster = rp("#f6e2bc #ddbd8c #b8946a #876654 #54403e"), wall2 = rp("#e6b48c #c98a64 #a2664c #74463c #482c2c"), roof = rp("#ecdca0 #cbb572 #a18a54 #746142 #4b3d2e"), roof2 = rp("#dcc48c #b49a62 #8c7549 #64523a #403429"),
      awnA = rp("#ff8f7c #e0394a #ac2a48 #781f40 #48142c"), accent = rp("#7fd4e8 #3298c4 #27729c #1f5376 #15334c"), foliage = rp("#e2dc86 #b8ae56 #8c8444 #62603a #3e402c"), foliage2 = rp("#a6cc8c #74a468 #52805a #3a5e4e #263f3a"), shadow = "#7c7650", shadowRoad = "#7a7488" })
  end,
  mid = function(T) terraces(T, 262, 420, T.HZ - 30, T.HZ - 2, 2) terraces(T, 50, 190, T.HZ - 24, T.HZ - 2, 5) end, front = andes.front })

return REGIONS
