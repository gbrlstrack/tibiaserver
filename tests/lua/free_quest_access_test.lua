-- Run from repository root with the Lua test runner. No database or game needed.
dofile('data-global/lib/core/storages.lua')
configKeys = { FREE_QUEST_STAGE = 1, TOGGLE_FREE_QUEST = 2 }
local enabled, queue, events = true, {}, {}
configManager = {
 getNumber = function() return 3 end,
 getBoolean = function() return enabled end,
}
MESSAGE_LOOK, MESSAGE_EVENT_ADVANCE, CONST_ME_TELEPORT = 1, 2, 3
logger = { warn = function(message) error(message) end }
SoulWarQuest = { apparitionNames = { 'test-apparition' }, requiredCountPerApparition = 25 }
local function scope()
 local values = {}
 return { get = function(_, k) return values[k] end, set = function(_, k, v) values[k] = v end }
end
local function player()
 local p = { stores = {}, scopes = {}, messages = 0 }
 function p:getId() return 1 end
 function p:getPlayer() return self end
 function p:getStorageValue(k) assert(type(k) == 'number'); return self.stores[k] or -1 end
 function p:setStorageValue(k, v) assert(type(k) == 'number'); self.stores[k] = v end
 function p:sendTextMessage() self.messages = self.messages + 1 end
 function p:addOutfit() end
 function p:kv() return self end
 function p:scoped(name) self.scopes[name] = self.scopes[name] or scope(); return self.scopes[name] end
 function p:soulWarQuestKV() return self:scoped('soul-war') end
 function p:pulsatingEnergyKV() return self:scoped('pulsating-energy') end
 function p:teleportTo(pos) self.position = pos end
 function p:getPosition() return self.position end
 return p
end
local current
Player = function() return current end
CreatureEvent = function(name)
 local e = { register = function(self) events[name] = self end }
 return e
end
function addEvent(fn, delay, ...) queue[#queue+1] = {fn, {...}} end
local function drain()
 local steps = 0
 while #queue > 0 do
  steps = steps + 1; assert(steps < 1000)
  local event = table.remove(queue, 1); event[1](unpack(event[2]))
 end
end
dofile('data-global/scripts/creaturescripts/customs/freequests.lua')
local function login(p) current = p; assert(events.FreeQuests.onLogin(p)); drain() end
local old = player(); old.stores[Storage.FreeQuests] = 3002
local sw = old:soulWarQuestKV(); sw:set('hazardous-phantom-death', 40); sw:set('test-apparition', 99)
old.stores[Storage.Quest.U11_80.TheSecretLibrary.MoTA.FinalBasin] = 2
local dd = Storage.Quest.U11_50.DangerousDepths.Access
old.stores[dd.LavaPumpWarzoneIV] = 30
old.stores[dd.TimerWarzoneIV] = os.time() + 50000
login(old)
assert(old:getStorageValue(Storage.FreeQuests) == 3003)
assert(old:scoped('free-quests'):get('dangerous-depths-access'))
assert(sw:get('hazardous-phantom-death') == 40 and sw:get('test-apparition') == 99)
assert(old:getStorageValue(Storage.Quest.U11_80.TheSecretLibrary.MoTA.FinalBasin) == 2)
assert(old:getStorageValue(dd.LavaPumpWarzoneIV) == 30)
assert(old:getStorageValue(dd.TimerWarzoneIV) > os.time())
assert(old:scoped('hazard.gnomprona-gardens'):get('max-level') == nil)
local fresh = player(); login(fresh)
local expected = {
 {Storage.Kilmaresh.Sixth.Favor, 12},
 {Storage.Quest.U11_80.TheSecretLibrary.MoTA.FinalBasin, 1},
 {Storage.Quest.U11_80.TheSecretLibrary.MoTA.SkullSample, 1},
 {Storage.Quest.U11_80.TheSecretLibrary.SmallIslands.BoatStages, 3},
 {Storage.Quest.U11_80.TheSecretLibrary.Darashia.ColorPuzzle, 1},
 {Storage.Quest.U11_02.ForgottenKnowledge.PlantCounter, 5},
 {Storage.Quest.U11_02.ForgottenKnowledge.BirdCounter, 3},
 {Storage.Quest.U11_02.ForgottenKnowledge.BabyDragon, 1},
 {Storage.Quest.U11_02.ForgottenKnowledge.GoldenServantCounter, 5},
 {Storage.Quest.U11_02.ForgottenKnowledge.DiamondServantCounter, 5},
 {Storage.Quest.U12_00.TheDreamCourts.TheSevenKeys.MushRoom, 2},
 {Storage.Quest.U12_00.TheDreamCourts.TheSevenKeys.SequenceSkulls, 3},
 {Storage.Quest.U8_2.TheInquisitionQuest.EnterTeleport, 6},
 {Storage.Quest.U12_90.PrimalOrdeal.Bosses.MagmaBubbleKilled, 1},
}
for _, e in ipairs(expected) do assert(fresh:getStorageValue(e[1]) == e[2]) end
local count = fresh.messages; login(fresh); assert(fresh.messages == count)
enabled = false; local disabled = player(); login(disabled); assert(next(disabled.stores) == nil)
print('PASS: fresh/old revision, idempotence, toggle, progress/cooldown preservation and normal Hazards')
-- Exercise the real Warzone entrance for all three areas and expired timers.
local posMeta = { __eq = function(a,b) return a.x==b.x and a.y==b.y and a.z==b.z end }
function Position(x,y,z)
 if type(x)=='table' then x,y,z=x.x,x.y,x.z end
 return setmetatable({x=x,y=y,z=z,sendMagicEffect=function() end},posMeta)
end
local movement
MoveEvent = function() movement = {type=function() end, aid=function() end, register=function() end}; return movement end
dofile('data-global/scripts/quests/dangerous_depth/movements_warzone_entrance.lua')
local cases = {
 {Position(33829,32128,14),Position(33367,32307,15)},
 {Position(33777,32192,14),Position(33208,32119,15)},
 {Position(33827,32172,14),Position(33534,32184,15)},
}
enabled = true
for _, c in ipairs(cases) do
 local item = {getPosition=function() return c[1] end}
 for attempt=1,2 do
  fresh.position = c[1]
  assert(movement.onStepIn(fresh,item,c[1],Position(c[1].x,c[1].y+1,c[1].z)))
  assert(fresh.position == c[2])
 end
end
-- With the toggle off, consumed pump permissions must block normal entry again.
enabled = false; fresh.stores[dd.LavaPumpWarzoneVI] = 0; fresh.stores[dd.TimerWarzoneVI] = -1
local c=cases[1]; local from=Position(c[1].x,c[1].y+1,c[1].z)
movement.onStepIn(fresh,{getPosition=function() return c[1] end},c[1],from)
assert(fresh.position ~= c[2])
print('PASS: all three Warzones allow repeated free entry; toggle off retains normal gate')
-- Execute actual MoTA doors and the three-gem passage using the login output.
local action
Action = function() action = {aid=function() end, register=function() end}; return action end
Tile = function() return {getTopCreature=function() return nil end} end
local transformCount = 0
local function door(pos)
 return {itemid=9558, getPosition=function() return pos end,
 transform=function() transformCount=transformCount+1 end}
end
dofile('data-global/scripts/quests/the_secret_library_quest/bursting_at_the_seams_museum/actions_doors.lua')
for _, pos in ipairs({Position(33246,32122,8),Position(33208,32071,8),Position(33208,32074,8),Position(33341,32117,10),Position(33344,32120,10)}) do
 fresh.position=Position(1,1,1)
 assert(action.onUse(fresh,door(pos),fresh.position,nil,pos))
 assert(fresh.position==pos)
end
assert(transformCount==5)
function fresh:isPlayer() return true end
current=fresh
dofile('data-global/scripts/quests/the_secret_library_quest/bursting_at_the_seams_museum/movements_teleportTo.lua')
local marker=Position(5,5,5); fresh.position=marker
assert(movement.onStepIn(fresh,{actionid=4906},marker,Position(6,6,6)))
assert(fresh.position==marker, 'Three-gem passage rejected free access')
print('PASS: all five actual MoTA doors and the three-gem passage accept a new player')
