-- Puts a region into the scene scripts as they are read: PATCH(text, file) for REGION (one row of regions.lua). Every anchor must be found, or it stops.
local function swap(s, a, b, must)
  local i, j = s:find(a, 1, true)
  if not i then assert(must == false, "anchor not found: " .. a) return s end
  return s:sub(1, i - 1) .. b .. s:sub(j + 1)
end
function PATCH(s, file)
  local frame, market = file:match("_frame%.lua$"), file:match("pilot%-market%.lua$")
  if frame or market then
    s = swap(s, "local W, H, HZ, VX = 480, 270, 112, 240", "local W, H, HZ, VX = 480, 270, 112, 240\n  if REGION.pal then REGION.pal(L, rp) end L.tile = L.tile or L.roof")
    -- the far country: painted over the scene's own sky and hills, before the ground
    local tools = "c = c, L = L, HP = HP, W = W, H = H, HZ = HZ, rp = rp, px = px, rect = rect, poly = poly, fill = fill, part = part, hline = hline, vline = vline, hash = hash, courses = courses"
    if frame then
      s = swap(s, "local groundCol = {}", "local T = { " .. tools .. ", line = line, mix = mix, crown = crown, tree = tree, o = o }\n"
        .. "  T.far = function() setDepth(1) for i, tx in ipairs(o.farTrees or { 24, 52, 196, 290, 318, 352, 440 }) do if i % 2 == 0 then tree(tx, HZ, 18, i, true) end end setDepth(0) end\n"
        .. "  if REGION.back then REGION.back(T) end\n  local groundCol = {}")
      if REGION.front then s = swap(s, "if not o.noRoad then drawRoad(", "setDepth(2) REGION.front(T) setDepth(0)\n  if not o.noRoad then drawRoad(") end
      if REGION.mid then s = swap(s, "if o.beforeMid then o.beforeMid() end", "if REGION.mid then REGION.mid{ " .. tools .. ", mix = mix } end\n  if o.beforeMid then o.beforeMid() end") end
      if REGION.opts then local t = "" for k, v in pairs(REGION.opts) do t = t .. " o." .. k .. " = " .. tostring(v) end s = swap(s, "local W, H, HZ, VX = 480", t .. " local W, H, HZ, VX = 480") end
      if REGION.haze then s = s:gsub('local HAZE = "#%x+"', 'local HAZE = "' .. REGION.haze .. '"') end
      if REGION.roof then s = swap(s, "function F_thatch(m, r, y0, cx)", "function F_thatch(m, r, y0, cx)\n    if r == L.tile or r == L.roof2 then return REGION.roof({ px = px, hash = hash }, m, r, y0) end") end
    else
      s = swap(s, "local midM = c:terrain(fMid, L.hillMid, HZ)", "local midM = c:terrain(fMid, L.hillMid, HZ)\nlocal function mix(a, b, t) local function p(h, i) return tonumber(h:sub(i, i + 1), 16) end local r = '#' for i = 2, 6, 2 do r = r .. string.format('%02x', floor(p(a, i) + (p(b, i) - p(a, i)) * t + .5)) end return r end\nlocal T = { " .. tools .. ", mix = mix, far = function() end }\nif REGION.back then REGION.back(T) end")
      s = swap(s, "local rr = o.roof or L.roof", "local rr = (not o.roof or o.roof == L.roof) and L.tile or o.roof")
      s = swap(s, "x1 - 7, top - rh // 2)", "x1 - 7, top - 1)")   -- the chimney comes down to its roof
      if REGION.roof then s = swap(s, 'if L.roofTex == "thatch" then\n      roofM:each', 'if rr == L.tile or rr == L.roof2 then REGION.roof({ px = px, hash = hash }, roofM, rr, top - rh)\n    elseif L.roofTex == "thatch" then\n      roofM:each') end
      if REGION.wall then s = swap(s, 'if L.wallStyle == "timber" then', "if wh >= 26 then REGION.wall({ L = L, px = px, rect = rect, fill = fill, hline = hline, hash = hash, courses = courses }, o, wallM)\n  elseif L.wallStyle == \"timber\" then") end
    end
    s = s:gsub("local rr = b%.roof or L%.roof%f[%W]", "local rr = (not b.roof or b.roof == L.roof) and L.tile or b.roof")
    if REGION.wall and frame then
      local W0 = "if not b.noFrame then"
      s = swap(s, W0, "if REGION.wall and wh >= 26 then REGION.wall({ L = L, px = px, rect = rect, fill = fill, hline = hline, hash = hash, courses = courses }, b, wallM) elseif not b.noFrame then", frame)
    end
    if REGION.flags then
      local list = {} for i, k in ipairs(REGION.flags) do list[i] = "L." .. k end
      s = s:gsub("local cols = { L%.awnA, L%.awnB[^}]*}", "local cols = { " .. table.concat(list, ", ") .. " }")
      s = s:gsub("cols%[i %% 4 %+ 1%]", "cols[i %% #cols + 1]")
    end
    if REGION.picado then   -- cut paper flags: square, a scalloped foot, a cut-out heart
      s = s:gsub("local tri = poly{ { x, y }, { x %+ 8, y }, { x %+ 4, y %+ 7 } }", "local tri = rect(x, y, x + 8, y + 6) tri:each(function(xx, yy) if yy == y + 6 and (xx - x) %% 3 == 2 or yy == y + 3 and (xx - x) %% 4 == 2 then tri:cut(rect(xx, yy, xx, yy)) end end)")
    end
  elseif file:match("inn%.lua$") then   -- the big roof is a roof, not straw
    local a, b = s:find("local function inn()", 1, true), s:find("-- upper floor", 1, true)
    if a and b then s = s:sub(1, a) .. s:sub(a + 1, b):gsub("L%.roof%f[%W]", "L.tile") .. s:sub(b + 1) end
    if REGION.upper then s = swap(s, "-- jetty beam with joist ends", "REGION.upper({ L = L, px = px, rect = rect, fill = fill, part = part, hline = hline, hash = hash, courses = F.courses }, upper, UX0, UTOP, UX1, GTOP)\n  -- jetty beam with joist ends") end
  elseif file:match("mill%.lua$") then
    s = swap(s, "part(cap, L.roof", "part(cap, L.tile", false)
  end
  return s
end
