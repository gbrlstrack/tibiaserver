-- Synthetic Lua orchestration tests. No game connection or database access.
Player = {}
table.contains = function(items, value) for _, entry in ipairs(items) do if entry == value then return true end end return false end
configKeys = { VIP_SYSTEM_ENABLED = 1, XP_DISPLAY_MODE = 2, VIP_BONUS_EXP = 3, WORLD_ID = 4 }
configManager = {
 getBoolean = function() return true end,
 getNumber = function(key) return key == configKeys.WORLD_ID and 7 or 10 end,
}
MESSAGE_ADMINISTRATOR, MESSAGE_EVENT_ADVANCE = 1, 2
CakeQuest = { Keys = { WorldBonusUntil = 1 }, Config = { EXP_BONUS_PERCENT = 10 }, get = function() return 0 end }
local event
GlobalEvent = function()
 event = { interval = function() end, register = function() end }
 return event
end
local schemaExists, outboxAvailable, lastId, ack, calls = true, true, '0', nil, 0
Result = {
 getNumber = function(row, field) return row[field] end,
 getString = function(row, field) return row[field] end,
 free = function() end,
}
db = {
 storeQuery = function(sql)
  if sql:find('information_schema') then return { tables_count = schemaExists and 2 or 0 } end
  if not outboxAvailable then return false end
  return { event_id = lastId }
 end,
 query = function(sql) ack = sql; calls = calls + 1; return true end,
}
local account = { active = false, coins = 0 }
local sharedKv = {}
local function newPlayer(id)
 local p = setmetatable({ id = id, active = false, refreshes = 0, bonus = 100, additions = 0, removals = 0 }, { __index = Player })
 function p:getId() return self.id end
 function p:isVip() return self.active end
 function p:isPremium() return self.active end
 function p:getVipDays() return self.active and 30 or 0 end
 function p:refreshAccount()
  self.refreshes = self.refreshes + 1
  if self.failed then return false end
  self.active, self.coins = account.active, account.coins
  return true
 end
 function p:sendTextMessage(kind)
  if kind == MESSAGE_ADMINISTRATOR then self.removals = self.removals + 1 end
 end
 function p:kv()
  return { scoped = function()
   return { get = function(_, key) return sharedKv[key] end, set = function(_, key, value) sharedKv[key] = value end, remove = function(_, key) sharedKv[key] = nil end }
  end }
 end
 function p:getOutfit() return { lookType = 1 } end
 function p:getFinalBaseRateExperience() return 1 end
 function p:setBaseXpGain(rate) self.bonus = rate end
 function p:reloadData() if self.failedReload then error("synthetic display failure") end self.reloaded = (self.reloaded or 0) + 1 end
 return p
end
local a, b = newPlayer(1), newPlayer(2)
local players = { a, b }
Game = { getPlayers = function() return players end }
dofile('data/libs/systems/vip.lua')
dofile('data/scripts/globalevents/payment_updates.lua')
assert(event.onThink())
assert(a.bonus == 100 and b.bonus == 100)
account.active, account.coins, lastId = true, 100, '10'
assert(event.onThink())
assert(a.active and b.active and a.coins == 100 and b.coins == 100)
assert(math.abs(a.bonus - 110) < 0.001 and math.abs(b.bonus - 110) < 0.001)
local firstReload = a.reloaded
assert(event.onThink())
assert(a.reloaded == firstReload and math.abs(a.bonus - 110) < 0.001, 'replay must not multiply VIP bonuses')
local previousCalls = calls
b.failed, lastId = true, '11'
assert(event.onThink())
assert(calls == previousCalls, 'failed account refresh must not acknowledge the batch')
b.failed = false
assert(event.onThink())
assert(calls == previousCalls + 1 and ack:find('11'), 'retry must recover acknowledgement')
local beforeFailedReload = calls
PaymentVipState[a.id] = nil
a.failedReload = true
assert(event.onThink())
assert(calls == beforeFailedReload and PaymentVipState[a.id] == nil, 'failed benefits refresh remains retryable')
a.failedReload = false
assert(event.onThink())
assert(calls == beforeFailedReload + 1 and math.abs(a.bonus - 110) < 0.001, 'failed benefits retry must not duplicate XP')
account.active = false
assert(event.onThink())
assert(not a.active and not b.active and a.bonus == 100 and b.bonus == 100)
assert(a.removals == 1 and b.removals == 1, 'expiry removes benefits on every character')
assert(event.onThink())
assert(a.removals == 1 and b.removals == 1, 'expiry replay is idempotent')
local beforeRefresh = a.refreshes
outboxAvailable = false
assert(event.onThink())
assert(a.refreshes == beforeRefresh + 1, 'outbox errors must not stop periodic refresh')
schemaExists = false
dofile('data/scripts/globalevents/payment_updates.lua')
beforeRefresh = a.refreshes
assert(event.onThink())
assert(a.refreshes == beforeRefresh + 1, 'missing payment schema must not stop legacy balance refresh')
players = { a }
assert(event.onThink())
assert(PaymentVipState[b.id] == nil, 'offline character state is cleaned')
print('Payments Lua tests passed: multi-session coins/VIP, replay, expiry, failed batch, schema absence')
