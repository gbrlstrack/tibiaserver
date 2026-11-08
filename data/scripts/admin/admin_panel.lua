-- Administrative UI discovery only. Commands still execute through normal speech.
local protocol = { opcode = 173, version = 1, pageSize = 20, creaturePageSize = 100, maxResponse = 6000 }
local buckets = {}
local excluded = { ['/paineladm'] = true, ['!paineladm'] = true }

-- The request schema is deliberately a flat JSON object with ASCII identifiers.
-- No eval, arbitrary JSON dependency, nested values or escaped identifiers.
function protocol.decodeRequest(buffer)
	if type(buffer) ~= 'string' or #buffer > 512 then return nil end
	local pos, fields = 1, {}
	local function skip() local _, finish = buffer:find('^[ \t\r\n]*', pos); pos = (finish or pos - 1) + 1 end
	local function quoted()
		local start, finish, value = buffer:find('^"([%w_:/%-]*)"', pos)
		if not start then return nil end
		pos = finish + 1
		return value
	end
	skip()
	if buffer:sub(pos, pos) ~= '{' then return nil end
	pos = pos + 1
	while true do
		skip()
		if buffer:sub(pos, pos) == '}' then pos = pos + 1; break end
		local key = quoted()
		if not key or fields[key] ~= nil then return nil end
		skip()
		if buffer:sub(pos, pos) ~= ':' then return nil end
		pos = pos + 1; skip()
		local value
		if buffer:sub(pos, pos) == '"' then value = quoted()
		else
			local start, finish, number = buffer:find('^(%d+)', pos)
			if start then
				if #number > 1 and number:sub(1, 1) == '0' then return nil end
				value = tonumber(number); pos = finish + 1
			end
		end
		if value == nil then return nil end
		fields[key] = value
		skip()
		local separator = buffer:sub(pos, pos)
		if separator == '}' then pos = pos + 1; break end
		if separator ~= ',' then return nil end
		pos = pos + 1; skip()
		if buffer:sub(pos, pos) == '}' then return nil end
	end
	skip()
	if pos <= #buffer then return nil end
	local keys = { version = true, requestId = true, kind = true, page = true, pageSize = true }
	for key in pairs(fields) do if not keys[key] then return nil end end
	local pageSize = fields.kind == 'creatures' and protocol.creaturePageSize or protocol.pageSize
	if fields.version ~= 1 or (fields.kind ~= 'catalog' and fields.kind ~= 'creatures') or type(fields.requestId) ~= 'string'
		or #fields.requestId == 0 or #fields.requestId > 64 or type(fields.page) ~= 'number'
		or fields.page < 1 or fields.page > 10000 or (fields.pageSize ~= nil and fields.pageSize ~= pageSize) then return nil end
	return fields
end

local function quote(value)
	return '"' .. tostring(value):gsub('[%z\1-\31\\"]', function(char)
		if char == '"' then return '\\"' end
		if char == '\\' then return '\\\\' end
		return string.format('\\u%04x', char:byte())
	end) .. '"'
end

function protocol.catalog(player)
	local group = player:getGroup()
	local groupId = group:getId()
	local actions = {}
	if groupId < 2 then return actions end
	for _, action in pairs(Game.getTalkActions()) do
		local minimum = action:getGroupType()
		if minimum >= 2 and minimum <= groupId then
			local aliases = {}
			for alias in action:getName():gmatch('[^,]+') do
				alias = alias:match('^%s*(.-)%s*$')
				if alias ~= '' and not excluded[alias] then aliases[#aliases + 1] = alias end
			end
			if #aliases > 0 then
				actions[#actions + 1] = { id = aliases[1], words = aliases[1], aliases = aliases,
					description = action:getDescription(), minGroup = minimum }
			end
		end
	end
	table.sort(actions, function(a, b) return a.id < b.id end)
	return actions
end

function protocol.creatures(player)
	local allowed = false
	for _, action in ipairs(protocol.catalog(player)) do
		for _, alias in ipairs(action.aliases) do if alias == '/m' then allowed = true end end
	end
	local names, seen = {}, {}
	if allowed then
		for _, monsterType in pairs(Game.getMonsterTypes()) do
			local name = monsterType:name()
			if type(name) == 'string' and name ~= '' and not seen[name] then
				names[#names + 1], seen[name] = name, true
			end
		end
	end
	table.sort(names)
	return names, allowed
end

function protocol.respond(player, request)
	local group = player:getGroup()
	local allowed = group:getId() >= 2
	local actions = protocol.catalog(player)
	local pageSize = protocol.pageSize
	local isCreatures = request.kind == 'creatures'
	if isCreatures then actions, allowed = protocol.creatures(player); pageSize = protocol.creaturePageSize end
	local pages = math.max(1, math.ceil(#actions / pageSize))
	if request.page > pages then return false end
	local encoded = {}
	for index = (request.page - 1) * pageSize + 1, math.min(request.page * pageSize, #actions) do
		if isCreatures then encoded[#encoded + 1] = quote(actions[index])
		else
			local action, aliases = actions[index], {}
			for _, alias in ipairs(action.aliases) do aliases[#aliases + 1] = quote(alias) end
			encoded[#encoded + 1] = '{"id":' .. quote(action.id) .. ',"words":' .. quote(action.words)
				.. ',"aliases":[' .. table.concat(aliases, ',') .. '],"description":' .. quote(action.description)
				.. ',"minGroup":' .. action.minGroup .. '}'
		end
	end
	local response = '{"version":1,"kind":' .. quote(request.kind) .. ',"requestId":' .. quote(request.requestId)
		.. ',"allowed":' .. tostring(allowed) .. ',"groupId":' .. group:getId() .. ',"groupName":' .. quote(group:getName())
		.. ',"page":' .. request.page .. ',"pages":' .. pages .. ',' .. quote(isCreatures and 'creatures' or 'actions')
		.. ':[' .. table.concat(encoded, ',') .. ']}'
	if #response > protocol.maxResponse then return false end -- Fail closed; never send a truncated catalog.
	return player:sendExtendedOpcode(protocol.opcode, response)
end

local function takeRequest(player)
	local id, now = player:getId(), os.time()
	local bucket = buckets[id]
	if not bucket or now ~= bucket.time then bucket = { time = now, count = 0 }; buckets[id] = bucket end
	bucket.count = bucket.count + 1
	return bucket.count <= 20
end

local receive = CreatureEvent('AdminPanelOpcode')
function receive.onExtendedOpcode(player, opcode, buffer)
	if opcode ~= protocol.opcode or not takeRequest(player) then return true end
	local request = protocol.decodeRequest(buffer)
	if request then protocol.respond(player, request) end
	return true
end
receive:register()

local login = CreatureEvent('AdminPanelLogin')
function login.onLogin(player)
	buckets[player:getId()] = nil
	player:registerEvent('AdminPanelOpcode')
	player:registerEvent('AdminPanelLogout')
	return true
end
login:register()

local logout = CreatureEvent('AdminPanelLogout')
function logout.onLogout(player)
	buckets[player:getId()] = nil
	return true
end
logout:register()

local open = TalkAction('/paineladm', '!paineladm')
function open.onSay(player)
	if player:getGroup():getId() >= 2 and takeRequest(player) then
		player:sendExtendedOpcode(protocol.opcode, '{"version":1,"kind":"open","requestId":"open"}')
	end
	return true
end
open:groupType('tutor')
open:register()

return protocol
