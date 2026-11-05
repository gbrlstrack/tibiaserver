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
local clockNow = 2000000000
os.time = function() return clockNow end
local sources = {
 { outbox = 'myaac_payment_outbox', consumer = 'myaac_payment_consumers', exists = true, lastId = '0', reads = 0, acks = 0 },
 { outbox = 'myaac_payment_restitution_outbox', consumer = 'myaac_payment_restitution_consumers', exists = true, lastId = '0', reads = 0, acks = 0 },
 { outbox = 'myaac_payment_compensation_outbox', consumer = 'myaac_payment_compensation_consumers', exists = true, lastId = '0', reads = 0, acks = 0 },
}
local schemaCalls, calls, readOrder = 0, 0, {}
local assertAllCaptured = false
local function findSource(sql, quotedField)
 for _, source in ipairs(sources) do
  if sql:find(quotedField(source), 1, true) then return source end
 end
 error('unexpected SQL in synthetic consumer test')
end
Result = {
 getNumber = function(row, field) return row[field] end,
 getString = function(row, field) return row[field] end,
 free = function() end,
}
db = {
 storeQuery = function(sql)
  if sql:find('information_schema', 1, true) then
   schemaCalls = schemaCalls + 1
   local source = findSource(sql, function(entry) return "'" .. entry.outbox .. "'" end)
   if source.schemaError then error('synthetic schema error') end
   return { tables_count = source.exists and 2 or 0 }
  end
  local source = findSource(sql, function(entry) return '`' .. entry.outbox .. '`' end)
  source.reads = source.reads + 1
  readOrder[#readOrder + 1] = source.outbox
  if source.readError then error('synthetic outbox error') end
  if source.unavailable then return false end
  return { event_id = source.lastId }
 end,
 query = function(sql)
  local source = findSource(sql, function(entry) return '`' .. entry.consumer .. '`' end)
  if source.ackError then error('synthetic cursor error') end
  source.ack = sql; source.acks = source.acks + 1; calls = calls + 1
  return true
 end,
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
  if assertAllCaptured then assert(#readOrder == 3, 'all source ids must be captured before refresh') end
  if self.duringRefresh then self.duringRefresh(); self.duringRefresh = nil end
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
account.active, account.coins, sources[1].lastId = true, 100, '10'
assert(event.onThink())
assert(a.active and b.active and a.coins == 100 and b.coins == 100)
assert(math.abs(a.bonus - 110) < 0.001 and math.abs(b.bonus - 110) < 0.001)
local firstReload = a.reloaded
assert(event.onThink())
assert(a.reloaded == firstReload and math.abs(a.bonus - 110) < 0.001, 'replay must not multiply VIP bonuses')
local previousCalls = calls
b.failed, sources[1].lastId = true, '11'
assert(event.onThink())
assert(calls == previousCalls, 'failed account refresh must not acknowledge the batch')
b.failed = false
assert(event.onThink())
assert(calls == previousCalls + 3 and sources[1].ack:find('11'), 'retry must recover acknowledgement')
local beforeFailedReload = calls
PaymentVipState[a.id] = nil
a.failedReload = true
assert(event.onThink())
assert(calls == beforeFailedReload and PaymentVipState[a.id] == nil, 'failed benefits refresh remains retryable')
a.failedReload = false
assert(event.onThink())
assert(calls == beforeFailedReload + 3 and math.abs(a.bonus - 110) < 0.001, 'failed benefits retry must not duplicate XP')
account.active = false
assert(event.onThink())
assert(not a.active and not b.active and a.bonus == 100 and b.bonus == 100)
assert(a.removals == 1 and b.removals == 1, 'expiry removes benefits on every character')
assert(event.onThink())
assert(a.removals == 1 and b.removals == 1, 'expiry replay is idempotent')
local beforeRefresh = a.refreshes
sources[1].unavailable = true
local beforeOtherAcks = sources[2].acks
assert(event.onThink())
assert(a.refreshes == beforeRefresh + 1, 'outbox errors must not stop periodic refresh')
assert(sources[2].acks == beforeOtherAcks + 1, 'a failed source does not stop another source')
sources[1].unavailable = false
sources[2].readError = true
beforeRefresh = a.refreshes
assert(event.onThink())
assert(a.refreshes == beforeRefresh + 1, 'an outbox exception cannot skip refresh')
sources[2].readError = false
sources[1].ackError = true
beforeOtherAcks = sources[3].acks
assert(event.onThink())
assert(sources[3].acks == beforeOtherAcks + 1, 'a failed cursor write does not block other cursors')
sources[1].ackError = false
-- Each source has an independent exact BIGINT cursor, never tonumber(id).
sources[1].lastId = '9007199254740993'
sources[2].lastId = '18446744073709551614'
sources[3].lastId = '9223372036854775809'
readOrder = {}; assertAllCaptured = true
assert(event.onThink())
assertAllCaptured = false
for _, source in ipairs(sources) do
 assert(source.ack:find(', ' .. source.lastId .. ', ', 1, true), 'BIGINT cursor must retain every digit')
 assert(source.ack:find('GREATEST', 1, true), 'cursor must be monotonic')
end
-- A new event arriving during refresh cannot be included in this tick's ack.
local captured = sources[2].lastId
a.duringRefresh = function() sources[2].lastId = '18446744073709551615' end
assert(event.onThink())
assert(sources[2].ack:find(', ' .. captured .. ', ', 1, true), 'ack only the pre-refresh batch')
assert(event.onThink())
assert(sources[2].ack:find(', 18446744073709551615, ', 1, true), 'next tick acknowledges the newer event')
local previousSourceAcks = sources[2].acks
sources[2].lastId = '1); DROP TABLE accounts; --'
assert(event.onThink())
assert(sources[2].acks == previousSourceAcks, 'malformed cursor cannot enter SQL')
sources[2].lastId = '20'
-- v2 keeps original consumption, without querying absent v3 outboxes each tick.
sources[2].exists, sources[3].exists = false, false
dofile('data/scripts/globalevents/payment_updates.lua')
local beforeSchemaCalls = schemaCalls
assert(event.onThink())
assert(schemaCalls == beforeSchemaCalls + 3, 'all sources are checked once')
local beforeNewReads = sources[2].reads
beforeSchemaCalls = schemaCalls
assert(event.onThink())
assert(schemaCalls == beforeSchemaCalls and sources[2].reads == beforeNewReads, 'missing schemas are cached for 60 seconds')
local beforeLegacyAcks = sources[1].acks
assert(event.onThink())
assert(sources[1].acks == beforeLegacyAcks + 1, 'schema v2 consumption stays functional')
sources[2].exists, sources[3].exists = true, true
clockNow = clockNow + 60
assert(event.onThink())
assert(sources[2].reads == beforeNewReads + 1, 'later migration is discovered without restarting the script')
-- Schema lookup failure in one source must not stop consumption in another.
sources[2].schemaError = true
clockNow = clockNow + 60
beforeLegacyAcks = sources[1].acks
assert(event.onThink())
assert(sources[1].acks == beforeLegacyAcks + 1, 'schema lookup exception is isolated')
sources[2].schemaError = false
for _, source in ipairs(sources) do source.exists = false end
dofile('data/scripts/globalevents/payment_updates.lua')
beforeRefresh = a.refreshes
assert(event.onThink())
assert(a.refreshes == beforeRefresh + 1, 'missing payment schema must not stop legacy balance refresh')
players = { a }
assert(event.onThink())
assert(PaymentVipState[b.id] == nil, 'offline character state is cleaned')
print('Payments Lua tests passed: three outboxes/cursors, exact BIGINT ids, captured batches, failure isolation, schema v2/cache, multi-session coins/VIP, replay and expiry')
