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
function ItemType() return { getWeight = function() return 1 end, isStackable = function() return false end } end
CONST_SLOT_FIRST, CONST_SLOT_LAST, CONST_SLOT_BACKPACK, CONST_SLOT_STORE_INBOX = 1, 11, 3, 11
ITEM_ATTRIBUTE_NAME, ITEM_ATTRIBUTE_DESCRIPTION, ITEM_ATTRIBUTE_STORE = 1, 2, 3
INDEX_WHEREEVER, RETURNVALUE_NOERROR = -1, 0
function systemTime() return 123456 end
local function newItem(id, children)
	local item = { id = id, attributes = {}, custom = {}, children = children }
	function item:getId() return self.id end
	function item:setAttribute(key, value) self.attributes[key] = value end
	function item:setCustomAttribute(key, value) self.custom[key] = value end
	function item:getCustomAttribute(key) return self.custom[key] end
	function item:setOwner(owner) self.owner = owner:getGuid() end
	function item:getOwnerId() return self.owner end
	-- The native getContainer binding returns userdata without a Container
	-- metatable. Inventory items already carry the correct metatable instead.
	function item:getContainer() return self.children and newproxy() or false end
	function item:isContainer() return self.children ~= nil end
	function item:getMaxCapacity() return self.capacity or 20 end
	function item:getItems(recursive)
		local result = {}
		for _, child in ipairs(self.children or {}) do
			if not child.removed then
				result[#result + 1] = child
				if recursive and child.children then
					for _, nested in ipairs(child:getItems(true)) do result[#result + 1] = nested end
				end
			end
		end
		return result
	end
	function item:addItemEx(child)
		if self.failDelivery then return 1 end
		self.children[#self.children + 1] = child
		return RETURNVALUE_NOERROR
	end
	function item:remove() self.removed = true end
	return item
end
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
dofile('data/libs/systems/banking_license.lua')
dofile('data/scripts/talkactions/player/bank.lua')
dofile('data/scripts/talkactions/player/auto_loot.lua')
local calls = 0
Bank = {
	balance = function() return 500 end,
	deposit = function(_, amount) calls = calls + 1; assert(amount > 0); return true end,
	withdraw = function(_, amount) calls = calls + 1; assert(amount > 0); return true end,
}
local failCreation = false
Game = {
	getNormalizedPlayerName = function(name) return name == 'Receiver' and name end,
	createItem = function(id) if not failCreation then return newItem(id) end end,
}
local saved = { bankingLicense = true } -- The former virtual entitlement must not grant access.
local inbox = newItem(26052, {})
local player = setmetatable({ money = 500, coins = 100, slots = { [CONST_SLOT_STORE_INBOX] = inbox } }, { __index = Player })
function player:getGuid() return 42 end
function player:getId() return 1 end
function player:getSlotItem(slot) return self.slots[slot] end
function player:getStoreInbox() return self.slots[CONST_SLOT_STORE_INBOX] end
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
assert(convertType(offer.type) == GameStore.ConverType.SHOW_ITEM and offer.itemtype == BankingLicense.itemId)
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
	assert(not self:getBankingLicense(), 'Access granted before payment')
	if self.failPayment then return false end
	assert(self.coins >= purchase.price)
	self.coins = self.coins - purchase.price
	return true
end
-- Delivery happens after the charge; a failed delivery is refunded
function player:refundCoinTransaction(purchase)
	self.coins = self.coins + purchase.price
	return true
end
function player:showInfoModal() self.paymentError = true end
local message = { getU32 = function() return offer.id end, getByte = function() return 0 end }
assert(player:canBuyOffer(offer).disabled == 0)
player.coins = 99
parseBuyStoreOffer(1, message)
assert(not player:getBankingLicense() and player.coins == 99 and #inbox:getItems(true) == 0)
player.coins, player.failPayment = 100, true
parseBuyStoreOffer(1, message)
assert(player.paymentError and not player:getBankingLicense() and player.coins == 100 and #inbox:getItems(true) == 0)
player.failPayment, offer.disabled = false, true
parseBuyStoreOffer(1, message)
assert(not player:getBankingLicense() and player.coins == 100)
offer.disabled = nil
inbox.capacity = 0
parseBuyStoreOffer(1, message)
assert(player.coins == 100 and not player:getBankingLicense())
inbox.capacity, inbox.failDelivery = 20, true
parseBuyStoreOffer(1, message)
assert(player.coins == 100 and not player:getBankingLicense())
inbox.failDelivery, failCreation = false, true
parseBuyStoreOffer(1, message)
assert(player.coins == 100 and not player:getBankingLicense())
failCreation = false
parseBuyStoreOffer(1, message)
local certificate = assert(player:getBankingLicense())
assert(player.coins == 0 and #inbox:getItems(true) == 1)
assert(certificate.attributes[ITEM_ATTRIBUTE_NAME] == 'banking license')
assert(certificate.attributes[ITEM_ATTRIBUTE_STORE] == systemTime())
assert(certificate:getOwnerId() == player:getGuid())
assert(player:canBuyOffer(offer).disabled == 1)
player.coins = 100
parseBuyStoreOffer(1, message)
assert(player.coins == 100, 'Duplicate purchase charged coins')
local reconnected = setmetatable({ slots = player.slots, getSlotItem = player.getSlotItem, getGuid = player.getGuid }, { __index = Player })
assert(reconnected:getBankingLicense() == certificate, 'Carried certificate must survive reconnect')
reconnected.getGuid = function() return 43 end
assert(not reconnected:getBankingLicense(), 'Another character must not use the certificate')
-- Ordinary quest certificates cannot unlock banking or mask the paid certificate.
inbox.children = { newItem(BankingLicense.itemId), certificate }
assert(player:getBankingLicense() == certificate)
player.slots[CONST_SLOT_STORE_INBOX] = nil
say('!deposit', '100')
assert(player.cancel and calls == 0, 'Removing the certificate must revoke access')
player.slots[CONST_SLOT_BACKPACK] = newItem(2854, { newItem(2854, { certificate }) })
assert(player:getBankingLicense() == certificate, 'Nested backpacks must be searched')
player.slots[CONST_SLOT_BACKPACK] = certificate
assert(player:getBankingLicense() == certificate, 'Equipped certificate must be found')
player.slots[CONST_SLOT_BACKPACK] = nil
player.slots[CONST_SLOT_STORE_INBOX] = inbox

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
print('PASS: physical certificate delivery, payment rollback, ownership, carried access, duplicate checks, amounts and Loot Pouch')

-- Exercise the complete category response, not just the purchase dispatcher.
local packets = {}
function NetworkMessage()
	local message = { fields = {} }
	local function add(self, kind, value)
		self.fields[#self.fields + 1] = { kind, value }
	end
	function message:addByte(value) add(self, 'byte', value or 0) end
	function message:addU16(value) add(self, 'u16', value or 0) end
	function message:addU32(value) add(self, 'u32', value or 0) end
	function message:addString(value) assert(type(value) == 'string'); add(self, 'string', value) end
	function message:sendToPlayer() packets[#packets + 1] = self.fields end
	function message:delete() end
	return message
end
function player:getClient() return { version = 1530 } end
function player:sendButtonIndication() end
function player:getCollectionTokens() return 0 end
function player:getPreyCards() return 0 end
function player:charmExpansion() return false end
function player:weeklyTaskExpansion() return false end
function player:preyThirdSlot() return false end
function player:getItemById() return nil end
local category = assert(GameStore.getCategoryByName('Useful Things'))
for _, ownsLicense in ipairs({ false, true }) do
	certificate.custom[BankingLicense.attribute] = ownsLicense and 1 or nil
	packets = {}
	sendShowStoreOffers(1, category)
	local fields = assert(packets[#packets])
	local cursor = 0
	local function take(kind)
		cursor = cursor + 1
		local field = assert(fields[cursor], 'Truncated Store response')
		assert(field[1] == kind, 'Misaligned Store response at field ' .. cursor)
		return field[2]
	end
	assert(take('byte') == GameStore.SendingPackets.S_StoreOffers)
	assert(take('string') == 'Useful Things')
	take('u32'); take('byte'); take('byte'); take('u16')
	for _ = 1, take('u16') do take('string') end
	local found = false
	for _ = 1, take('u16') do
		local name = take('string')
		for _ = 1, take('byte') do
			local id, amount, price = take('u32'), take('u16'), take('u32')
			take('byte') -- Coin type.
			local disabled = take('byte')
			if disabled == 1 then take('byte'); take('u16') end
			if id == offer.id then
				found = true
				assert(name == 'Banking License' and amount == 1 and price == 100)
				assert(disabled == (ownsLicense and 1 or 0))
			end
			assert(take('byte') == GameStore.States.STATE_NONE)
		end
		local presentation = take('byte')
		if presentation == GameStore.ConverType.SHOW_ITEM then
			local id = take('u16')
			if name == 'Banking License' then assert(id == BankingLicense.itemId) end
		else
			assert(presentation == GameStore.ConverType.SHOW_NONE)
			take('string')
		end
		take('byte'); take('u16'); take('u16'); take('u32'); take('byte'); take('u16')
	end
	assert(found and cursor == #fields, 'Incomplete Useful Things response')
end
print('PASS: complete Useful Things response with and without the physical Banking License')
