-- Just enough of the drawing program's API for the scene scripts to run in plain Lua 5.4: pictures are kept in memory and written as raw RGBA.
-- Globals set by build.py: SRC (the repo that holds aseprite-source), OUT (folder for the raw files), PATCH (function(text, file) -> text, or nil).
ColorMode = { RGB = 0 }
local pc = {}
function pc.rgba(r, g, b, a) return r | g << 8 | b << 16 | (a or 255) << 24 end
function pc.rgbaR(v) return v & 255 end
function pc.rgbaG(v) return v >> 8 & 255 end
function pc.rgbaB(v) return v >> 16 & 255 end
function pc.rgbaA(v) return v >> 24 & 255 end
app = { pixelColor = pc, params = {}, fs = { makeAllDirectories = function() end, filePath = function(p) return p end } }
function Point(x, y) return { x = x, y = y } end
local Img = {}
Img.__index = Img
function Image(w, h) return setmetatable({ width = w, height = h, d = {} }, Img) end
function Img:clear(v) for i = 0, self.width * self.height - 1 do self.d[i] = v end end
function Img:putPixel(x, y, v) if x >= 0 and y >= 0 and x < self.width and y < self.height then self.d[y * self.width + x] = v end end
Img.drawPixel = Img.putPixel
function Img:getPixel(x, y) return self.d[y * self.width + x] or 0 end
function Img:drawImage(o, p) for y = 0, o.height - 1 do for x = 0, o.width - 1 do local v = o:getPixel(x, y) if v >> 24 > 0 then self:putPixel(p.x + x, p.y + y, v) end end end end
function Sprite(w, h)
  local s = { cels = { {} } }
  function s:close() end
  function s:saveAs() end
  function s:saveCopyAs(path)
    local im, t = self.cels[1].image, {}
    for i = 0, im.width * im.height - 1 do t[#t + 1] = string.pack("<I4", im.d[i] or 0) end
    local f = assert(io.open(OUT .. "/" .. path:match("[^/]+$") .. ".raw", "wb"))
    f:write(string.pack("<I4I4", im.width, im.height), table.concat(t)) f:close()
  end
  return s
end
local home = "/home/user/gnome-venture/"
local open = io.open
function io.open(p, m) return open(m == "w" and "/dev/null" or p, m) end   -- layout notes a script writes beside its picture are not wanted
function dofile(p)
  p = p:gsub(home:gsub("%-", "%%-"), SRC .. "/")
  local f = assert(io.open(p)) local s = f:read("a") f:close()
  if PATCH then s = PATCH(s, p:match("aseprite%-source/v3/(.*)$") or p) end
  return assert(load(s, "@" .. p))()
end
print = function() end
