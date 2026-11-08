-- Synthetic transport tests; no server/world/database is started.
local events, commands, registry, now = {}, {}, {}, 100
os.time = function() return now end
CreatureEvent = function(name)
	local event = { register = function() end }
	events[name] = event
	return event
end
TalkAction = function(...)
	local action = { groupType = function(self, group) self.group = group end, register = function() end }
	commands[#commands + 1] = action
	return action
end
Game = { getTalkActions = function() return registry end }
local protocol = dofile('data/scripts/admin/admin_panel.lua')
-- Exercise both wire directions using the actual client JSON implementation.
dofile('../CrystalOTC/modules/corelib/json.lua')
local sent, registered = {}, {}
local function player(id, groupId)
	return {
		getId = function() return id end,
		getGroup = function() return {getId = function() return groupId end, getName = function() return 'group "' .. groupId end} end,
		registerEvent = function(_, name) registered[name] = true end,
		sendExtendedOpcode = function(_, opcode, response) assert(opcode == 173); sent[#sent + 1] = response; return true end,
	}
end
local function action(words, minimum, description)
	return { getName = function() return words end, getGroupType = function() return minimum end,
		getDescription = function() return description or '' end }
end
local checks = 0
local function check(value) assert(value); checks = checks + 1 end
local function request(id, page) return '{"version":1,"requestId":"' .. (id or 'adm100-1') .. '","kind":"catalog","page":' .. (page or 1) .. ',"pageSize":20}' end
local valid = protocol.decodeRequest(request())
check(valid and valid.page == 1 and valid.requestId == 'adm100-1')
check(protocol.decodeRequest(json.encode({version = 1, kind = 'catalog', requestId = 'adm100-2', page = 1, pageSize = 20})).requestId == 'adm100-2')
check(protocol.decodeRequest(' \n' .. request() .. ' \t') ~= nil)
for _, bad in ipairs({ '', '[]', '{}', request() .. '{}', request():gsub('"page":1', '"page":0'),
	request():gsub('"page":1', '"page":1.5'), request():gsub('"page":1', '"page":-1'), request():gsub('"page":1', '"page":01'),
	request():gsub('"pageSize":20', '"pageSize":21'), request():gsub('"version":1', '"version":2'),
	request():gsub('"kind":"catalog"', '"kind":"execute"'), request():gsub('"page":1', '"page":{}'),
	request():gsub('"page":1', '"page":1,"page":1'), request():gsub('"page":1', '"page":1,"groupId":6'),
	request():gsub('"page":1', '"page":1,'), request(string.rep('x', 65)), request('bad\\"id'), string.rep(' ', 513) }) do
	check(protocol.decodeRequest(bad) == nil)
end
registry = { action('!commands', 1), action('!position', 3), action('/goto, /go', 4), action('/m', 6), action('/paineladm, !paineladm', 2) }
check(#protocol.catalog(player(1, 1)) == 0)
check(#protocol.catalog(player(2, 2)) == 0)
check(#protocol.catalog(player(3, 3)) == 1)
check(#protocol.catalog(player(4, 4)) == 2)
check(#protocol.catalog(player(5, 5)) == 2)
check(#protocol.catalog(player(6, 6)) == 3)
check(#protocol.catalog(player(7, 7)) == 3)
local gm = protocol.catalog(player(4, 4))
check(gm[1].id == '!position' and gm[2].aliases[2] == '/go' and gm[2].minGroup == 4)
check(protocol.respond(player(1, 1), valid))
check(sent[#sent]:find('"allowed":false', 1, true) and sent[#sent]:find('"actions":[]', 1, true))
check(json.decode(sent[#sent]).allowed == false and #json.decode(sent[#sent]).actions == 0)
check(protocol.respond(player(2, 2), valid))
check(sent[#sent]:find('"allowed":true', 1, true))
registry = {}
for index = 1, 41 do registry[index] = action(string.format('/a%03d', index), 4, 'quote" slash\\ control\n') end
check(protocol.respond(player(4, 4), protocol.decodeRequest(request('page1', 1))))
check(sent[#sent]:find('"pages":3', 1, true) and sent[#sent]:find('/a020', 1, true) and not sent[#sent]:find('/a021', 1, true))
check(sent[#sent]:find('quote\\" slash\\\\ control\\u000a', 1, true))
local decoded = json.decode(sent[#sent])
check(decoded.groupName == 'group "4' and decoded.actions[1].description == 'quote" slash\\ control\n')
check(decoded.requestId == 'page1' and decoded.actions[20].words == '/a020' and decoded.actions[20].minGroup == 4)
check(protocol.respond(player(4, 4), protocol.decodeRequest(request('page3', 3))))
check(sent[#sent]:find('/a041', 1, true) and not sent[#sent]:find('/a040', 1, true))
check(protocol.respond(player(4, 4), protocol.decodeRequest(request('page4', 4))) == false)
local beforeOversize = #sent
registry = { action('/large', 4, string.rep('x', 6000)) }
check(protocol.respond(player(4, 4), valid) == false and #sent == beforeOversize)
registry = { action('/goto', 4) }
local tester = player(77, 7)
check(events.AdminPanelLogin.onLogin(tester) and registered.AdminPanelOpcode and registered.AdminPanelLogout)
local before = #sent
events.AdminPanelOpcode.onExtendedOpcode(tester, 1, request())
events.AdminPanelOpcode.onExtendedOpcode(tester, 173, '{invalid}')
check(#sent == before)
now = now + 1
for index = 1, 20 do events.AdminPanelOpcode.onExtendedOpcode(tester, 173, request('burst-' .. index)) end
check(#sent == before + 20)
events.AdminPanelOpcode.onExtendedOpcode(tester, 173, request('overflow'))
check(#sent == before + 20)
now = now + 1
events.AdminPanelOpcode.onExtendedOpcode(tester, 173, request('new-second'))
check(#sent == before + 21)
check(events.AdminPanelLogout.onLogout(tester))
check(commands[1].group == 'tutor')
commands[1].onSay(player(1, 1))
check(#sent == before + 21)
commands[1].onSay(tester)
check(sent[#sent] == '{"version":1,"kind":"open","requestId":"open"}')
local monsters, creatureReads = {}, 0
Game.getMonsterTypes = function() creatureReads = creatureReads + 1; return monsters end
local function creatureRequest(page, pageSize)
	return protocol.decodeRequest(json.encode({version = 1, kind = 'creatures', requestId = 'creatures-1', page = page, pageSize = pageSize or 100}))
end
check(creatureRequest(1) ~= nil and creatureRequest(1, 20) == nil)
registry = {action('/m', 6)}
check(protocol.respond(player(4, 4), creatureRequest(1)))
decoded = json.decode(sent[#sent])
check(decoded.allowed == false and #decoded.creatures == 0 and creatureReads == 0)
check(protocol.respond(player(1, 1), creatureRequest(1)))
check(json.decode(sent[#sent]).allowed == false and creatureReads == 0)
for index = 1, 201 do
	local name = string.format('Monster %03d', index)
	monsters[name] = {name = function() return name end}
end
monsters.duplicate = {name = function() return 'Monster 001' end}
check(protocol.respond(player(6, 6), creatureRequest(1)))
decoded = json.decode(sent[#sent])
check(decoded.kind == 'creatures' and decoded.allowed and decoded.pages == 3 and #decoded.creatures == 100)
check(decoded.creatures[1] == 'Monster 001' and decoded.creatures[100] == 'Monster 100')
check(protocol.respond(player(7, 7), creatureRequest(3)))
decoded = json.decode(sent[#sent])
check(#decoded.creatures == 1 and decoded.creatures[1] == 'Monster 201')
check(protocol.respond(player(6, 6), creatureRequest(4)) == false)
registry = {} -- Removing/restricting /m revokes this endpoint too.
check(protocol.respond(player(6, 6), creatureRequest(1)))
check(json.decode(sent[#sent]).allowed == false)
registry = {action('/monster, /m', 4)} -- Alias permission comes from the actual registered command.
monsters = { escaped = {name = function() return 'Dragão "boss"\\test' end} }
check(protocol.respond(player(4, 4), creatureRequest(1)))
check(json.decode(sent[#sent]).creatures[1] == 'Dragão "boss"\\test')
print('admin_panel_test: ' .. checks .. ' checks passed')
