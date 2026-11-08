-- Run from the repository root with LuaJIT; no game or database connection.
local actions = {}
function TalkAction(words)
	local action = {}
	function action:separator() end
	function action:groupType() end
	function action:register() actions[words] = self end
	return action
end
Player = {}
MESSAGE_LOOK, MESSAGE_EVENT_ADVANCE = 1, 2
function FormatNumber(value) return tostring(value) end
function ItemType() return { getWeight = function() return 1 end } end
function string:trim() return self:match('^%s*(.-)%s*$') end
function string:split(separator)
	local result = {}
	for value in (self .. separator):gmatch('(.-)' .. separator) do
		result[#result + 1] = value
	end
	return result
end
function table.contains(values, target)
	for _, value in pairs(values) do if value == target then return true end end
	return false
end

-- Load the production validation helper and feature persistence implementation.
configKeys = setmetatable({}, { __index = function(_, key) return key end })
configManager = { getBoolean = function() return false end, getNumber = function() return 0 end }
dofile('data/libs/functions/functions.lua')
dofile('data/libs/systems/features.lua')
dofile('data/scripts/talkactions/player/bank.lua')
dofile('data/scripts/talkactions/player/auto_loot.lua')
local calls = 0
Bank = {
	balance = function() return 500 end,
	deposit = function(_, amount) calls = calls + 1; assert(amount > 0); return true end,
	withdraw = function(_, amount) calls = calls + 1; assert(amount > 0); return true end,
}
Game = { getNormalizedPlayerName = function(name) return name == 'Receiver' and name end }
local saved = {}
local player = setmetatable({ money = 500, coins = 100 }, { __index = Player })
function player:kv()
	return { scoped = function(_, scope)
		assert(scope == 'features')
		return {
			get = function(_, key) return saved[key] end,
			set = function(_, key, value) saved[key] = value end,
		}
	end }
end
function player:sendCancelMessage(message) self.cancel = message end
function player:sendTextMessage(_, message) self.text = message end
function player:getMoney() return self.money end
function player:getFreeCapacity() return 100 end
function player:getFreeBackpackSlots() return 100 end
function player:transferMoneyTo(name, amount)
	assert(name == 'Receiver' and amount > 0)
	calls = calls + 1
	return true
end
local function say(command, param)
	player.cancel, player.text = nil, nil
	assert(actions[command].onSay(player, command, param or '') == true)
end
for command, param in pairs({ ['!deposit'] = 'all', ['!withdraw'] = '100', ['!transfer'] = 'Receiver, 100' }) do
	say(command, param)
	assert(player.cancel:find('Banking License') and calls == 0)
end
say('!deposit', '100')
assert(player.cancel and calls == 0)
say('!balance')
assert(player.text:find('500') and not player.cancel)

-- Test the real Store catalog, eligibility checks and purchase dispatch.
setmetatable(Player, { __call = function() return player end })
CORE_DIRECTORY = 'data'
dofile('data/libs/systems/hireling.lua')
dofile('data/modules/scripts/gamestore/gamestore.lua')
local offer = assert(GameStore.getOfferById(65004))
assert(offer.name == 'Banking License' and offer.price == 100)
assert(offer.type == GameStore.OfferTypes.OFFER_TYPE_BANKING_LICENSE)
assert(convertType(offer.type) == GameStore.ConverType.SHOW_NONE)
local occurrences = 0
for _, category in ipairs(GameStore.Categories) do
	for _, entry in ipairs(category.offers or {}) do
		if entry.id == offer.id then occurrences = occurrences + 1 end
	end
end
assert(occurrences == 1, 'Store offer ID must be unique')
local alerts = 0
function addPlayerEvent() alerts = alerts + 1 end
function sendUpdatedStoreBalances() end
function player:getVocation() return { getId = function() return 1 end } end
function player:canPayForOffer(price) return self.coins >= price end
function player:makeCoinTransaction(purchase)
	assert(not self:hasFeature(Features.BankingLicense), 'Access granted before payment')
	if self.failPayment then return false end
	assert(self.coins >= purchase.price)
	self.coins = self.coins - purchase.price
	return true
end
function player:showInfoModal() self.paymentError = true end
local message = { getU32 = function() return offer.id end, getByte = function() return 0 end }
assert(player:canBuyOffer(offer).disabled == 0)
player.coins = 99
parseBuyStoreOffer(1, message)
assert(not player:hasFeature(Features.BankingLicense) and player.coins == 99)
player.coins, player.failPayment = 100, true
parseBuyStoreOffer(1, message)
assert(player.paymentError and not player:hasFeature(Features.BankingLicense) and player.coins == 100)
player.failPayment, offer.disabled = false, true
parseBuyStoreOffer(1, message)
assert(not player:hasFeature(Features.BankingLicense) and player.coins == 100)
offer.disabled = nil
parseBuyStoreOffer(1, message)
assert(player:hasFeature(Features.BankingLicense) and player.coins == 0)
assert(player:canBuyOffer(offer).disabled == 1)
player.coins = 100
parseBuyStoreOffer(1, message)
assert(player.coins == 100, 'Duplicate purchase charged coins')
local reconnected = setmetatable({ kv = player.kv }, { __index = Player })
assert(reconnected:hasFeature(Features.BankingLicense), 'License must survive reconnect')
assert(not setmetatable({ kv = function()
	return { scoped = function() return { get = function() return nil end } end }
end }, { __index = Player }):hasFeature(Features.BankingLicense), 'License leaked to another character')

for _, command in ipairs({ '!deposit', '!withdraw', '!transfer' }) do
	for _, amount in ipairs({ '0', '-1', '1.5', 'abc', 'nan', 'inf', '9007199254740992' }) do
		local before = calls
		say(command, command == '!transfer' and ('Receiver, ' .. amount) or amount)
		assert(player.cancel == 'Invalid amount.' and calls == before)
	end
end
say('!deposit', '100')
say('!deposit', 'all')
say('!withdraw', '100')
say('!transfer', 'Receiver, 100')
assert(calls == 4)
player.money = 0
say('!deposit', 'all')
assert(player.cancel == 'Invalid amount.' and calls == 4)

function player:getAutoLootStatus()
	return { hasPouch = self.pouch, enabled = self.pouch, configured = true, acceptedOnly = true, filterCount = 0 }
end
say('!autoloot')
assert(player.cancel:find('Loot Pouch') and not player.text)
player.pouch = true
say('!autoloot')
assert(not player.cancel and player.text:find('Your accepted list is empty'))
player.getAutoLootStatus = false
function player:getItemById(id, deep) assert(id == 23721 and deep); return self.legacyPouch end
say('!autoloot')
assert(player.cancel:find('Loot Pouch'))
player.legacyPouch = {}
say('!autoloot')
assert(not player.cancel and player.text:find('Recompile and restart'))
print('PASS: command access, Store purchase/payment/duplicate checks, persistence and amount validation')
