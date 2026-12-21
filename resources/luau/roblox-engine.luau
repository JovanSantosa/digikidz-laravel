--!nonstrict
-- Mesin Roblox tiruan untuk penilai Arena. Hanya memuat bagian API yang diajarkan di kelas.
-- Waktu bersifat virtual: tidak ada tidur nyata, harness memajukan jam lewat H.advance().

local realPrint = print
local rawpcall = pcall
local H = {}

local now = 0
local building = false
local resumes = 0
local seq = 0
local queue = {}
local failures = {}
local scriptErrors = {}
local outputLines = {}
local MIN_WAIT = 0.03

local state = setmetatable({}, { __mode = "k" })

local function typeName(v)
	if type(v) == "table" and state[v] then
		return "Instance"
	end
	local mt = type(v) == "table" and getmetatable(v)
	if type(mt) == "table" and mt.__type then
		return mt.__type
	end
	return type(v)
end

----------------------------------------------------------------- tipe data

local Vector3 = { __type = "Vector3" }
Vector3.__index = function(t, k)
	if k == "Magnitude" then
		return math.sqrt(t.X * t.X + t.Y * t.Y + t.Z * t.Z)
	elseif k == "Unit" then
		local m = math.sqrt(t.X * t.X + t.Y * t.Y + t.Z * t.Z)
		if m == 0 then
			return Vector3.new(0, 0, 0)
		end
		return Vector3.new(t.X / m, t.Y / m, t.Z / m)
	end
	return rawget(Vector3, k)
end
function Vector3.new(x, y, z)
	return setmetatable({ X = x or 0, Y = y or 0, Z = z or 0 }, Vector3)
end
Vector3.__add = function(a, b)
	return Vector3.new(a.X + b.X, a.Y + b.Y, a.Z + b.Z)
end
Vector3.__sub = function(a, b)
	return Vector3.new(a.X - b.X, a.Y - b.Y, a.Z - b.Z)
end
Vector3.__mul = function(a, b)
	if type(a) == "number" then
		return Vector3.new(a * b.X, a * b.Y, a * b.Z)
	elseif type(b) == "number" then
		return Vector3.new(a.X * b, a.Y * b, a.Z * b)
	end
	return Vector3.new(a.X * b.X, a.Y * b.Y, a.Z * b.Z)
end
Vector3.__div = function(a, b)
	if type(b) == "number" then
		return Vector3.new(a.X / b, a.Y / b, a.Z / b)
	end
	return Vector3.new(a.X / b.X, a.Y / b.Y, a.Z / b.Z)
end
Vector3.__unm = function(a)
	return Vector3.new(-a.X, -a.Y, -a.Z)
end
Vector3.__eq = function(a, b)
	return a.X == b.X and a.Y == b.Y and a.Z == b.Z
end
Vector3.__tostring = function(a)
	return a.X .. ", " .. a.Y .. ", " .. a.Z
end
function Vector3.Dot(a, b)
	return a.X * b.X + a.Y * b.Y + a.Z * b.Z
end
function Vector3.Cross(a, b)
	return Vector3.new(a.Y * b.Z - a.Z * b.Y, a.Z * b.X - a.X * b.Z, a.X * b.Y - a.Y * b.X)
end
function Vector3.Lerp(a, b, t)
	return a + (b - a) * t
end
Vector3.zero = Vector3.new(0, 0, 0)
Vector3.one = Vector3.new(1, 1, 1)
Vector3.xAxis = Vector3.new(1, 0, 0)
Vector3.yAxis = Vector3.new(0, 1, 0)
Vector3.zAxis = Vector3.new(0, 0, 1)

local Color3 = { __type = "Color3" }
Color3.__index = Color3
function Color3.new(r, g, b)
	return setmetatable({ R = r or 0, G = g or 0, B = b or 0 }, Color3)
end
function Color3.fromRGB(r, g, b)
	return Color3.new((r or 0) / 255, (g or 0) / 255, (b or 0) / 255)
end
Color3.__eq = function(a, b)
	return math.abs(a.R - b.R) < 1e-4 and math.abs(a.G - b.G) < 1e-4 and math.abs(a.B - b.B) < 1e-4
end
Color3.__tostring = function(a)
	return a.R .. ", " .. a.G .. ", " .. a.B
end

local CFrame = { __type = "CFrame" }
CFrame.__index = function(t, k)
	if k == "Position" or k == "p" then
		return rawget(t, "_pos")
	elseif k == "X" or k == "Y" or k == "Z" then
		return rawget(t, "_pos")[k]
	end
	return rawget(CFrame, k)
end
function CFrame.new(x, y, z)
	local pos
	if typeName(x) == "Vector3" then
		pos = x
	else
		pos = Vector3.new(x or 0, y or 0, z or 0)
	end
	return setmetatable({ _pos = pos }, CFrame)
end
CFrame.__mul = function(a, b)
	if typeName(b) == "Vector3" then
		return a._pos + b
	end
	return CFrame.new(a._pos + b._pos)
end
CFrame.__add = function(a, b)
	return CFrame.new(a._pos + b)
end
CFrame.__eq = function(a, b)
	return a._pos == b._pos
end

local BRICK_COLORS = {
	{ "Lime green", 75, 151, 75 }, { "Royal blue", 35, 71, 139 }, { "Bright red", 196, 40, 28 },
	{ "Bright blue", 13, 105, 172 }, { "Bright yellow", 245, 205, 48 }, { "Medium stone grey", 163, 162, 165 },
	{ "White", 242, 243, 243 }, { "Black", 27, 42, 53 }, { "Really red", 255, 0, 0 }, { "Really blue", 0, 0, 255 },
	{ "Bright green", 75, 151, 75 }, { "Dark green", 40, 127, 71 }, { "Earth green", 39, 70, 45 },
	{ "Brown", 124, 92, 70 }, { "Reddish brown", 105, 64, 40 }, { "Hot pink", 255, 102, 204 },
	{ "Bright violet", 107, 50, 124 }, { "Deep orange", 218, 133, 65 }, { "Bright orange", 218, 133, 65 },
	{ "Cyan", 4, 175, 236 }, { "Teal", 18, 238, 212 }, { "Navy blue", 0, 32, 96 }, { "Pastel Blue", 128, 187, 219 },
	{ "Forest green", 52, 142, 64 }, { "Dark stone grey", 99, 95, 98 }, { "Light stone grey", 229, 228, 223 },
	{ "Olive", 193, 190, 66 }, { "Magenta", 170, 0, 170 }, { "Toothpaste", 0, 255, 255 }, { "Pink", 255, 152, 220 },
	{ "Gold", 239, 184, 56 }, { "Sand green", 120, 144, 130 }, { "Camo", 58, 125, 21 }, { "New Yeller", 255, 255, 0 },
}
local BrickColor = { __type = "BrickColor" }
BrickColor.__index = BrickColor
BrickColor.__eq = function(a, b)
	return a.Name == b.Name
end
BrickColor.__tostring = function(a)
	return a.Name
end
local function makeBrick(entry)
	return setmetatable({ Name = entry[1], Color = Color3.fromRGB(entry[2], entry[3], entry[4]) }, BrickColor)
end
local function nearestBrick(color)
	local best, bestD
	for _, e in ipairs(BRICK_COLORS) do
		local dr, dg, db = color.R * 255 - e[2], color.G * 255 - e[3], color.B * 255 - e[4]
		local d = dr * dr + dg * dg + db * db
		if not bestD or d < bestD then
			best, bestD = e, d
		end
	end
	return makeBrick(best)
end
function BrickColor.new(value)
	if type(value) == "string" then
		local wanted = string.lower(value)
		local alias = { red = "bright red", blue = "bright blue", green = "bright green", yellow = "bright yellow" }
		wanted = alias[wanted] or wanted
		for _, e in ipairs(BRICK_COLORS) do
			if string.lower(e[1]) == wanted then
				return makeBrick(e)
			end
		end
		return makeBrick(BRICK_COLORS[6])
	elseif typeName(value) == "Color3" then
		return nearestBrick(value)
	end
	return makeBrick(BRICK_COLORS[6])
end
for _, n in ipairs({ "Red", "Blue", "Green", "Yellow", "White", "Black" }) do
	local target = ({ Red = "Bright red", Blue = "Bright blue", Green = "Bright green", Yellow = "Bright yellow", White = "White", Black = "Black" })[n]
	BrickColor[n] = function()
		return BrickColor.new(target)
	end
end

local Enum = {}
local function enumType(name, items)
	local set = {}
	for i, item in ipairs(items) do
		set[item] = setmetatable({ Name = item, Value = i, EnumType = name }, {
			__tostring = function()
				return "Enum." .. name .. "." .. item
			end,
			__type = "EnumItem",
		})
	end
	Enum[name] = set
end
enumType("Material", {
	"Plastic", "SmoothPlastic", "Neon", "Wood", "WoodPlanks", "Marble", "Slate", "Concrete", "Granite", "Brick",
	"Cobblestone", "Metal", "Grass", "Sand", "Fabric", "Glass", "ForceField", "Ice", "Rock", "Pebble", "Basalt",
	"Asphalt", "Foil", "CorrodedMetal", "DiamondPlate", "Snow", "Mud", "Ground", "Salt", "Sandstone",
})
enumType("PartType", { "Ball", "Block", "Cylinder" })
enumType("NormalId", { "Right", "Top", "Back", "Left", "Bottom", "Front" })

local NumberRange = { new = function(a, b) return { Min = a, Max = b or a } end }
local NumberSequence = { new = function(a) return { Value = a } end }

----------------------------------------------------------------- sinyal

local Signal = {}
Signal.__index = Signal
Signal.__type = "RBXScriptSignal"
local spawnThread, schedule

local function newSignal()
	return setmetatable({ _handlers = {}, _waiters = {} }, Signal)
end
local Connection = {}
Connection.__index = Connection
function Connection.Disconnect(self)
	self.Connected = false
end
function Signal.Connect(self, fn)
	local c = setmetatable({ _fn = fn, Connected = true }, Connection)
	table.insert(self._handlers, c)
	return c
end
function Signal.Once(self, fn)
	local c
	c = self:Connect(function(...)
		c:Disconnect()
		fn(...)
	end)
	return c
end
function Signal.Wait(self)
	table.insert(self._waiters, coroutine.running())
	return coroutine.yield({ signal = true })
end
local function fireSignal(sig, ...)
	if not sig then
		return
	end
	local keep = {}
	for _, c in ipairs(sig._handlers) do
		if c.Connected then
			table.insert(keep, c)
		end
	end
	sig._handlers = keep
	for _, c in ipairs(keep) do
		spawnThread(c._fn, ...)
	end
	local waiters = sig._waiters
	sig._waiters = {}
	for _, co in ipairs(waiters) do
		schedule(co, now, { ... })
	end
end

----------------------------------------------------------------- penjadwal

local function recordError(message)
	table.insert(scriptErrors, tostring(message))
end

local function stepThread(co, args)
	resumes += 1
	if resumes > 200000 then
		error("batas penjadwal terlampaui: ada perulangan yang tidak berhenti", 0)
	end
	local ok, res
	if args then
		ok, res = coroutine.resume(co, table.unpack(args))
	else
		ok, res = coroutine.resume(co)
	end
	if not ok then
		recordError(res)
	elseif coroutine.status(co) == "suspended" and type(res) == "table" and res.wait then
		schedule(co, now + res.wait)
	end
end

function schedule(co, t, args)
	seq += 1
	table.insert(queue, { t = t, seq = seq, co = co, args = args })
end

function spawnThread(fn, ...)
	local co = coroutine.create(fn)
	stepThread(co, { ... })
	return co
end

function H.advance(dt)
	local target = now + dt
	while true do
		local best, bestIndex
		for i, item in ipairs(queue) do
			if item.t <= target and (not best or item.t < best.t or (item.t == best.t and item.seq < best.seq)) then
				best, bestIndex = item, i
			end
		end
		if not best then
			break
		end
		table.remove(queue, bestIndex)
		if best.t > now then
			now = best.t
		end
		stepThread(best.co, best.args)
	end
	now = target
end

local function wait(n)
	local t = math.max(tonumber(n) or MIN_WAIT, MIN_WAIT)
	coroutine.yield({ wait = t })
	return t
end

----------------------------------------------------------------- Instance

local METHODS = {}
local SIGNAL_NAMES = {}
for _, n in ipairs({
	"Touched", "TouchEnded", "MouseClick", "Triggered", "TriggerEnded", "ChildAdded", "ChildRemoved",
	"DescendantAdded", "DescendantRemoving", "Changed", "AncestryChanged", "Destroying", "PlayerAdded",
	"PlayerRemoving", "CharacterAdded", "Died", "AttributeChanged",
}) do
	SIGNAL_NAMES[n] = true
end

local PARENT_CLASS = {
	Model = "Instance", Folder = "Instance", BasePart = "Instance", Part = "BasePart", SpawnLocation = "Part",
	Script = "Instance", LocalScript = "Instance", ModuleScript = "Instance", ClickDetector = "Instance",
	ProximityPrompt = "Instance", PointLight = "Instance", ParticleEmitter = "Instance", ValueBase = "Instance",
	IntValue = "ValueBase", NumberValue = "ValueBase", StringValue = "ValueBase", BoolValue = "ValueBase",
	Humanoid = "Instance", SurfaceGui = "Instance", TextLabel = "Instance", Player = "Instance",
	Workspace = "Model", ReplicatedStorage = "Instance", ServerScriptService = "Instance", Players = "Instance",
	Lighting = "Instance", Debris = "Instance", DataModel = "Instance",
}

local function defaultsFor(class)
	local d = {}
	local chain = {}
	local c = class
	while c do
		table.insert(chain, 1, c)
		c = PARENT_CLASS[c]
	end
	for _, k in ipairs(chain) do
		if k == "BasePart" then
			d.Anchored, d.CanCollide, d.CanTouch, d.CanQuery = false, true, true, true
			d.Transparency, d.Reflectance, d.Locked, d.CastShadow = 0, 0, false, true
			d.Size, d.Position, d.Orientation = Vector3.new(4, 1, 2), Vector3.new(0, 0, 0), Vector3.new(0, 0, 0)
			d.Color, d.Material = Color3.new(0.64, 0.64, 0.64), Enum.Material.Plastic
		elseif k == "SpawnLocation" then
			d.Neutral, d.Duration = true, 0
		elseif k == "Script" or k == "LocalScript" or k == "ModuleScript" then
			d.Disabled, d.Source = false, ""
		elseif k == "ClickDetector" then
			d.MaxActivationDistance = 32
		elseif k == "ProximityPrompt" then
			d.Enabled, d.ActionText, d.ObjectText, d.HoldDuration, d.MaxActivationDistance = true, "Interact", "", 0, 10
		elseif k == "PointLight" then
			d.Enabled, d.Range, d.Brightness, d.Color, d.Shadows = true, 8, 1, Color3.new(1, 1, 1), false
		elseif k == "ParticleEmitter" then
			d.Enabled, d.Rate, d.Texture, d.LightEmission = true, 20, "", 0
		elseif k == "IntValue" or k == "NumberValue" then
			d.Value = 0
		elseif k == "StringValue" then
			d.Value = ""
		elseif k == "BoolValue" then
			d.Value = false
		elseif k == "Humanoid" then
			d.Health, d.MaxHealth, d.WalkSpeed, d.JumpPower, d.DisplayName = 100, 100, 16, 50, ""
		elseif k == "TextLabel" then
			d.Text = ""
		elseif k == "Player" then
			d.UserId = 1
		end
	end
	return d
end

local INSTANCE_MT = { __metatable = "The metatable is locked" }

local function newInstance(class, name)
	if class ~= "Instance" and not PARENT_CLASS[class] then
		error('Unable to create an Instance of type "' .. tostring(class) .. '"', 3)
	end
	local inst = setmetatable({}, INSTANCE_MT)
	state[inst] = {
		class = class,
		name = name or class,
		parent = nil,
		children = {},
		props = defaultsFor(class),
		attrs = {},
		signals = {},
		ran = false,
		destroyed = false,
	}
	return inst
end

local function isA(inst, class)
	local c = state[inst].class
	while c do
		if c == class then
			return true
		end
		c = PARENT_CLASS[c]
	end
	return class == "Instance"
end

local function fullName(inst)
	local parts = {}
	local cur = inst
	while cur and state[cur].class ~= "DataModel" do
		table.insert(parts, 1, state[cur].name)
		cur = state[cur].parent
	end
	return table.concat(parts, ".")
end

local function getSignal(inst, name)
	local S = state[inst]
	local sig = S.signals[name]
	if not sig then
		sig = newSignal()
		S.signals[name] = sig
	end
	return sig
end

local function emit(inst, name, ...)
	fireSignal(state[inst].signals[name], ...)
end

local game_, workspace_, sss_, runScript

local function inWorld(inst)
	local cur = inst
	while cur do
		if cur == workspace_ or cur == sss_ then
			return true
		end
		cur = state[cur].parent
	end
	return false
end

local function descendantsOf(inst, out)
	out = out or {}
	for _, child in ipairs(state[inst].children) do
		table.insert(out, child)
		descendantsOf(child, out)
	end
	return out
end

local function startScripts(inst)
	if building or not inWorld(inst) then
		return
	end
	if isA(inst, "Script") and state[inst].class == "Script" then
		runScript(inst)
	end
	for _, d in ipairs(descendantsOf(inst)) do
		if state[d].class == "Script" then
			runScript(d)
		end
	end
end

local function setParent(inst, parent)
	local S = state[inst]
	if parent ~= nil and state[parent] == nil then
		error("Unable to assign property Parent. Object expected, got " .. typeName(parent), 3)
	end
	if parent ~= nil then
		local cur = parent
		while cur do
			if cur == inst then
				error("Attempt to set " .. S.name .. " as its own parent or descendant", 3)
			end
			cur = state[cur].parent
		end
	end
	local old = S.parent
	if old == parent then
		return
	end
	if old then
		local list = state[old].children
		table.remove(list, table.find(list, inst))
		emit(old, "ChildRemoved", inst)
		local anc = old
		while anc do
			emit(anc, "DescendantRemoving", inst)
			anc = state[anc].parent
		end
	end
	S.parent = parent
	if parent then
		table.insert(state[parent].children, inst)
		emit(parent, "ChildAdded", inst)
		local anc = parent
		while anc do
			emit(anc, "DescendantAdded", inst)
			anc = state[anc].parent
		end
	end
	emit(inst, "AncestryChanged", inst, parent)
	if parent then
		startScripts(inst)
	end
end

local function findChild(inst, name, recursive)
	for _, child in ipairs(state[inst].children) do
		if state[child].name == name then
			return child
		end
	end
	if recursive then
		for _, child in ipairs(state[inst].children) do
			local found = findChild(child, name, true)
			if found then
				return found
			end
		end
	end
	return nil
end

local function cloneInstance(inst)
	local S = state[inst]
	local c = newInstance(S.class, S.name)
	local C = state[c]
	for k, v in pairs(S.props) do
		C.props[k] = v
	end
	for k, v in pairs(S.attrs) do
		C.attrs[k] = v
	end
	for _, child in ipairs(S.children) do
		setParent(cloneInstance(child), c)
	end
	return c
end

local function destroyInstance(inst)
	local S = state[inst]
	if S.destroyed then
		return
	end
	emit(inst, "Destroying")
	for _, child in ipairs(table.clone(S.children)) do
		destroyInstance(child)
	end
	S.destroyed = true
	setParent(inst, nil)
	for _, sig in pairs(S.signals) do
		for _, c in ipairs(sig._handlers) do
			c.Connected = false
		end
	end
end

function METHODS.FindFirstChild(self, name, recursive)
	return findChild(self, name, recursive)
end
function METHODS.FindFirstChildOfClass(self, class)
	for _, child in ipairs(state[self].children) do
		if state[child].class == class then
			return child
		end
	end
	return nil
end
function METHODS.FindFirstChildWhichIsA(self, class)
	for _, child in ipairs(state[self].children) do
		if isA(child, class) then
			return child
		end
	end
	return nil
end
function METHODS.WaitForChild(self, name, timeout)
	local limit = timeout or 5
	local waited = 0
	local found = findChild(self, name, false)
	while not found and waited < limit do
		wait(MIN_WAIT)
		waited += MIN_WAIT
		found = findChild(self, name, false)
	end
	return found
end
function METHODS.GetChildren(self)
	return table.clone(state[self].children)
end
function METHODS.GetDescendants(self)
	return descendantsOf(self)
end
function METHODS.IsA(self, class)
	return isA(self, class)
end
function METHODS.IsDescendantOf(self, other)
	local cur = state[self].parent
	while cur do
		if cur == other then
			return true
		end
		cur = state[cur].parent
	end
	return false
end
function METHODS.Clone(self)
	return cloneInstance(self)
end
function METHODS.Destroy(self)
	destroyInstance(self)
end
function METHODS.ClearAllChildren(self)
	for _, child in ipairs(table.clone(state[self].children)) do
		destroyInstance(child)
	end
end
function METHODS.GetFullName(self)
	return fullName(self)
end
function METHODS.GetAttribute(self, name)
	return state[self].attrs[name]
end
function METHODS.SetAttribute(self, name, value)
	local S = state[self]
	if S.attrs[name] == value then
		return
	end
	S.attrs[name] = value
	emit(self, "AttributeChanged", name)
	emit(self, "Attr:" .. name)
end
function METHODS.GetAttributes(self)
	return table.clone(state[self].attrs)
end
function METHODS.GetAttributeChangedSignal(self, name)
	return getSignal(self, "Attr:" .. name)
end
function METHODS.GetPropertyChangedSignal(self, name)
	return getSignal(self, "Prop:" .. name)
end
function METHODS.GetService(self, name)
	local svc = findChild(self, name, false)
	if not svc then
		error(tostring(name) .. " is not a valid Service name", 2)
	end
	return svc
end
function METHODS.GetPlayers(self)
	local out = {}
	for _, child in ipairs(state[self].children) do
		if state[child].class == "Player" then
			table.insert(out, child)
		end
	end
	return out
end
function METHODS.GetPlayerFromCharacter(self, model)
	for _, p in ipairs(METHODS.GetPlayers(self)) do
		if model ~= nil and state[p].props.Character == model then
			return p
		end
	end
	return nil
end
function METHODS.AddItem(self, item, seconds)
	schedule(coroutine.create(function()
		destroyInstance(item)
	end), now + (seconds or 10))
end
function METHODS.MoveTo(self, position)
	local parts = {}
	for _, d in ipairs(descendantsOf(self)) do
		if isA(d, "BasePart") then
			table.insert(parts, d)
		end
	end
	if #parts == 0 then
		return
	end
	local sum = Vector3.new(0, 0, 0)
	for _, p in ipairs(parts) do
		sum = sum + state[p].props.Position
	end
	local delta = position - sum / #parts
	for _, p in ipairs(parts) do
		state[p].props.Position = state[p].props.Position + delta
	end
end

local VALUE_CLASSES = { IntValue = true, NumberValue = true, StringValue = true, BoolValue = true }

INSTANCE_MT.__index = function(inst, key)
	local S = state[inst]
	if key == "Name" then
		return S.name
	elseif key == "ClassName" then
		return S.class
	elseif key == "Parent" then
		return S.parent
	end
	local method = METHODS[key]
	if method then
		return method
	end
	local v = S.props[key]
	if v ~= nil then
		return v
	end
	if key == "BrickColor" and S.props.Color then
		return nearestBrick(S.props.Color)
	elseif key == "CFrame" and S.props.Position then
		return CFrame.new(S.props.Position)
	elseif key == "Character" or key == "LocalPlayer" then
		return nil
	elseif SIGNAL_NAMES[key] then
		return getSignal(inst, key)
	end
	local child = findChild(inst, key, false)
	if child then
		return child
	end
	error(tostring(key) .. " is not a valid member of " .. S.class .. ' "' .. fullName(inst) .. '"', 2)
end

INSTANCE_MT.__newindex = function(inst, key, value)
	local S = state[inst]
	if key == "Name" then
		S.name = tostring(value)
		return
	elseif key == "Parent" then
		setParent(inst, value)
		return
	elseif key == "ClassName" then
		error("Unable to assign property ClassName. Property is read-only", 2)
	elseif key == "CFrame" then
		S.props.Position = value.Position
		return
	elseif key == "BrickColor" then
		if typeName(value) ~= "BrickColor" then
			error("Unable to assign property BrickColor. BrickColor expected, got " .. typeName(value), 2)
		end
		S.props.Color = value.Color
		emit(inst, "Changed", "BrickColor")
		return
	end
	local cur = S.props[key]
	if cur ~= nil and typeName(cur) ~= typeName(value) then
		error("Unable to assign property " .. tostring(key) .. ". " .. typeName(cur) .. " expected, got " .. typeName(value), 2)
	end
	S.props[key] = value
	if VALUE_CLASSES[S.class] and key == "Value" then
		emit(inst, "Changed", value)
	else
		emit(inst, "Changed", key)
	end
	emit(inst, "Prop:" .. tostring(key))
	if key == "Health" and S.class == "Humanoid" and value <= 0 then
		emit(inst, "Died")
	end
end

INSTANCE_MT.__tostring = function(inst)
	return state[inst].name
end

----------------------------------------------------------------- dunia

local function newService(class)
	local s = newInstance(class)
	state[s].parent = game_
	table.insert(state[game_].children, s)
	return s
end

game_ = newInstance("DataModel", "game")
workspace_ = newService("Workspace")
state[workspace_].name = "Workspace"
local replicated_ = newService("ReplicatedStorage")
sss_ = newService("ServerScriptService")
local players_ = newService("Players")
newService("Lighting")
newService("Debris")

local function buildProps(inst, props)
	local S = state[inst]
	for k, v in pairs(props or {}) do
		if k == "Size" or k == "Position" or k == "Orientation" then
			if type(v) == "table" and type(v[1]) == "number" and type(v[3]) == "number" then
				S.props[k] = Vector3.new(v[1], v[2], v[3])
			elseif type(v) ~= "table" then
				S.props[k] = v
			end
		elseif k == "CFrame" then
			if type(v) == "table" and type(v.pos) == "table" then
				S.props.Position = Vector3.new(v.pos[1], v.pos[2], v.pos[3])
			end
		elseif k == "Color3uint8" or (k == "Color" and type(v) == "table") then
			S.props.Color = Color3.new(v[1], v[2], v[3])
		elseif k == "Material" then
			S.props.Material = Enum.Material[v] or Enum.Material.Plastic
		elseif k ~= "BrickColor" and k ~= "Name" then
			S.props[k] = v
		end
	end
end

local function buildNode(node, parent)
	local known = node.c == "Instance" or PARENT_CLASS[node.c] ~= nil
	local inst = newInstance(known and node.c or "Folder", node.n)
	if not known then
		state[inst].class = node.c
	end
	buildProps(inst, node.p)
	for k, v in pairs(node.a or {}) do
		state[inst].attrs[k] = v
	end
	for _, child in ipairs(node.k or {}) do
		buildNode(child, inst)
	end
	setParent(inst, parent)
	return inst
end

local houseInst

function H.load(data)
	building = true
	for _, node in ipairs(data.rs or {}) do
		buildNode(node, replicated_)
	end
	for _, node in ipairs(data.sss or {}) do
		buildNode(node, sss_)
	end
	for _, node in ipairs(data.ws or {}) do
		local inst = buildNode(node, workspace_)
		houseInst = houseInst or inst
	end
	building = false
end

local function makeEnv(scriptInst)
	local env = {}
	local safeString = table.clone(string)
	safeString.rep = function(s, n, sep)
		if #s * n > 100000 then
			error("string.rep: hasil terlalu besar", 2)
		end
		return string.rep(s, n, sep)
	end
	local function out(...)
		local parts = {}
		for i = 1, select("#", ...) do
			parts[i] = tostring((select(i, ...)))
		end
		if #outputLines < 200 then
			table.insert(outputLines, table.concat(parts, " "))
		end
	end
	local task = {
		wait = wait,
		spawn = function(f, ...)
			if type(f) == "thread" then
				return f
			end
			return spawnThread(f, ...)
		end,
		defer = function(f, ...)
			return spawnThread(f, ...)
		end,
		delay = function(t, f, ...)
			local args = { ... }
			local co = coroutine.create(function()
				f(table.unpack(args))
			end)
			schedule(co, now + (tonumber(t) or 0))
			return co
		end,
	}
	local globals = {
		game = game_, workspace = workspace_, Workspace = workspace_, script = scriptInst,
		Instance = { new = function(class, parent)
			local inst = newInstance(class)
			if parent ~= nil then
				setParent(inst, parent)
			end
			return inst
		end },
		Vector3 = Vector3, Color3 = Color3, CFrame = CFrame, BrickColor = BrickColor, Enum = Enum,
		NumberRange = NumberRange, NumberSequence = NumberSequence,
		math = math, string = safeString, table = table, utf8 = utf8, bit32 = bit32, coroutine = coroutine,
		os = { time = function() return 1700000000 + math.floor(now) end, clock = function() return now end,
			date = os.date },
		pairs = pairs, ipairs = ipairs, next = next, select = select, type = type, typeof = typeName,
		tostring = tostring, tonumber = tonumber, pcall = pcall, xpcall = xpcall, assert = assert, error = error,
		unpack = table.unpack, rawget = rawget, rawset = rawset, rawequal = rawequal, rawlen = rawlen,
		setmetatable = setmetatable, getmetatable = getmetatable,
		print = out, warn = out, wait = wait, task = task,
		tick = function() return 1700000000 + now end, time = function() return now end,
		delay = task.delay, spawn = task.spawn, _G = {}, shared = {},
	}
	for k, v in pairs(globals) do
		env[k] = v
	end
	return env
end

function runScript(inst)
	local S = state[inst]
	if S.ran or S.props.Disabled or S.class ~= "Script" then
		return
	end
	S.ran = true
	local fn, err = loadstring(S.props.Source or "", "=" .. S.name)
	if not fn then
		recordError(err)
		return
	end
	setfenv(fn, makeEnv(inst))
	spawnThread(fn)
end

local character

function H.boot()
	for _, root in ipairs({ sss_, workspace_ }) do
		for _, d in ipairs(descendantsOf(root)) do
			runScript(d)
		end
	end
	local player = newInstance("Player", "Peserta")
	state[player].parent = players_
	table.insert(state[players_].children, player)
	character = newInstance("Model", "Peserta")
	local humanoid = newInstance("Humanoid", "Humanoid")
	setParent(humanoid, character)
	for i, n in ipairs({ "HumanoidRootPart", "Head", "LeftFoot", "RightFoot" }) do
		local part = newInstance("Part", n)
		state[part].props.Position = Vector3.new(0, 3 - i * 0.5, 0)
		setParent(part, character)
	end
	state[player].props.Character = character
	setParent(character, workspace_)
	emit(players_, "PlayerAdded", player)
	emit(player, "CharacterAdded", character)
	H.advance(0.1)
end

----------------------------------------------------------------- harness

function H.house()
	return houseInst
end
function H.replicated()
	return replicated_
end
H.Enum, H.Vector3, H.Color3 = Enum, Vector3, Color3

function H.player()
	return METHODS.GetPlayers(players_)[1]
end
function H.character()
	return character
end
function H.workspace()
	return workspace_
end
function H.newPart(name, parent)
	local p = newInstance("Part", name)
	setParent(p, parent or workspace_)
	return p
end
function H.need(root, name)
	local found = findChild(root, name, true)
	if not found then
		error('Objek "' .. name .. '" tidak ditemukan. Jangan hapus atau ganti nama objek bawaan.', 0)
	end
	return found
end
function H.alive(inst)
	return state[inst].parent ~= nil
end
function H.click(part)
	local detector = METHODS.FindFirstChildOfClass(part, "ClickDetector")
	if not detector or not H.alive(part) then
		return false
	end
	emit(detector, "MouseClick", H.player())
	return true
end
function H.trigger(target)
	local prompt = target
	if state[target].class ~= "ProximityPrompt" then
		prompt = METHODS.FindFirstChildOfClass(target, "ProximityPrompt")
	end
	if not prompt or not state[prompt].props.Enabled or not H.alive(prompt) then
		return false
	end
	emit(prompt, "Triggered", H.player())
	return true
end
function H.touch(a, b)
	if H.alive(a) and state[a].props.CanTouch ~= false then
		emit(a, "Touched", b)
	end
	if H.alive(b) and state[b].props.CanTouch ~= false then
		emit(b, "Touched", a)
	end
end
function H.descendants(inst)
	return descendantsOf(inst)
end
function H.countIn(inst)
	return #state[inst].children
end
function H.check(condition, description)
	if not condition then
		table.insert(failures, description)
	end
end
function H.run(fn)
	local ok, err = rawpcall(fn)
	if not ok then
		table.insert(failures, "Pengujian terhenti: " .. tostring(err))
	end
end
function H.finish(token)
	local note = failures[1]
	if note == nil and #scriptErrors > 0 and H.strict then
		note = scriptErrors[1]
	end
	if note == nil then
		realPrint(token .. "PASS")
	else
		if #scriptErrors > 0 then
			note = note .. " | Error skrip: " .. scriptErrors[1]
		end
		realPrint(token .. "FAIL|" .. string.gsub(note, "[\r\n]+", " "))
	end
end

return H
