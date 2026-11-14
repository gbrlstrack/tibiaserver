-- Run from the repository root with LuaJIT; no game or database connection.
-- Exercises the real gamestore/init.lua purchase flow (docs/store-protocol.md, D1/D2).

-- Engine stubs -------------------------------------------------------------
Player = {}
MESSAGE_LOOK, MESSAGE_EVENT_ADVANCE, MESSAGE_FAILURE = 1, 2, 3
CONST_SLOT_FIRST, CONST_SLOT_LAST, CONST_SLOT_BACKPACK, CONST_SLOT_STORE_INBOX = 1, 11, 3, 11
ITEM_ATTRIBUTE_NAME, ITEM_ATTRIBUTE_DESCRIPTION, ITEM_ATTRIBUTE_STORE, ITEM_ATTRIBUTE_OWNER, ITEM_ATTRIBUTE_DATE, ITEM_ATTRIBUTE_CHARGES = 1, 2, 3, 4, 5, 6
INDEX_WHEREEVER, RETURNVALUE_NOERROR, FLAG_NOLIMIT = -1, 0, 1
PLAYERSEX_FEMALE, PLAYERSEX_MALE = 0, 1
TILESTATE_PROTECTIONZONE, CONDITION_INFIGHT, CONDITIONID_DEFAULT = 1, 2, 0
CONST_ME_TELEPORT, CONST_ME_POFF, CONST_ME_MAGIC_BLUE, CONST_ME_MAGIC_GREEN = 1, 2, 3, 4
ITEM_DECORATION_KIT = 23398
ITEM_HEALTH_CASK_START, ITEM_HEALTH_CASK_END = 25879, 25883
ITEM_MANA_CASK_START, ITEM_MANA_CASK_END = 25889, 25893
ITEM_SPIRIT_CASK_START, ITEM_SPIRIT_CASK_END = 25899, 25902
HIRELING_LAMP = 29432
function systemTime() return 123456 end
function string:trim() return self:match("^%s*(.-)%s*$") end
function string:split(separator)
	local result = {}
	for value in (self .. separator):gmatch("(.-)" .. separator) do
		result[#result + 1] = value
	end
	return result
end
function table.contains(values, target)
	for _, value in pairs(values) do
		if value == target then return true end
	end
	return false
end
local stackable = { [3031] = 100 }
function ItemType(id)
	return {
		getWeight = function() return 1 end,
		isStackable = function() return stackable[id] ~= nil end,
		getStackSize = function() return stackable[id] or 1 end,
		getCharges = function() return 0 end,
		getName = function() return "item " .. id end,
	}
end
function MonsterType() return nil end
function Condition() return {} end
SERVER_NAME = "Test"
function Npc() return nil end

local logs = { warn = {}, error = {} }
logger = {
	warn = function(fmt, ...) logs.warn[#logs.warn + 1] = fmt; if os.getenv("STORE_TEST_DEBUG") then print(fmt, ...) end end,
	error = function(fmt, ...) logs.error[#logs.error + 1] = fmt end,
	debug = function() end,
	info = function() end,
}

local history = {}
local failHistory = false
db = {
	query = function(sql)
		if sql:find("INSERT INTO `store_history`") then
			if failHistory then return false end
			history[#history + 1] = sql
		end
		return true
	end,
	storeQuery = function() return false end,
	escapeString = function(value) return "'" .. tostring(value) .. "'" end,
}

local config = { STORE_COMBINED_COINS = false, STORE_COIN_TYPE = 0 }
configKeys = setmetatable({}, { __index = function(_, key) return key end })
configManager = {
	getBoolean = function(key) return config[key] == true end,
	getNumber = function(key) return type(config[key]) == "number" and config[key] or 0 end,
}

local function newItem(id, count, children)
	local item = { id = id, count = count or 1, attributes = {}, custom = {}, children = children }
	function item:getId() return self.id end
	function item:setAttribute(key, value) self.attributes[key] = value end
	function item:setCustomAttribute(key, value) self.custom[key] = value end
	function item:getCustomAttribute(key) return self.custom[key] end
	function item:setOwner(owner) self.owner = owner:getGuid() end
	function item:getOwnerId() return self.owner end
	function item:isContainer() return self.children ~= nil end
	function item:getMaxCapacity() return self.capacity or 20 end
	function item:getSize() return #self:getItems() end
	function item:getItem(index) return self:getItems()[index + 1] end
	function item:getItems()
		local result = {}
		for _, child in ipairs(self.children or {}) do
			if not child.removed then result[#result + 1] = child end
		end
		return result
	end
	-- failAfter = n: the n+1-th delivery into this container fails
	function item:accept()
		if self.failAfter then
			if self.failAfter <= 0 then return false end
			self.failAfter = self.failAfter - 1
		end
		return true
	end
	function item:addItemEx(child)
		if not self:accept() then return 1 end
		self.children[#self.children + 1] = child
		return RETURNVALUE_NOERROR
	end
	function item:addItem(childId, childCount)
		if not self:accept() then return nil end
		local child = newItem(childId, childCount)
		self.children[#self.children + 1] = child
		return child
	end
	function item:remove() self.removed = true; return true end
	return item
end

local failCreation = false
Game = {
	getNormalizedPlayerName = function() return nil end,
	createItem = function(id, count) if not failCreation then return newItem(id, count) end end,
}

local events = {}
function addPlayerEvent(fn, delay, playerId, ...)
	events[#events + 1] = { fn = fn, args = { ... } }
end

-- Load the production scripts ----------------------------------------------
CORE_DIRECTORY = "data"
dofile("data/libs/functions/functions.lua")
dofile("data/libs/systems/features.lua")
dofile("data/libs/systems/banking_license.lua")
dofile("data/libs/functions/player.lua")
dofile("data/libs/systems/hireling.lua")
dofile("data/modules/scripts/gamestore/gamestore.lua")
function sendUpdatedStoreBalances() end
function sendStoreBalanceUpdating() end

local Codes = GameStore.StoreErrors
local Types = GameStore.OfferTypes

-- Test player: coins live in the account mock, as in AccountRepositoryDB
local player
local function newPlayer()
	local p = setmetatable({
		coins = 100,
		transferable = 0,
		failCharge = false,
		failRefund = false,
		sex = PLAYERSEX_MALE,
		mounts = {},
		outfits = {},
		blessings = {},
		storage = {},
		features = {},
		slots = {},
		vocation = 1,
		inPz = true,
		names = {},
	}, { __index = Player })
	p.slots[CONST_SLOT_STORE_INBOX] = newItem(26052, 1, {})
	function p:getId() return 1 end
	function p:getGuid() return 42 end
	function p:getName() return self.names[#self.names] or "Tester" end
	function p:getAccountId() return 7 end
	function p:getClient() return { version = 1530 } end
	function p:getVocation() local v = self.vocation; return { getId = function() return v end } end
	function p:getSlotItem(slot) return self.slots[slot] end
	function p:getStoreInbox() return self.slots[CONST_SLOT_STORE_INBOX] end
	function p:getFreeCapacity() return 1000 end
	function p:getItemById() return nil end
	function p:sendUpdateContainer() end
	function p:createTransactionSummary() self.summaries = (self.summaries or 0) + 1 end
	function p:sendCancelMessage(message) self.cancel = message end
	function p:sendTextMessage() end
	function p:showInfoModal(title, message) self.modal = message end
	function p:getPosition() return { sendMagicEffect = function() end } end
	function p:getTile() local pz = self.inPz; return { hasFlag = function() return pz end } end
	function p:isPzLocked() return self.pzLocked end
	function p:getCondition() return nil end
	function p:getTown() return { getTemplePosition = function() return "temple" end } end
	function p:teleportTo(pos) self.position = pos end
	function p:canDoExAction() return not self.exhausted end
	function p:setNextExAction() end
	function p:kv()
		local features = self.features
		return {
			get = function(_, key) return features[key] end,
			set = function(_, key, value) features[key] = value end,
			scoped = function() return { get = function(_, key) return features[key] end, set = function(_, key, value) features[key] = value end } end,
		}
	end
	-- Coins (C++ bindings)
	function p:getTibiaCoins() return self.coins end
	function p:getTransferableCoins() return self.transferable end
	function p:removeTibiaCoins(amount)
		if self.failCharge or self.coins < amount then return false end
		self.coins = self.coins - amount
		return true
	end
	function p:removeTransferableCoins(amount)
		if self.failCharge or self.transferable < amount then return nil end
		self.transferable = self.transferable - amount
		return true
	end
	function p:removeTransferableAndTibiaCoins(amount)
		if self.failCharge or self.transferable + self.coins < amount then return nil end
		local fromTransferable = math.min(self.transferable, amount)
		self.transferable = self.transferable - fromTransferable
		self.coins = self.coins - (amount - fromTransferable)
		return true
	end
	function p:addTibiaCoins(amount)
		if self.failRefund then return nil end
		self.coins = self.coins + amount
		return true
	end
	function p:addTransferableCoins(amount)
		if self.failRefund then return nil end
		self.transferable = self.transferable + amount
		return true
	end
	-- Character state
	function p:getSex() return self.sex end
	function p:setSex(sex) self.sex = sex end
	function p:getOutfit() return { lookType = 128, lookAddons = 0 } end
	function p:setOutfit(outfit) self.outfit = outfit end
	function p:hasMount(id) return self.mounts[id] == true end
	function p:addMount(id) if self.failMount then return false end self.mounts[id] = true; return true end
	function p:removeMount(id) self.mounts[id] = nil; return true end
	function p:hasOutfit(lookType, addon)
		local owned = self.outfits[lookType]
		if not owned then return false end
		return (addon or 0) == 0 or owned[addon] == true
	end
	function p:addOutfitAddon(lookType, addon)
		self.outfits[lookType] = self.outfits[lookType] or {}
		self.outfits[lookType][addon or 0] = true
		return true
	end
	function p:removeOutfit(lookType) self.outfits[lookType] = nil; return true end
	function p:getCollectionTokens() return self.tokens or 0 end
	function p:setCollectionTokens(value) self.tokens = value end
	function p:getPreyCards() return self.preyCards or 0 end
	function p:addPreyCards(count) self.preyCards = (self.preyCards or 0) + count; return true end
	function p:charmExpansion(value) if value == nil then return self.charms == true end self.charms = value; return true end
	function p:preyThirdSlot(value) if value == nil then return self.preySlot == true end self.preySlot = value; return true end
	function p:removeOutfitAddon(lookType, addon)
		local owned = self.outfits[lookType]
		if owned then
			owned[addon or 0] = nil
			if (addon or 0) == 0 then self.outfits[lookType] = nil end
		end
		return true
	end
	function p:getBlessingCount(id) return self.blessings[id] or 0 end
	function p:addBlessing(id, count) self.blessings[id] = (self.blessings[id] or 0) + count end
	function p:removeBlessing(id, count) self.blessings[id] = (self.blessings[id] or 0) - count end
	function p:getStorageValue(key) return self.storage[key] or -1 end
	function p:setStorageValue(key, value) self.storage[key] = value end
	function p:getXpBoostTime() return self.xpBoostTime or 0 end
	function p:setXpBoostTime(value) self.xpBoostTime = value end
	function p:getXpBoostPercent() return self.xpBoostPercent or 0 end
	function p:setXpBoostPercent(value) self.xpBoostPercent = value end
	function p:changeName(name)
		if self.failRename then return false end
		self.names[#self.names + 1] = name
		return true
	end
	return p
end
setmetatable(Player, { __call = function() return player end })

-- Synthetic offers in a test category, so getOfferById finds them
local nextOfferId = 990000
local function addOffer(offer)
	nextOfferId = nextOfferId + 1
	offer.id = offer.id or nextOfferId
	offer.name = offer.name or ("Test offer " .. offer.id)
	offer.price = offer.price or 30
	GameStore.Categories[#GameStore.Categories + 1] = { name = "Test " .. offer.id, offers = { offer } }
	return offer
end

local function message(offerId, productType, name, sex)
	local bytes = { productType or 0, sex }
	local index = 0
	return {
		getU32 = function() return offerId end,
		getByte = function() index = index + 1; return bytes[index] end,
		getString = function() return name or "" end,
	}
end

-- Buys an offer and returns the terminal responses that were queued
local function buy(offer, productType, name, sex, isExhausted)
	events = {}
	parseBuyStoreOffer(1, message(offer.id, productType, name, sex), isExhausted)
	local result = { errors = {}, successes = {}, requests = {}, other = {} }
	for _, event in ipairs(events) do
		if event.fn == sendStoreError then
			result.errors[#result.errors + 1] = { code = event.args[1], message = event.args[2] }
		elseif event.fn == sendStorePurchaseSuccessful then
			result.successes[#result.successes + 1] = event.args[1]
		elseif event.fn == sendRequestPurchaseData then
			result.requests[#result.requests + 1] = event.args
		else
			result.other[#result.other + 1] = event
		end
	end
	return result
end

local function expectError(result, code, pattern)
	assert(#result.errors == 1 and #result.successes == 0, "expected exactly one store error, got " .. #result.errors .. " errors and " .. #result.successes .. " successes")
	assert(result.errors[1].code == code, "expected code " .. code .. ", got " .. tostring(result.errors[1].code) .. ": " .. tostring(result.errors[1].message))
	if pattern then
		assert(result.errors[1].message:find(pattern), "unexpected message: " .. result.errors[1].message)
	end
end

local function expectSuccess(result)
	assert(#result.errors == 0, "unexpected error: " .. tostring(result.errors[1] and result.errors[1].message))
	assert(#result.successes == 1, "expected exactly one success, got " .. #result.successes)
end

local function refunds()
	local count = 0
	for _, sql in ipairs(history) do
		if sql:find("VALUES %(7, " .. GameStore.HistoryTypes.HISTORY_TYPE_REFUND .. ",") then count = count + 1 end
	end
	return count
end

local function reset()
	player = newPlayer()
	history, logs.warn, logs.error = {}, {}, {}
	failCreation, failHistory = false, false
	config.STORE_COMBINED_COINS, config.STORE_COIN_TYPE = false, 0
end

-- S1: typed errors and mandatory codes -------------------------------------
reset()
local mountOffer = addOffer({ type = Types.OFFER_TYPE_MOUNT, price = 30 })
local result = buy(mountOffer, 0, nil, nil, true)
expectError(result, Codes.STORE_ERROR_INFORMATION, "exhausted")

player.vocation = 0
local haveCategoryRook = GameStore.haveCategoryRook
GameStore.haveCategoryRook = function() return false end
events = {}
onRecvbyte(player, message(mountOffer.id), GameStore.RecivedPackets.C_BuyStoreOffer)
assert(#events == 1 and events[1].fn == sendStoreError and events[1].args[1] == Codes.STORE_ERROR_INFORMATION, "Rook refusal must use INFORMATION")
GameStore.haveCategoryRook = haveCategoryRook
player.vocation = 1

expectError(buy({ id = 123456789 }), Codes.STORE_ERROR_PURCHASE, "unavailable")

player.coins = 10
expectError(buy(mountOffer), Codes.STORE_ERROR_PURCHASE, "enough coins")
assert(player.coins == 10 and not player:hasMount(mountOffer.id))

-- A script error outside the delivery (here in validation) has no handled outcome: NETWORK + log
reset()
player.hasMount = function() error("boom") end
expectError(buy(mountOffer), Codes.STORE_ERROR_NETWORK, "Something went wrong")
assert(#logs.warn == 1, "unhandled script errors must be logged")

local typed = { pcall(GameStore.reject, "no") }
assert(not typed[1] and typed[2].storeError == Codes.STORE_ERROR_PURCHASE and typed[2].message == "no")
typed = { pcall(GameStore.uncertain, "maybe") }
assert(not typed[1] and typed[2].storeError == Codes.STORE_ERROR_NETWORK)
print("PASS: S1 typed store errors (exhaust/Rook 4, refusals 0, script crash 1 + log)")

-- S2: refunds give back the same coin types ---------------------------------
reset()
local refundOffer = addOffer({ type = Types.OFFER_TYPE_MOUNT, price = 30 })
local ok, charge = player:makeCoinTransaction(refundOffer)
assert(ok and player.coins == 70 and charge.coins == 30 and charge.transferable == 0)
assert(player:refundCoinTransaction(refundOffer, charge) and player.coins == 100 and refunds() == 1)

reset()
player.coins, player.transferable = 0, 50
local transferableOffer = addOffer({ type = Types.OFFER_TYPE_MOUNT, price = 30, coinType = GameStore.CoinType.Transferable })
ok, charge = player:makeCoinTransaction(transferableOffer)
assert(ok and player.transferable == 20 and charge.transferable == 30 and charge.coins == 0)
assert(player:refundCoinTransaction(transferableOffer, charge) and player.transferable == 50 and player.coins == 0)

reset()
config.STORE_COMBINED_COINS = true
player.coins, player.transferable = 100, 10
ok, charge = player:makeCoinTransaction(refundOffer)
assert(ok and player.transferable == 0 and player.coins == 80 and charge.transferable == 10 and charge.coins == 20)
assert(player:refundCoinTransaction(refundOffer, charge) and player.transferable == 10 and player.coins == 100)

reset()
ok, charge = player:makeCoinTransaction(refundOffer)
player.failRefund = true
assert(ok and not player:refundCoinTransaction(refundOffer, charge) and player.coins == 70 and refunds() == 0)

reset()
player.failCharge = true
assert(not player:makeCoinTransaction(refundOffer) and player.coins == 100 and #history == 0)
print("PASS: S2 refunds by coin type (normal, transferable, combined) and refund failure")

-- S3: runPurchase (validate -> charge -> deliver -> refund) ------------------
local runOffer = addOffer({ type = Types.OFFER_TYPE_MOUNT, price = 30 })
local savedHandlers = GameStore.PurchaseHandlers[Types.OFFER_TYPE_MOUNT]
local trace
local function useHandlers(options)
	GameStore.PurchaseHandlers[Types.OFFER_TYPE_MOUNT] = {
		validate = function()
			trace[#trace + 1] = "validate"
			if options.refuse then GameStore.reject("Refused.") end
		end,
		deliver = function(_, _, delivered)
			trace[#trace + 1] = "deliver"
			delivered[#delivered + 1] = "first"
			if options.failDelivery then GameStore.reject("Inbox full.") end
			if options.crash then error("crash") end
			delivered[#delivered + 1] = "second"
		end,
		undo = function(_, _, delivered)
			trace[#trace + 1] = "undo:" .. #delivered
			if options.failUndo then error("undo crash") end
		end,
	}
end

reset(); trace = {}; useHandlers({ refuse = true })
expectError(buy(runOffer), Codes.STORE_ERROR_PURCHASE, "Refused")
assert(player.coins == 100 and #history == 0 and #trace == 1, "validation refusal must not charge or deliver")

reset(); trace = {}; useHandlers({}); player.failCharge = true
expectError(buy(runOffer), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
assert(player.coins == 100 and #trace == 1, "charge failure must not deliver")

reset(); trace = {}; useHandlers({ failDelivery = true })
expectError(buy(runOffer), Codes.STORE_ERROR_PURCHASE, "Inbox full%. Nothing was charged")
assert(player.coins == 100 and refunds() == 1 and trace[3] == "undo:1", "partial delivery must be undone and refunded")

reset(); trace = {}; useHandlers({ crash = true })
expectError(buy(runOffer), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
assert(player.coins == 100 and refunds() == 1 and #logs.warn == 1)

reset(); trace = {}; useHandlers({ failDelivery = true }); player.failRefund = true
expectError(buy(runOffer), Codes.STORE_ERROR_NETWORK, "history")
assert(player.coins == 70 and #logs.error == 1, "refund failure must be logged and uncertain")

reset(); trace = {}; useHandlers({ failDelivery = true, failUndo = true })
expectError(buy(runOffer), Codes.STORE_ERROR_NETWORK, "history")
assert(player.coins == 70 and refunds() == 0 and #logs.error == 1, "failed undo must keep the charge for support")

reset(); trace = {}; useHandlers({})
expectSuccess(buy(runOffer))
assert(player.coins == 70 and #history == 1 and #trace == 2, "success: one debit, one delivery")
GameStore.PurchaseHandlers[Types.OFFER_TYPE_MOUNT] = savedHandlers
print("PASS: S3 runPurchase refusal, charge failure, partial delivery refund, refund failure and success")

-- S4: item offers -------------------------------------------------------------
local function inboxItems() return player:getStoreInbox():getItems() end

reset()
local itemOffer = addOffer({ type = Types.OFFER_TYPE_ITEM, itemtype = 3000, count = 3, price = 30 })
expectSuccess(buy(itemOffer))
assert(player.coins == 70 and #inboxItems() == 3 and #history == 1, "non-stackable item offer delivers count items")

reset()
player:getStoreInbox().failAfter = 2
expectError(buy(itemOffer), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
assert(player.coins == 100 and #inboxItems() == 0 and refunds() == 1, "partial item delivery must be removed and refunded")

reset()
player:getStoreInbox().capacity = 2
expectError(buy(itemOffer), Codes.STORE_ERROR_PURCHASE, "Not enough free slots")
assert(player.coins == 100 and #history == 0)

reset()
local stackOffer = addOffer({ type = Types.OFFER_TYPE_STACKABLE, itemtype = 3031, count = 250, price = 30 })
expectSuccess(buy(stackOffer))
assert(#inboxItems() == 3 and inboxItems()[3].count == 50 and player.coins == 70)

reset()
player:getStoreInbox().failAfter = 2
expectError(buy(stackOffer), Codes.STORE_ERROR_PURCHASE, "store inbox%. Nothing was charged")
assert(player.coins == 100 and #inboxItems() == 0 and refunds() == 1)

reset()
local chargesOffer = addOffer({ type = Types.OFFER_TYPE_CHARGES, itemtype = 3001, charges = 500, price = 15 })
player:getStoreInbox().failAfter = 0
expectError(buy(chargesOffer), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
assert(player.coins == 100 and #inboxItems() == 0 and refunds() == 1)
player:getStoreInbox().failAfter = nil
expectSuccess(buy(chargesOffer))
assert(player.coins == 85 and #inboxItems() == 1)

reset()
local houseOffer = addOffer({ type = Types.OFFER_TYPE_HOUSE, itemtype = { 4000, ITEM_HEALTH_CASK_START }, count = 2, price = 30 })
expectSuccess(buy(houseOffer))
assert(#inboxItems() == 3 and player.coins == 70, "two kits for the furniture, one for the cask")

reset()
player:getStoreInbox().failAfter = 2
expectError(buy(houseOffer), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
assert(player.coins == 100 and #inboxItems() == 0 and refunds() == 1)

reset()
player:getStoreInbox().failAfter = 0
player.failRefund = true
expectError(buy(houseOffer), Codes.STORE_ERROR_NETWORK)
assert(player.coins == 70 and #logs.error == 1 and #inboxItems() == 0, "refund failure is logged and uncertain")

reset()
local license = assert(GameStore.getOfferById(65004))
player.coins = license.price
player.failCharge = true
expectError(buy(license), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
assert(not player:getBankingLicense() and #inboxItems() == 0)
player.failCharge = false
expectSuccess(buy(license))
assert(player:getBankingLicense() and player.coins == 0)
player.coins = license.price
expectError(buy(license), Codes.STORE_ERROR_PURCHASE, "already carry")
assert(player.coins == license.price)
print("PASS: S4 item, stackable, charges, house and Banking License offers")

-- S5: account and character offers ---------------------------------------------
reset()
local mount = addOffer({ type = Types.OFFER_TYPE_MOUNT, price = 30 })
player.mounts[mount.id] = true
expectError(buy(mount), Codes.STORE_ERROR_PURCHASE, "already own")
assert(player.coins == 100 and #history == 0)
player.mounts[mount.id] = nil
player.failMount = true
expectError(buy(mount), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
assert(player.coins == 100 and refunds() == 1 and not player:hasMount(mount.id))
player.failMount = false
expectSuccess(buy(mount))
assert(player:hasMount(mount.id) and player.coins == 70)

reset()
local outfit = addOffer({ type = Types.OFFER_TYPE_OUTFIT, sexId = { male = 500, female = 501 }, price = 30 })
expectSuccess(buy(outfit))
assert(player:hasOutfit(500) and player:hasOutfit(501) and player.coins == 70)
local addonOffer = addOffer({ type = Types.OFFER_TYPE_OUTFIT_ADDON, sexId = { male = 600, female = 601 }, addon = 1, price = 30 })
expectError(buy(addonOffer), Codes.STORE_ERROR_PURCHASE, "must own the outfit")
assert(player.coins == 70)
reset()
local removeOutfit = player.removeOutfit
local addOutfitAddon = player.addOutfitAddon
player.addOutfitAddon = function(self, lookType, addon)
	if lookType == 501 then error("female outfit crash") end
	return addOutfitAddon(self, lookType, addon)
end
expectError(buy(outfit), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
assert(not player:hasOutfit(500) and player.coins == 100 and refunds() == 1, "outfit partial delivery undone")

reset()
local allBless = addOffer({ type = Types.OFFER_TYPE_ALLBLESSINGS, count = 1, price = 30 })
local addBlessing = player.addBlessing
player.addBlessing = function(self, id, count)
	if id == 5 then error("bless crash") end
	return addBlessing(self, id, count)
end
expectError(buy(allBless), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
for id = 1, 8 do assert(player:getBlessingCount(id) == 0, "blessing " .. id .. " not undone") end
assert(player.coins == 100 and refunds() == 1)
player.addBlessing = addBlessing
expectSuccess(buy(allBless))
assert(player:getBlessingCount(8) == 1 and player.summaries == 1, "summary only after delivery")

reset()
local preySlot = addOffer({ type = Types.OFFER_TYPE_PREYSLOT, price = 30 })
expectSuccess(buy(preySlot))
assert(player:preyThirdSlot() and player.coins == 70)
expectError(buy(preySlot), Codes.STORE_ERROR_PURCHASE, "already have unlocked")
assert(player.coins == 70 and #history == 1)

reset()
local charms = addOffer({ type = Types.OFFER_TYPE_CHARMS, price = 30 })
player.charms = true
expectError(buy(charms), Codes.STORE_ERROR_PURCHASE, "charm expansion")
assert(player.coins == 100)

reset()
local wildcards = addOffer({ type = Types.OFFER_TYPE_PREYBONUS, count = 20, price = 30 })
player.preyCards = 40
expectError(buy(wildcards), Codes.STORE_ERROR_PURCHASE, "prey wildcards")
assert(player.coins == 100 and player.preyCards == 40)

reset()
local tokens = addOffer({ type = Types.OFFER_TYPE_INSTANT_REWARD_ACCESS, count = 10, price = 30 })
expectSuccess(buy(tokens))
assert(player.tokens == 10 and player.summaries == 1)

reset()
local boost = addOffer({ type = Types.OFFER_TYPE_EXPBOOST, price = 30 })
local first = buy(boost)
expectSuccess(first)
assert(first.successes[1]:find("for 30 coins") and player.coins == 70 and player.xpBoostTime == 3600)
assert(player:getStorageValue(GameStore.Storages.expBoostCount) == 2 and boost.price == 30)
local setXpBoostTime = player.setXpBoostTime
player.setXpBoostTime = function(self, value) if value > 0 then error("boost crash") end self.xpBoostTime = value end
player.xpBoostTime = 0
expectError(buy(boost), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
assert(player.coins == 70 and player:getStorageValue(GameStore.Storages.expBoostCount) == 2, "failed boost restores counter and coins")
player.setXpBoostTime = setXpBoostTime
local second = buy(boost)
expectSuccess(second)
assert(second.successes[1]:find("for 45 coins") and player.coins == 25)

reset()
local sexChange = addOffer({ type = Types.OFFER_TYPE_SEXCHANGE, price = 30 })
expectSuccess(buy(sexChange))
assert(player.sex == PLAYERSEX_FEMALE and player.coins == 70)

reset()
local temple = addOffer({ type = Types.OFFER_TYPE_TEMPLE, price = 30 })
player.inPz, player.pzLocked = false, true
expectError(buy(temple), Codes.STORE_ERROR_PURCHASE, "in fight")
assert(player.coins == 100 and not player.position)
player.pzLocked = false
expectSuccess(buy(temple))
assert(player.position == "temple" and player.coins == 70)
print("PASS: S5 outfit, mount, blessings, flags, wildcards, reward tokens, XP boost, sex change and temple")

-- S6: character name change --------------------------------------------------------
function Tile() return { hasFlag = function() return player.inPz end } end
local NameChange = Types.OFFER_TYPE_NAMECHANGE
local NameStep = GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_NAMECHANGE
reset()
local rename = addOffer({ type = NameChange, price = 250 })
player.coins = 300
local step1 = buy(rename)
assert(#step1.requests == 1 and #step1.errors == 0 and player.coins == 300, "step 1 asks for the name and charges nothing")

player.inPz = false
expectError(buy(rename, NameStep, "brightmoon"), Codes.STORE_ERROR_PURCHASE, "Protection Zone")
assert(player.coins == 300)
player.inPz = true
expectError(buy(rename, NameStep, "x"), Codes.STORE_ERROR_PURCHASE, "length")
assert(player.coins == 300 and #player.names == 0)

player.failRename = true
expectError(buy(rename, NameStep, "brightmoon"), Codes.STORE_ERROR_PURCHASE, "could not be renamed%. Nothing was charged")
assert(player.coins == 300 and refunds() == 1 and #player.names == 0)
player.failRename = false

local renamed = buy(rename, NameStep, "brightmoon")
expectSuccess(renamed)
assert(player:getName() == "Brightmoon" and player.coins == 50 and renamed.successes[1]:find("for 250 coins"))

reset()
player.coins = 0
player.features.namelock = "bad name"
local freeRename = buy(rename, NameStep, "brightmoon")
expectSuccess(freeRename)
assert(player.coins == 0 and player:getName() == "Brightmoon" and freeRename.successes[1]:find("renamed successfully"))
assert(rename.price == 250, "the catalog offer must keep its price")
print("PASS: S6 name change charges, renames, refunds a failed rename and keeps the free namelock rename")

-- S7: hireling purchase (validate -> charge -> deliver lamp and record) -----------
local HirelingStep = GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_HIRELING
local nextHirelingId, failPersist = 100, false
local storeQuery = db.storeQuery
db.storeQuery = function(sql)
	if sql:find("FROM `player_hirelings`") and not failPersist then
		nextHirelingId = nextHirelingId + 1
		return nextHirelingId
	end
	return storeQuery(sql)
end
Result = { getNumber = function(id) return id end, free = function() end }
local function lamps()
	local count = 0
	for _, item in ipairs(player:getStoreInbox():getItems()) do
		if item.id == HIRELING_LAMP then count = count + 1 end
	end
	return count
end

reset()
PLAYER_HIRELINGS, HIRELINGS = {}, {}
local hirelingOffer = addOffer({ type = Types.OFFER_TYPE_HIRELING, price = 50 })
local hirelingStep1 = buy(hirelingOffer)
assert(#hirelingStep1.requests == 1 and player.coins == 100)

expectError(buy(hirelingOffer, HirelingStep, "x1", HIRELING_SEX.FEMALE), Codes.STORE_ERROR_PURCHASE)
assert(player.coins == 100 and player:getHirelingsCount() == 0, "invalid name refused before the charge")

player.failCharge = true
expectError(buy(hirelingOffer, HirelingStep, "alfred", HIRELING_SEX.FEMALE), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
assert(player:getHirelingsCount() == 0 and lamps() == 0)
player.failCharge = false

failPersist = true
expectError(buy(hirelingOffer, HirelingStep, "alfred", HIRELING_SEX.FEMALE), Codes.STORE_ERROR_PURCHASE, "hireling lamp, try again later%. Nothing was charged")
assert(player.coins == 100 and refunds() == 1 and player:getHirelingsCount() == 0 and lamps() == 0)
failPersist = false

local hired = buy(hirelingOffer, HirelingStep, "alfred", HIRELING_SEX.FEMALE)
expectSuccess(hired)
assert(player.coins == 50 and player:getHirelingsCount() == 1 and lamps() == 1 and player.summaries == 1)
assert(player:getHirelings()[1].name == "Alfred" and player:getHirelings()[1].sex == HIRELING_SEX.FEMALE)
assert(hired.successes[1] == "You have successfully bought Alfred")

for i = 2, GameStore.ItemLimit.HIRELING do
	player.coins = 50
	expectSuccess(buy(hirelingOffer, HirelingStep, "alfred", HIRELING_SEX.MALE))
end
player.coins = 50
expectError(buy(hirelingOffer, HirelingStep, "alfred", HIRELING_SEX.MALE), Codes.STORE_ERROR_PURCHASE, "more than")
assert(player.coins == 50)
print("PASS: S7 hireling purchase validates, charges, delivers and refunds a failed delivery")

-- S8: hireling name and sex change (charged when the hireling is chosen) ----------
local function openSelection(result)
	assert(#result.errors == 0 and #result.successes == 1, "the 0xFE is the terminal response to the 0xFC")
	assert(#result.other == 1, "the selection modal is opened after the 0xFE")
	local callback, data
	player.sendHirelingSelectionModal = function(_, _, _, cb, d) callback, data = cb, d end
	result.other[1].fn(1, unpack(result.other[1].args))
	return function(hireling) player.modal = nil; callback(1, data, hireling) end
end

reset()
PLAYER_HIRELINGS, HIRELINGS = {}, {}
player.coins = 200
expectSuccess(buy(hirelingOffer, HirelingStep, "alfred", HIRELING_SEX.MALE))
local hireling = player:getHirelings()[1]
local hirelingLamp = player:findHirelingLamp(hireling:getId())
local renameOffer = addOffer({ type = Types.OFFER_TYPE_HIRELING_NAMECHANGE, price = 25 })
local sexOffer = addOffer({ type = Types.OFFER_TYPE_HIRELING_SEXCHANGE, price = 25 })
local coinsBefore, historyBefore = player.coins, #history

local choose = openSelection(buy(renameOffer, NameStep, "bertha"))
assert(player.coins == coinsBefore and #history == historyBefore, "nothing is charged before the selection")
player.failCharge = true
choose(hireling)
assert(hireling.name == "Alfred" and player.coins == coinsBefore and player.modal:find("Nothing was charged"), "charge failure keeps the name")
player.failCharge = false

local setAttribute = hirelingLamp.setAttribute
hirelingLamp.setAttribute = function(self, key, value)
	if value:find("Bertha") then error("lamp crash") end
	return setAttribute(self, key, value)
end
choose(hireling)
assert(hireling.name == "Alfred" and player.coins == coinsBefore and refunds() == 1 and player.modal:find("Nothing was charged"), "failed rename restored and refunded")
hirelingLamp.setAttribute = setAttribute

choose(nil)
assert(player.coins == coinsBefore and player.modal:find("must select"))
choose(hireling)
assert(hireling.name == "Bertha" and player.coins == coinsBefore - 25 and not player.modal)
assert(hirelingLamp.attributes[ITEM_ATTRIBUTE_DESCRIPTION]:find("home of Bertha"))

coinsBefore = player.coins
choose = openSelection(buy(sexOffer))
assert(player.coins == coinsBefore)
player.failCharge = true
choose(hireling)
assert(hireling.sex == HIRELING_SEX.MALE and player.coins == coinsBefore)
player.failCharge = false
player.failRefund = true
local restoreSex = hireling.sex
choose(setmetatable({}, { __index = hireling, __newindex = function(_, key, value)
	if key == "sex" and value ~= restoreSex then error("sex crash") end
	rawset(hireling, key, value)
end }))
assert(hireling.sex == HIRELING_SEX.MALE and player.coins == coinsBefore - 25 and #logs.error == 1 and player.modal:find("refund failed"), "refund failure is logged")
player.failRefund = false
player.coins = coinsBefore
choose(hireling)
assert(hireling.sex == HIRELING_SEX.FEMALE and hireling.looktype == HIRELING_OUTFIT_DEFAULT.female and player.coins == coinsBefore - 25)
print("PASS: S8 hireling name and sex change charge before changing, restore and refund on failure")

-- S9: every handled error is typed; legacy { code } tables are no longer special ---
reset()
local premium = addOffer({ type = Types.OFFER_TYPE_PREMIUM, price = 30 })
player.purchaseStorePremium = function() return false end
expectError(buy(premium), Codes.STORE_ERROR_PURCHASE, "VIP time were not changed")
assert(player.coins == 100 and #history == 0)
player.getClient = function() return { version = 1100 } end
expectError(buy(addOffer({ type = Types.OFFER_TYPE_HIRELING_SKILL, price = 30 })), Codes.STORE_ERROR_PURCHASE, "client 10")
reset()
player.hasMount = function() error({ code = 0, message = "legacy" }) end
expectError(buy(mountOffer), Codes.STORE_ERROR_NETWORK, "Something went wrong")
assert(#logs.warn == 1)
print("PASS: S9 typed errors only (Premium refusal 0, client 10 refusal 0, untyped table 1 + log)")

-- Hireling skill and outfit unlocks: validate, charge, then unlock; undo on a failed delivery ---
-- Uses the real catalog offers (their ids are the HIRELING_SKILLS / HIRELING_OUTFITS ids)
for _, case in ipairs({
	{ id = HIRELING_SKILLS.BANKER[1], name = HIRELING_SKILLS.BANKER[2], enable = "enableHirelingSkill", owned = "skill is already unlocked" },
	{ id = HIRELING_OUTFITS.BANKER[1], name = HIRELING_OUTFITS.BANKER[2], enable = "enableHirelingOutfit", owned = "outfit is already unlocked" },
}) do
	local unlock = GameStore.getOfferById(case.id)
	assert(unlock and (unlock.type == Types.OFFER_TYPE_HIRELING_SKILL or unlock.type == Types.OFFER_TYPE_HIRELING_OUTFIT), "catalog offer " .. case.id)
	-- Enough for two purchases, so the repeat buy reaches the "already unlocked" validation
	local start = unlock.price * 2 + 100
	reset()
	player.coins = start
	PLAYER_HIRELINGS, HIRELINGS = {}, {}
	expectError(buy(unlock), Codes.STORE_ERROR_PURCHASE, "need to have a hireling")
	assert(player.coins == start and not player.features[case.name], "no hireling: refused before the charge")

	PLAYER_HIRELINGS[player:getGuid()] = { {} }
	player.failCharge = true
	expectError(buy(unlock), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
	assert(not player.features[case.name], "failed charge: nothing unlocked")
	player.failCharge = false

	local enable = player[case.enable]
	player[case.enable] = function(self, name)
		enable(self, name)
		error("unlock crash")
	end
	expectError(buy(unlock), Codes.STORE_ERROR_PURCHASE, "Nothing was charged")
	assert(player.coins == start and refunds() == 1 and player.features[case.name] == false, "failed delivery: unlock undone and refunded")
	player[case.enable] = enable

	expectSuccess(buy(unlock))
	assert(player.coins == start - unlock.price and player.features[case.name] == true)
	expectError(buy(unlock), Codes.STORE_ERROR_PURCHASE, case.owned)
	assert(player.coins == start - unlock.price, "already unlocked: refused before the charge")
end
print("PASS: hireling skill and outfit unlocks charge before unlocking and undo a failed delivery")
