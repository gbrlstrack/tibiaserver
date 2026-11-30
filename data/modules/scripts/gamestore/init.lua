GameStore = {
	ModuleName = "GameStore",
	Developers = { "Cjaker", "metabob", "Rick" },
	Version = "1.1",
	LastUpdated = "25-07-2020 11:52AM",
}

--== Enums ==--
GameStore.OfferTypes = {
	OFFER_TYPE_NONE = 0,
	OFFER_TYPE_ITEM = 1,
	OFFER_TYPE_STACKABLE = 2,
	OFFER_TYPE_CHARGES = 3,
	OFFER_TYPE_OUTFIT = 4,
	OFFER_TYPE_OUTFIT_ADDON = 5,
	OFFER_TYPE_MOUNT = 6,
	OFFER_TYPE_NAMECHANGE = 7,
	OFFER_TYPE_SEXCHANGE = 8,
	OFFER_TYPE_HOUSE = 9,
	OFFER_TYPE_EXPBOOST = 10,
	OFFER_TYPE_PREYSLOT = 11,
	OFFER_TYPE_PREYBONUS = 12,
	OFFER_TYPE_TEMPLE = 13,
	OFFER_TYPE_BLESSINGS = 14,
	OFFER_TYPE_PREMIUM = 15,
	-- 16, -- Empty
	OFFER_TYPE_ALLBLESSINGS = 17,
	OFFER_TYPE_INSTANT_REWARD_ACCESS = 18,
	OFFER_TYPE_CHARMS = 19,
	OFFER_TYPE_HIRELING = 20,
	OFFER_TYPE_HIRELING_NAMECHANGE = 21,
	OFFER_TYPE_HIRELING_SEXCHANGE = 22,
	OFFER_TYPE_HIRELING_SKILL = 23,
	OFFER_TYPE_HIRELING_OUTFIT = 24,
	OFFER_TYPE_HUNTINGSLOT = 25,
	OFFER_TYPE_ITEM_BED = 26,
	OFFER_TYPE_ITEM_UNIQUE = 27,
	OFFER_TYPE_WEEKLYTASKEXPANSION = 28,
	OFFER_TYPE_BANKING_LICENSE = 29,
}

GameStore.SubActions = {
	PREY_THIRDSLOT_REAL = 0,
	PREY_WILDCARD = 1,
	INSTANT_REWARD = 2,
	CHARM_EXPANSION = 3,
	BLESSING_SOLITUDE = 4,
	BLESSING_PHOENIX = 5,
	BLESSING_SUNS = 6,
	BLESSING_SPIRITUAL = 7,
	BLESSING_EMBRACE = 8,
	BLESSING_BLOOD = 9,
	BLESSING_HEART = 10,
	BLESSING_ALL_PVE = 11,
	BLESSING_TWIST = 12,
	TASKHUNTING_THIRDSLOT = 13,
	BLESSING_ALL_PVP = 14,
	PREY_THIRDSLOT_REDIRECT = 15,
	WEEKLY_TASK_EXPANSION = 16,
}

GameStore.ActionType = {
	OPEN_HOME = 0,
	OPEN_PREMIUM_BOOST = 1,
	OPEN_CATEGORY = 2,
	OPEN_USEFUL_THINGS = 3,
	OPEN_OFFER = 4,
	OPEN_SEARCH = 5,
}

GameStore.CoinType = {
	Coin = 0,
	Transferable = 1,
}

GameStore.Storages = {
	expBoostCount = 51052,
}

GameStore.ConverType = {
	SHOW_NONE = 0,
	SHOW_MOUNT = 1,
	SHOW_OUTFIT = 2,
	SHOW_ITEM = 3,
	SHOW_HIRELING = 4,
}

GameStore.ConfigureOffers = {
	SHOW_NORMAL = 0,
	SHOW_CONFIGURE = 1,
}

function convertType(type)
	local types = {
		[GameStore.OfferTypes.OFFER_TYPE_OUTFIT] = GameStore.ConverType.SHOW_OUTFIT,
		[GameStore.OfferTypes.OFFER_TYPE_OUTFIT_ADDON] = GameStore.ConverType.SHOW_OUTFIT,
		[GameStore.OfferTypes.OFFER_TYPE_MOUNT] = GameStore.ConverType.SHOW_MOUNT,
		[GameStore.OfferTypes.OFFER_TYPE_ITEM] = GameStore.ConverType.SHOW_ITEM,
		[GameStore.OfferTypes.OFFER_TYPE_STACKABLE] = GameStore.ConverType.SHOW_ITEM,
		[GameStore.OfferTypes.OFFER_TYPE_HOUSE] = GameStore.ConverType.SHOW_ITEM,
		[GameStore.OfferTypes.OFFER_TYPE_CHARGES] = GameStore.ConverType.SHOW_ITEM,
		[GameStore.OfferTypes.OFFER_TYPE_HIRELING] = GameStore.ConverType.SHOW_HIRELING,
		[GameStore.OfferTypes.OFFER_TYPE_ITEM_BED] = GameStore.ConverType.SHOW_NONE,
		[GameStore.OfferTypes.OFFER_TYPE_ITEM_UNIQUE] = GameStore.ConverType.SHOW_ITEM,
		[GameStore.OfferTypes.OFFER_TYPE_BANKING_LICENSE] = GameStore.ConverType.SHOW_ITEM,
	}

	if not types[type] then
		return GameStore.ConverType.SHOW_NONE
	end

	return types[type]
end

function useOfferConfigure(type)
	local types = {
		[GameStore.OfferTypes.OFFER_TYPE_NAMECHANGE] = GameStore.ConfigureOffers.SHOW_CONFIGURE,
		[GameStore.OfferTypes.OFFER_TYPE_HIRELING] = GameStore.ConfigureOffers.SHOW_CONFIGURE,
		[GameStore.OfferTypes.OFFER_TYPE_HIRELING_NAMECHANGE] = GameStore.ConfigureOffers.SHOW_CONFIGURE,
		[GameStore.OfferTypes.OFFER_TYPE_HIRELING_SEXCHANGE] = GameStore.ConfigureOffers.SHOW_CONFIGURE,
	}

	if not types[type] then
		return GameStore.ConfigureOffers.SHOW_NORMAL
	end

	return types[type]
end

GameStore.ClientOfferTypes = {
	CLIENT_STORE_OFFER_OTHER = 0,
	CLIENT_STORE_OFFER_NAMECHANGE = 1,
	CLIENT_STORE_OFFER_HIRELING = 3,
}

GameStore.HistoryTypes = {
	HISTORY_TYPE_NONE = 0,
	HISTORY_TYPE_GIFT = 1,
	HISTORY_TYPE_REFUND = 2,
}

GameStore.States = {
	STATE_NONE = 0,
	STATE_NEW = 1,
	STATE_SALE = 2,
	STATE_TIMED = 3,
}

GameStore.StoreErrors = {
	STORE_ERROR_PURCHASE = 0,
	STORE_ERROR_NETWORK = 1,
	STORE_ERROR_HISTORY = 2,
	STORE_ERROR_TRANSFER = 3,
	STORE_ERROR_INFORMATION = 4,
}

GameStore.ServiceTypes = {
	SERVICE_STANDERD = 0,
	SERVICE_OUTFITS = 3,
	SERVICE_MOUNTS = 4,
	SERVICE_BLESSINGS = 5,
}

GameStore.SendingPackets = {
	S_CoinBalance = 0xDF, -- 223
	S_StoreError = 0xE0, -- 224
	S_RequestPurchaseData = 0xE1, -- 225
	S_CoinBalanceUpdating = 0xF2, -- 242
	S_OpenStore = 0xFB, -- 251
	S_StoreOffers = 0xFC, -- 252
	S_OpenTransactionHistory = 0xFD, -- 253
	S_CompletePurchase = 0xFE, -- 254
}

GameStore.RecivedPackets = {
	C_StoreEvent = 0xE9, -- 233
	C_TransferCoins = 0xEF, -- 239
	C_ParseHirelingName = 0xEC, -- 236
	C_OpenStore = 0xFA, -- 250
	C_RequestStoreOffers = 0xFB, -- 251
	C_BuyStoreOffer = 0xFC, -- 252
	C_OpenTransactionHistory = 0xFD, -- 253
	C_RequestTransactionHistory = 0xFE, -- 254
}

GameStore.ExpBoostValues = {
	[1] = 30,
	[2] = 45,
	[3] = 90,
	[4] = 180,
	[5] = 360,
}

GameStore.DefaultValues = {
	DEFAULT_VALUE_ENTRIES_PER_PAGE = 26,
}

GameStore.DefaultDescriptions = {
	OUTFIT = { "This outfit looks nice. Only high-class people are able to wear it!", "An outfit that was created to suit you. We are sure you'll like it.", "Legend says only smart people should wear it, otherwise you will burn!" },
	MOUNT = { "This is a fantastic mount that helps to become faster, try it!", "The first rider of this mount became the leader of his country! legends say that." },
	NAMECHANGE = { "Are you hunted? Tired of that? Get a new name, a new life!", "A new name to suit your needs!" },
	SEXCHANGE = { "Bored of your character's sex? Get a new sex for him now!!" },
	EXPBOOST = { "Are you tired of leveling slow? try it!" },
	PREYSLOT = {
		"It's hunting season! Activate a prey to gain a bonus when hunting a certain monster. Every character can purchase one Permanent Prey Slot, which enables the activation of an additional prey. \nIf you activate a prey, you can select one monster out of nine. The bonus for your prey will be selected randomly from one of the following: damage boost, damage reduction, bonus XP, improved loot. The bonus value may range from 5% to 50%. Your prey will be active for 2 hours hunting time: the duration of an active prey will only be reduced while you are hunting.",
	},
	PREYBONUS = {
		"You activated a prey but do not like the randomly selected bonus? Roll for a new one! Here you can purchase five Prey Bonus Rerolls! \nA Bonus Reroll allows you to get a bonus with a higher value (max. 50%). The bonus for your prey will be selected randomly from one of the following: damage boost, damage reduction, bonus XP, improved loot. The 2 hours hunting time will start anew once you have rolled for a new bonus. Your prey monster will stay the same.",
	},
	TEMPLE = { "Need a quick way home? Buy this transportation service to get instantly teleported to your home temple. \n\nNote, you cannot use this service while having a battle sign or a protection zone block. Further, the service will not work in no-logout zones or close to your home temple." },
}

GameStore.ItemLimit = {
	PREY_WILDCARD = 50,
	INSTANT_REWARD_ACCESS = 90,
	EXPBOOST = 6,
	HIRELING = 10,
}

--==Parsing==--
GameStore.isItsPacket = function(byte)
	for k, v in pairs(GameStore.RecivedPackets) do
		if v == byte then
			return true
		end
	end
	return false
end

function GameStore.fuzzySearchOffer(searchString)
	local results = {}
	for i, category in ipairs(GameStore.Categories) do
		if category.offers then
			for j, offer in ipairs(category.offers) do
				if string.match(offer.name:lower(), searchString:lower()) then
					table.insert(results, offer)
				end
			end
		end
	end
	return results
end

-- The error code is mandatory: it tells the client whether the purchase was refused (PURCHASE)
-- or may have been charged (NETWORK). See docs/store-protocol.md.
local function queueSendStoreAlertToUser(message, delay, playerId, storeErrorCode)
	addPlayerEvent(sendStoreError, delay, playerId, storeErrorCode, message)
end

local sendStorePreloadBatch

-- Typed purchase errors, thrown inside the parseBuyStoreOffer pcall.
-- reject: the purchase was refused and nothing was charged (or the charge was refunded).
function GameStore.reject(message)
	error({ storeError = GameStore.StoreErrors.STORE_ERROR_PURCHASE, message = message })
end

-- uncertain: coins may have been taken without delivery; the client points the player to the history.
function GameStore.uncertain(message)
	error({ storeError = GameStore.StoreErrors.STORE_ERROR_NETWORK, message = message })
end

function onRecvbyte(player, msg, byte)
	-- Every buy request must end with a store response, otherwise the client waits forever
	local isBuyRequest = byte == GameStore.RecivedPackets.C_BuyStoreOffer
	if player:getVocation():getId() == 0 and not GameStore.haveCategoryRook() then
		if isBuyRequest then
			queueSendStoreAlertToUser("Store don't have offers for rookgaard citizen.", 250, player:getId(), GameStore.StoreErrors.STORE_ERROR_INFORMATION)
		end
		return player:sendCancelMessage("Store don't have offers for rookgaard citizen.")
	end

	-- The UI exhaust is handled only here; buy requests get it passed along so that step 2 of a
	-- configurable purchase (name/sex already chosen) is not blocked by the exhaust of step 1
	local isExhausted = not player:canDoExAction()
	if isExhausted and not isBuyRequest then
		player:sendCancelMessage("You are exhausted.")
		return
	end

	if byte == GameStore.RecivedPackets.C_StoreEvent then
		-- CIP StoreEvent (C 0xE9): single event-type byte; unused here.
		msg:getByte()
	elseif byte == GameStore.RecivedPackets.C_ParseHirelingName then
		-- CIP SetHirelingName (C 0xEC): name for a pending HirelingNameChange (S 0xDB).
		parseSetHirelingName(player:getId(), msg)
	elseif byte == GameStore.RecivedPackets.C_TransferCoins then
		parseTransferableCoins(player:getId(), msg)
	elseif byte == GameStore.RecivedPackets.C_OpenStore then
		parseOpenStore(player:getId(), msg)
	elseif byte == GameStore.RecivedPackets.C_RequestStoreOffers then
		parseRequestStoreOffers(player:getId(), msg)
	elseif byte == GameStore.RecivedPackets.C_BuyStoreOffer then
		parseBuyStoreOffer(player:getId(), msg, isExhausted)
	elseif byte == GameStore.RecivedPackets.C_OpenTransactionHistory then
		parseOpenTransactionHistory(player:getId(), msg)
	elseif byte == GameStore.RecivedPackets.C_RequestTransactionHistory then
		parseRequestTransactionHistory(player:getId(), msg)
	end

	if isExhausted then
		return true
	end

	local exhausted = configManager.getNumber(configKeys.UI_ACTIONS_DELAY_INTERVAL)
	player:setNextExAction(exhausted)
	return true
end

function parseTransferableCoins(playerId, msg)
	local player = Player(playerId)
	if not player then
		return false
	end

	local reciver = msg:getString()
	local amount = msg:getU32()

	if player:getTransferableCoins() < amount then
		return addPlayerEvent(sendStoreError, 350, playerId, GameStore.StoreErrors.STORE_ERROR_TRANSFER, "You don't have this amount of coins.")
	end

	if reciver:lower() == player:getName():lower() then
		return addPlayerEvent(sendStoreError, 350, playerId, GameStore.StoreErrors.STORE_ERROR_TRANSFER, "You can't transfer coins to yourself.")
	end

	local resultId = db.storeQuery("SELECT `account_id` FROM `players` WHERE `name` = " .. db.escapeString(reciver:lower()) .. "")
	if not resultId then
		return addPlayerEvent(sendStoreError, 350, playerId, GameStore.StoreErrors.STORE_ERROR_TRANSFER, "We couldn't find that player.")
	end

	local accountId = Result.getNumber(resultId, "account_id")
	Result.free(resultId)
	if accountId == player:getAccountId() then
		return addPlayerEvent(sendStoreError, 350, playerId, GameStore.StoreErrors.STORE_ERROR_TRANSFER, "You cannot transfer coin to a character in the same account.")
	end

	if not player:transferStoreCoins(accountId, amount, reciver) then
		return addPlayerEvent(sendStoreError, 350, playerId, GameStore.StoreErrors.STORE_ERROR_TRANSFER, "The transfer could not be completed. No coins were transferred.")
	end
	addPlayerEvent(sendStorePurchaseSuccessful, 550, playerId, "You have transferred " .. amount .. " coins to " .. reciver .. " successfully")
	openStore(playerId)
end

function parseOpenStore(playerId, msg)
	openStore(playerId)

	local category = GameStore.Categories and GameStore.Categories[1] or nil
	if category then
		addPlayerEvent(parseRequestStoreOffers, 50, playerId)
	end
end

function parseRequestStoreOffers(playerId, msg)
	local player = Player(playerId)
	if not player then
		return false
	end

	local actionType = msg:getByte()
	local oldProtocol = player:getClient().version < 1200

	if oldProtocol then
		local stringParam = msg:getString()
		local category = GameStore.getCategoryByName(stringParam)
		if category then
			addPlayerEvent(sendShowStoreOffersOnOldProtocol, 350, playerId, category)
		end
	elseif actionType == GameStore.ActionType.OPEN_CATEGORY then
		local stringParam = msg:getString()
		local category = GameStore.getCategoryByName(stringParam)
		if category then
			addPlayerEvent(sendShowStoreOffers, 50, playerId, category)
		end
	elseif actionType == GameStore.ActionType.OPEN_HOME then
		sendHomePage(player:getId())
		if category then
			addPlayerEvent(sendShowStoreOffers, 50, playerId, "Home Offers")
		end
	elseif actionType == GameStore.ActionType.OPEN_PREMIUM_BOOST then
		local subAction = msg:getByte()
		local category = nil

		local premiumCategoryName = "Premium Time"
		if configManager.getBoolean(configKeys.VIP_SYSTEM_ENABLED) then
			premiumCategoryName = "VIP Shop"
		end
		if subAction == 0 then
			category = GameStore.getCategoryByName(premiumCategoryName)
		else
			category = GameStore.getCategoryByName("Boosts")
		end

		if category then
			addPlayerEvent(sendShowStoreOffers, 50, playerId, category)
		end
	elseif actionType == GameStore.ActionType.OPEN_USEFUL_THINGS then
		local subAction = msg:getByte()
		local offerId = subAction
		local category = nil
		if subAction == GameStore.SubActions.PREY_THIRDSLOT_REAL then
			offerId = GameStore.SubActions.PREY_THIRDSLOT_REDIRECT
		elseif subAction == GameStore.SubActions.TASKHUNTING_THIRDSLOT then
			offerId = GameStore.SubActions.WEEKLY_TASK_EXPANSION
		elseif subAction == GameStore.SubActions.WEEKLY_TASK_EXPANSION then
			offerId = GameStore.SubActions.WEEKLY_TASK_EXPANSION
		end

		if offerId >= GameStore.SubActions.BLESSING_TWIST and offerId <= GameStore.SubActions.BLESSING_ALL_PVP then
			category = GameStore.getCategoryByName("Blessings")
		else
			category = GameStore.getCategoryByName("Useful Things")
		end
		if category then
			addPlayerEvent(sendShowStoreOffers, 50, playerId, category, offerId)
		end
	elseif actionType == GameStore.ActionType.OPEN_OFFER then
		local offerId = msg:getU32()
		local category = GameStore.getCategoryByOffer(offerId)
		if category then
			addPlayerEvent(sendShowStoreOffers, 50, playerId, category, offerId)
		end
	elseif actionType == GameStore.ActionType.OPEN_SEARCH then
		local searchString = msg:getString()
		local results = GameStore.fuzzySearchOffer(searchString)
		if not results or #results == 0 then
			return addPlayerEvent(sendStoreError, 250, playerId, GameStore.StoreErrors.STORE_ERROR_INFORMATION, 'No results found for "' .. searchString .. '".')
		end

		local searchResultsCategory = {
			name = "Search",
			offers = results,
		}

		addPlayerEvent(sendShowStoreOffers, 250, playerId, searchResultsCategory)
	end
end

-- Used on cyclopedia store summary
local function insertPlayerTransactionSummary(player, offer)
	local id = offer.id
	if offer.type == GameStore.OfferTypes.OFFER_TYPE_HOUSE then
		id = offer.itemtype
	elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_BLESSINGS then
		id = offer.blessid
	end
	player:createTransactionSummary(offer.type, math.max(1, offer.count or 1), id)
end

-- XP Boost price in a single place. Before, the store window used ExpBoostValues[count] without
-- normalizing the counter (-1 or 0 = nil -> fell back to offer.price), while the purchase normalized it
-- and WROTE the price into the catalog offer (offer.price, shared by everyone). After someone bought
-- their 5th boost, a player who never bought one saw 360 in the window, the balance check asked for 360
-- and the message said "for 360 coins", but only 30 were charged.
function GameStore.getExpBoostPrice(player)
	local count = player:getStorageValue(GameStore.Storages.expBoostCount)
	if count == -1 or count == 0 or count > 5 then
		count = 1
	end
	return GameStore.ExpBoostValues[count], count
end

local transactionSummaryTypes = {
	GameStore.OfferTypes.OFFER_TYPE_HOUSE,
	GameStore.OfferTypes.OFFER_TYPE_EXPBOOST,
	GameStore.OfferTypes.OFFER_TYPE_PREYBONUS,
	GameStore.OfferTypes.OFFER_TYPE_BLESSINGS,
	GameStore.OfferTypes.OFFER_TYPE_ALLBLESSINGS,
	GameStore.OfferTypes.OFFER_TYPE_INSTANT_REWARD_ACCESS,
}

-- Purchase pattern (docs/store-protocol.md, D1): validate -> charge -> deliver -> refund if delivery fails.
-- Runs inside the parseBuyStoreOffer pcall and throws GameStore.reject/uncertain on failure.
-- handlers:
--   validate(player, offer)             only reads state; refuses with GameStore.reject before any charge
--   deliver(player, offer, delivered)    only effects; records what it created in `delivered` and throws on failure
--   undo(player, offer, delivered)       removes what deliver recorded (partial delivery included)
--   desc                                 extra history description passed to makeCoinTransaction
--   message(player, offer, charge, delivered) success message (default "You have purchased X for N coins.")
--   summary(player, offer)               cyclopedia summary (default for the transactionSummaryTypes)
-- Returns the `delivered` table and the charge details after the success message was queued.
function GameStore.runPurchase(player, offer, handlers)
	if handlers.validate then
		handlers.validate(player, offer)
	end

	local charged, charge = player:makeCoinTransaction(offer, handlers.desc)
	if not charged then
		player:showInfoModal("Error", "Purchase transaction error")
		GameStore.reject("Purchase transaction error. Nothing was charged.")
	end

	local delivered = {}
	local deliverOk, deliverError = pcall(handlers.deliver, player, offer, delivered)
	if not deliverOk then
		local reason = type(deliverError) == "table" and deliverError.message or "Your purchase could not be delivered."
		if type(deliverError) ~= "table" then
			logger.warn("[GameStore.runPurchase] - Delivery of '{}' failed due to a script error. Stacktrace: {}", offer.name, deliverError)
		end

		if handlers.undo then
			local undoOk, undoError = pcall(handlers.undo, player, offer, delivered)
			if not undoOk then
				-- Refunding now could leave the delivery with the player for free: keep the charge for support to review
				logger.error("[GameStore.runPurchase] - Could not undo the partial delivery of '{}' for player {} (account {}); the charge was kept. Error: {}", offer.name, player:getName(), player:getAccountId(), type(undoError) == "table" and undoError.message or undoError)
				GameStore.uncertain("Your purchase could not be completed. Please check your transaction history and contact support.")
			end
		end

		if player:refundCoinTransaction(offer, charge) then
			GameStore.reject(reason .. " Nothing was charged.")
		end

		logger.error("[GameStore.runPurchase] - Refund of '{}' failed for player {} (account {}, {} coins)", offer.name, player:getName(), player:getAccountId(), charge and charge.price or offer.price)
		GameStore.uncertain("Your purchase could not be delivered and the refund failed. Please check your transaction history and contact support.")
	end

	if handlers.summary then
		handlers.summary(player, offer)
	elseif table.contains(transactionSummaryTypes, offer.type) then
		insertPlayerTransactionSummary(player, offer)
	end

	local playerId = player:getId()
	local message
	if handlers.message then
		message = handlers.message(player, offer, charge, delivered)
	else
		message = string.format("You have purchased %s for %d coins.", offer.name, charge and charge.price or offer.price)
	end
	sendUpdatedStoreBalances(playerId)
	addPlayerEvent(sendStorePurchaseSuccessful, 650, playerId, message)
	return delivered, charge
end

-- Offer types already migrated to GameStore.runPurchase, by offer type
GameStore.PurchaseHandlers = {}

function parseBuyStoreOffer(playerId, msg, isExhausted)
	local player = Player(playerId)
	if not player then
		return false
	end

	local id = msg:getU32()
	local offer = GameStore.getOfferById(id)
	local productType = msg:getByte()
	-- Only a fresh request is blocked by the exhaust; step 2 (productType > 0) completes a purchase already started
	if isExhausted and productType == GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_OTHER then
		player:sendCancelMessage("You are exhausted.")
		return queueSendStoreAlertToUser("You are exhausted.", 250, playerId, GameStore.StoreErrors.STORE_ERROR_INFORMATION)
	end

	if not offer then
		return queueSendStoreAlertToUser("This offer is unavailable [1]", 350, playerId, GameStore.StoreErrors.STORE_ERROR_PURCHASE)
	end

	-- All guarding conditions under which the offer should not be processed must be included here
	if
		not table.contains(GameStore.OfferTypes, offer.type) -- we've got an invalid offer type
		or (player:getVocation():getId() == 0) and (not GameStore.haveOfferRook(id)) -- we don't have such offer
		or (offer.type == GameStore.OfferTypes.OFFER_TYPE_NONE) -- offer is disabled
		or (
			offer.type ~= GameStore.OfferTypes.OFFER_TYPE_NAMECHANGE
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_EXPBOOST
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_PREYBONUS
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_PREYSLOT
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_HUNTINGSLOT
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_WEEKLYTASKEXPANSION
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_TEMPLE
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_SEXCHANGE
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_INSTANT_REWARD_ACCESS
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_HIRELING
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_HIRELING_NAMECHANGE
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_HIRELING_SEXCHANGE
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_HIRELING_SKILL
			and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_HIRELING_OUTFIT
			and not offer.id
		)
	then
		return queueSendStoreAlertToUser("This offer is unavailable [1]", 350, playerId, GameStore.StoreErrors.STORE_ERROR_PURCHASE)
	end

	-- At this point the purchase is assumed to be formatted correctly
	local offerPrice = offer.type == GameStore.OfferTypes.OFFER_TYPE_EXPBOOST and GameStore.getExpBoostPrice(player) or offer.price
	local offerCoinType = offer.coinType
	if offer.type == GameStore.OfferTypes.OFFER_TYPE_NAMECHANGE and player:kv():get("namelock") then
		offerPrice = 0
	end
	-- Check if offer can be honored
	if offerPrice > 0 and not player:canPayForOffer(offerPrice, offerCoinType) then
		return queueSendStoreAlertToUser("You don't have enough coins. Your purchase has been cancelled.", 250, playerId, GameStore.StoreErrors.STORE_ERROR_PURCHASE)
	end

	-- Use pcall to catch unhandled errors and send an alert to the user because the client expects it at all times; (OTClient will unlock UI)
	-- Handled errors are thrown with GameStore.reject/uncertain to indicate that the purchase has failed;
	-- they carry the storeError code sent to the client, unhandled errors do not
	local purchaseHandlers = GameStore.PurchaseHandlers[offer.type]
	local pcallOk, pcallError = pcall(function()
		if purchaseHandlers then
			-- Migrated offer types: charge, delivery, refund and the success message happen in runPurchase
			GameStore.runPurchase(player, offer, purchaseHandlers)
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_PREMIUM then
			GameStore.processPremiumPurchase(player, offer)
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_NAMECHANGE then
			-- The name only comes with the configured step; step 1 carries no payload
			local newName = productType == GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_NAMECHANGE and msg:getString() or ""
			GameStore.processNameChangePurchase(player, offer, productType, newName)
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_HIRELING then
			local hirelingName, sex = "", nil
			if productType == GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_HIRELING then
				hirelingName = msg:getString()
				sex = msg:getByte()
			end
			GameStore.processHirelingPurchase(player, offer, productType, hirelingName, sex)
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_HIRELING_NAMECHANGE then
			local hirelingName = productType == GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_NAMECHANGE and msg:getString() or ""
			GameStore.processHirelingChangeNamePurchase(player, offer, productType, hirelingName)
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_HIRELING_SEXCHANGE then
			GameStore.processHirelingChangeSexPurchase(player, offer)
		else
			-- This should never happen by our convention, but just in case the guarding condition is messed up...
			GameStore.reject("This offer is unavailable [2]")
		end
	end)

	if not pcallOk then
		local alertMessage = "Something went wrong. Your purchase has been cancelled."
		local storeError = GameStore.StoreErrors.STORE_ERROR_NETWORK
		if type(pcallError) == "table" and pcallError.storeError then
			alertMessage, storeError = pcallError.message, pcallError.storeError
		else
			-- unhandled error: the script may have stopped after charging, so the result is uncertain
			logger.warn("[parseBuyStoreOffer] - Purchase failed due to an unhandled script error. Stacktrace: {}", pcallError)
		end

		return queueSendStoreAlertToUser(alertMessage, 500, playerId, storeError)
	end

	if purchaseHandlers then
		return true
	end

	local configure = useOfferConfigure(offer.type)
	if configure ~= GameStore.ConfigureOffers.SHOW_CONFIGURE then
		if offer.type ~= GameStore.OfferTypes.OFFER_TYPE_PREMIUM and not player:makeCoinTransaction(offer) then
			player:showInfoModal("Error", "Purchase transaction error")
			return queueSendStoreAlertToUser("Purchase transaction error", 350, playerId, GameStore.StoreErrors.STORE_ERROR_PURCHASE)
		end

		local message = string.format("You have purchased %s for %d coins.", offer.name, offerPrice)
		sendUpdatedStoreBalances(playerId)
		return addPlayerEvent(sendStorePurchaseSuccessful, 650, playerId, message)
	end

	return true
end

-- Both functions use same formula!
function parseOpenTransactionHistory(playerId, msg)
	local player = Player(playerId)
	if not player then
		return
	end

	local page = 1
	GameStore.DefaultValues.DEFAULT_VALUE_ENTRIES_PER_PAGE = msg:getByte()
	sendStoreTransactionHistory(playerId, page, GameStore.DefaultValues.DEFAULT_VALUE_ENTRIES_PER_PAGE)
end

function parseRequestTransactionHistory(playerId, msg)
	local player = Player(playerId)
	if not player then
		return
	end

	local page = msg:getU32()
	sendStoreTransactionHistory(playerId, page + 1, GameStore.DefaultValues.DEFAULT_VALUE_ENTRIES_PER_PAGE)
end

local function getCategoriesRook()
	local tmpTable, count = {}, 0
	for i, v in pairs(GameStore.Categories) do
		if v.rookgaard then
			tmpTable[#tmpTable + 1] = v
			count = count + 1
		end
	end

	return tmpTable, count
end

--==Sending==--
function openStore(playerId)
	local player = Player(playerId)
	if not player then
		return false
	end

	if not GameStore.Categories then
		return false
	end

	local oldProtocol = player:getClient().version < 1200
	local msg = NetworkMessage()
	msg:addByte(GameStore.SendingPackets.S_OpenStore)
	if oldProtocol then
		msg:addByte(0x00)
	end

	local GameStoreCategories, GameStoreCount = nil, 0
	if player:getVocation():getId() == 0 then
		GameStoreCategories, GameStoreCount = getCategoriesRook()
	else
		GameStoreCategories, GameStoreCount = GameStore.Categories, #GameStore.Categories
	end
	local addCategory = function(category)
		msg:addString(category.name, "openStore - category.name")
		if oldProtocol then
			msg:addString(category.description, "openStore - category.description")
		end

		msg:addByte(category.state or GameStore.States.STATE_NONE)
		local size = #category.icons > 255 and 255 or #category.icons
		msg:addByte(size)
		for _, icon in ipairs(category.icons) do
			if size > 0 then
				msg:addString(icon, "openStore - icon")
				size = size - 1
			end
		end

		if category.parent then
			msg:addString(category.parent, "openStore - category.parent")
		else
			msg:addU16(0)
		end
	end

	if GameStoreCategories then
		msg:addU16(GameStoreCount)
		for _, category in ipairs(GameStoreCategories) do
			addCategory(category)
		end
		msg:sendToPlayer(player)
		sendStoreBalanceUpdating(playerId, true)
	end
end

function sendOfferDescription(player, offerId, description)
	local msg = NetworkMessage()
	msg:addByte(0xEA)
	msg:addU32(offerId)
	msg:addString(description, "sendOfferDescription - description")
	msg:sendToPlayer(player)
end

function Player.canBuyOffer(self, offer)
	local disabled, disabledReason = 0, ""
	if offer.disabled or not offer.type then
		disabled = 1
	end

	if
		offer.type ~= GameStore.OfferTypes.OFFER_TYPE_NAMECHANGE
		and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_EXPBOOST
		and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_PREYSLOT
		and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_HUNTINGSLOT
		and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_PREYBONUS
		and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_TEMPLE
		and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_SEXCHANGE
		and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_HIRELING_SKILL
		and offer.type ~= GameStore.OfferTypes.OFFER_TYPE_HIRELING_OUTFIT
		and not offer.id
	then
		disabled = 1
	end

	if disabled == 1 and offer.disabledReason then
		-- dynamic disable
		disabledReason = offer.disabledReason
	end

	if disabled ~= 1 then
		if offer.type == GameStore.OfferTypes.OFFER_TYPE_BANKING_LICENSE then
			if self:getBankingLicense() then
				disabled = 1
				disabledReason = "You already have the Banking License on this character."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_ITEM_UNIQUE then
			local item = self:getItemById(offer.itemtype, true)
			if item then
				disabled = 1
				disabledReason = "You already have a " .. ItemType(item:getId()):getName() .. "."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_BLESSINGS then
			if self:getBlessingCount(offer.blessid) >= 5 then
				disabled = 1
				disabledReason = "You reached the maximum amount for this blessing."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_ALLBLESSINGS then
			for i = 1, 8 do
				if self:getBlessingCount(i) >= 5 then
					disabled = 1
					disabledReason = "You already have all Blessings."
					break
				end
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_OUTFIT or offer.type == GameStore.OfferTypes.OFFER_TYPE_OUTFIT_ADDON then
			local outfitLookType
			if self:getSex() == PLAYERSEX_MALE then
				outfitLookType = offer.sexId.male
			else
				outfitLookType = offer.sexId.female
			end

			if outfitLookType then
				if offer.type == GameStore.OfferTypes.OFFER_TYPE_OUTFIT and self:hasOutfit(outfitLookType) then
					disabled = 1
					disabledReason = "You already have this outfit."
				elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_OUTFIT_ADDON then
					if self:hasOutfit(outfitLookType) then
						if self:hasOutfit(outfitLookType, offer.addon) then
							disabled = 1
							disabledReason = "You already have this addon."
						end
					else
						disabled = 1
						disabledReason = "You don't have the outfit, you can't buy the addon."
					end
				end
			else
				disabled = 1
				disabledReason = "The offer is fake."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_MOUNT then
			if self:hasMount(offer.id) then
				disabled = 1
				disabledReason = "You already have this mount."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_INSTANT_REWARD_ACCESS then
			if self:getCollectionTokens() >= GameStore.ItemLimit.INSTANT_REWARD_ACCESS then
				disabled = 1
				disabledReason = "You already have maximum of reward tokens."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_PREYBONUS then
			if self:getPreyCards() >= GameStore.ItemLimit.PREY_WILDCARD then
				disabled = 1
				disabledReason = "You already have maximum of prey wildcards."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_CHARMS then
			if self:charmExpansion() then
				disabled = 1
				disabledReason = "You already have charm expansion."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_HUNTINGSLOT then
			if self:taskHuntingThirdSlot() then
				disabled = 1
				disabledReason = "You already have 3 slots released."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_WEEKLYTASKEXPANSION then
			if self:weeklyTaskExpansion() then
				disabled = 1
				disabledReason = "You already have the Permanent Weekly Task Expansion."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_PREYSLOT then
			if self:preyThirdSlot() then
				disabled = 1
				disabledReason = "You already have 3 slots released."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_EXPBOOST then
			if self:getStorageValue(GameStore.Storages.expBoostCount) == GameStore.ItemLimit.EXPBOOST then
				disabled = 1
				disabledReason = "You can't buy XP Boost for today."
			end
			if self:getXpBoostTime() > 0 then
				disabled = 1
				disabledReason = "You already have an active XP boost."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_HIRELING then
			if self:getHirelingsCount() >= GameStore.ItemLimit.HIRELING then
				disabled = 1
				disabledReason = "You already have bought the maximum number of allowed hirelings."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_HIRELING_SKILL then
			if self:hasHirelingSkill(GetHirelingSkillNameById(offer.id)) then
				disabled = 1
				disabledReason = "This skill is already unlocked."
			end
			if self:getHirelingsCount() <= 0 then
				disabled = 1
				disabledReason = "You need to have a hireling."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_HIRELING_OUTFIT then
			if self:hasHirelingOutfit(GetHirelingOutfitNameById(offer.id)) then
				disabled = 1
				disabledReason = "This hireling outfit is already unlocked."
			end
			if self:getHirelingsCount() <= 0 then
				disabled = 1
				disabledReason = "You need to have a hireling."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_HIRELING_NAMECHANGE then
			if self:getHirelingsCount() <= 0 then
				disabled = 1
				disabledReason = "You need to have a hireling."
			elseif #self:getHirelingsInLamp() == 0 then
				disabled = 1
				disabledReason = "Your hireling must be inside his/her lamp."
			end
		elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_HIRELING_SEXCHANGE then
			if self:getHirelingsCount() <= 0 then
				disabled = 1
				disabledReason = "You need to have a hireling."
			end
		end
	end

	return { disabled = disabled, disabledReason = disabledReason }
end

function Player.canReceiveStoreItems(self, offerId, offerCount)
	local inbox = self:getStoreInbox()
	if not inbox then
		return false, "No store inbox found."
	end

	local itemType = ItemType(offerId)
	local slotsNeeded = offerCount or 1
	if itemType and itemType:isStackable() then
		slotsNeeded = math.ceil(slotsNeeded / itemType:getStackSize())
	end

	local inboxItems = inbox:getItems(true)
	local slotsOccupied = #inboxItems
	local maxCapacity = inbox:getMaxCapacity()

	if slotsOccupied + slotsNeeded > maxCapacity then
		local slotsAvailable = maxCapacity - slotsOccupied
		return false, string.format("Not enough free slots in your store inbox. You need %d more slot(s). Currently occupied: %d/%d", slotsNeeded - slotsAvailable, slotsOccupied, maxCapacity)
	end

	local totalWeight = itemType:getWeight(offerCount or 1)
	if self:getFreeCapacity() < totalWeight then
		return false, "Please make sure you have enough free capacity to hold this item."
	end

	return true, ""
end

function sendShowStoreOffers(playerId, category, redirectId, suppressIndicators)
	local player = Player(playerId)
	if not player then
		return false
	end

	local oldProtocol = player:getClient().version < 1200

	local msg = NetworkMessage()
	local haveSaleOffer = 0
	msg:addByte(GameStore.SendingPackets.S_StoreOffers)
	msg:addString(category.name, "sendShowStoreOffers - category.name")

	local categoryLimit = 65535
	if oldProtocol then
		categoryLimit = 30
	elseif category.offers then
		categoryLimit = #category.offers > categoryLimit and categoryLimit or #category.offers
	else
		categoryLimit = 0
	end

	if not oldProtocol then
		msg:addU32(redirectId or 0)
		msg:addByte(0) -- Window Type
		msg:addByte(0) -- Collections Size
		msg:addU16(0) -- Collection Name
	end

	if not category.offers then
		msg:addU16(0) -- Disable reasons
		msg:addU16(0) -- Offers
		msg:sendToPlayer(player)
		return true
	end

	local disableReasons = {}
	local offers = {}
	local count = 0
	for k, offer in ipairs(category.offers) do
		local name = offer.name or "Something Special"
		if not offers[name] then
			offers[name] = {}
			count = count + 1
			offers[name].offers = {}
			offers[name].state = offer.state
			offers[name].id = offer.id
			offers[name].type = offer.type
			offers[name].icons = offer.icons
			offers[name].basePrice = offer.basePrice
			offers[name].description = offer.description
			if offer.sexId then
				offers[name].sexId = offer.sexId
			end
			if offer.itemtype then
				offers[name].itemtype = offer.itemtype
			end
		end

		local canBuy = player:canBuyOffer(offer)
		if canBuy.disabled == 1 then
			for index, disableTable in ipairs(disableReasons) do
				if canBuy.disabledReason == disableTable.reason then
					offer.disabledReadonIndex = index
				end
			end

			if offer.disabledReadonIndex == nil then
				offer.disabledReadonIndex = #disableReasons
				table.insert(disableReasons, canBuy.disabledReason)
			end
		end

		table.insert(offers[name].offers, offer)
	end

	msg:addU16(#disableReasons)
	for _, reason in ipairs(disableReasons) do
		msg:addString(reason, "sendShowStoreOffers - reason")
	end

	if count > categoryLimit then
		count = categoryLimit
	end

	msg:addU16(count)
	for name, offer in pairs(offers) do
		if count > 0 then
			count = count - 1
			msg:addString(name, "sendShowStoreOffers - name")
			msg:addByte(#offer.offers)
			sendOfferDescription(player, offer.id and offer.id or 0xFFFF, offer.description)
			for _, off in ipairs(offer.offers) do
				xpBoostPrice = nil
				if offer.type == GameStore.OfferTypes.OFFER_TYPE_EXPBOOST then
					xpBoostPrice = GameStore.getExpBoostPrice(player)
				end

				nameLockPrice = nil
				if offer.type == GameStore.OfferTypes.OFFER_TYPE_NAMECHANGE and player:kv():get("namelock") then
					nameLockPrice = 0
				end

				msg:addU32(off.id)
				msg:addU16(off.count or off.charges)
				msg:addU32(xpBoostPrice or nameLockPrice or off.price)
				msg:addByte(off.coinType or 0x00)

				msg:addByte((off.disabledReadonIndex ~= nil) and 1 or 0)
				if off.disabledReadonIndex ~= nil then
					msg:addByte(0x01)
					msg:addU16(off.disabledReadonIndex)
					off.disabledReadonIndex = nil -- Reseting the table to nil disable reason
				end

				if off.state then
					if off.state == GameStore.States.STATE_SALE then
						local daySub = off.validUntil - os.date("*t").day
						if daySub >= 0 then
							msg:addByte(off.state)
							msg:addU32(os.time() + daySub * 86400)
							msg:addU32(off.basePrice)
							haveSaleOffer = 1
						else
							msg:addByte(GameStore.States.STATE_NONE)
						end
					else
						msg:addByte(off.state)
					end
				else
					msg:addByte(GameStore.States.STATE_NONE)
				end
			end

			local tryOnType = 0
			local type = convertType(offer.type)

			msg:addByte(type)
			if type == GameStore.ConverType.SHOW_NONE then
				msg:addString(offer.icons[1], "sendShowStoreOffers - offer.icons[1]")
			elseif type == GameStore.ConverType.SHOW_MOUNT then
				local mount = Mount(offer.id)
				msg:addU16(mount:getClientId())

				tryOnType = 1
			elseif type == GameStore.ConverType.SHOW_ITEM then
				msg:addU16(offer.itemtype)
			elseif type == GameStore.ConverType.SHOW_OUTFIT then
				msg:addU16(player:getSex() == PLAYERSEX_FEMALE and offer.sexId.female or offer.sexId.male)
				local outfit = player:getOutfit()
				msg:addByte(outfit.lookHead)
				msg:addByte(outfit.lookBody)
				msg:addByte(outfit.lookLegs)
				msg:addByte(outfit.lookFeet)

				tryOnType = 1
			elseif type == GameStore.ConverType.SHOW_HIRELING then
				if player:getSex() == PLAYERSEX_MALE then
					msg:addByte(1)
				else
					msg:addByte(2)
				end
				msg:addU16(offer.sexId.male)
				msg:addU16(offer.sexId.female)
				local outfit = player:getOutfit()
				msg:addByte(outfit.lookHead)
				msg:addByte(outfit.lookBody)
				msg:addByte(outfit.lookLegs)
				msg:addByte(outfit.lookFeet)
			end

			msg:addByte(tryOnType) -- TryOn Type
			msg:addU16(0) -- Collection (to-do)
			msg:addU16(0) -- Popularity Score (to-do)
			msg:addU32(0) -- State New Until (timestamp)

			local configure = useOfferConfigure(offer.type)
			if configure == GameStore.ConfigureOffers.SHOW_CONFIGURE then
				msg:addByte(1)
			else
				msg:addByte(0)
			end

			msg:addU16(0) -- Products Capacity (unnused)
		end
	end

	if category.name == "Search" then
		msg:addByte(0) -- Too many search results
	end

	if not suppressIndicators then
		player:sendButtonIndication(haveSaleOffer, 1)
	end
	msg:sendToPlayer(player)
	msg:delete()
	return true
end

function sendShowStoreOffersOnOldProtocol(playerId, category)
	local player = Player(playerId)
	if not player then
		return false
	end

	local msg = NetworkMessage()
	local haveSaleOffer = 0
	msg:addByte(GameStore.SendingPackets.S_StoreOffers)
	msg:addString(category.name, "sendShowStoreOffersOnOldProtocol - category.name")

	if not category.offers then
		msg:addU16(0)
		msg:sendToPlayer(player)
		player:sendButtonIndication(haveSaleOffer, 1)
		return
	end

	local limit = 30
	local count = 0
	for _, offer in ipairs(category.offers) do
		if limit > 0 then
			-- Blocking offers that are not on coin currency. On old protocol we cannot change or validate any currency instead the default (Coin)
			if not offer.coinType or offer.coinType == GameStore.CoinType.Coin then
				count = count + 1
			end
			limit = limit - 1
		end
	end

	msg:addU16(count)
	for _, offer in ipairs(category.offers) do
		if count > 0 and offer.coinType == GameStore.CoinType.Coin then
			count = count - 1
			local name = ""
			if offer.type == GameStore.OfferTypes.OFFER_TYPE_ITEM and offer.count then
				name = offer.count .. "x "
			end

			if offer.type == GameStore.OfferTypes.OFFER_TYPE_STACKABLE and offer.count then
				name = offer.count .. "x "
			end

			name = name .. (offer.name or "Something Special")
			local newPrice = nil
			if offer.state == GameStore.States.STATE_SALE then
				local daySub = offer.validUntil - os.sdate("*t").day
				if daySub < 0 then
					newPrice = offer.basePrice
				end
			end

			local disabled, disabledReason = player:canBuyOffer(offer).disabled, player:canBuyOffer(offer).disabledReason
			local offerPrice = offer.type == GameStore.OfferTypes.OFFER_TYPE_EXPBOOST and GameStore.getExpBoostPrice(player) or (newPrice or offer.price or 0xFFFF)
			msg:addU32(offer.id and offer.id or 0xFFFF)
			msg:addString(name, "sendShowStoreOffersOnOldProtocol - name")
			msg:addString(offer.description or GameStore.getDefaultDescription(offer.type, offer.count), "sendShowStoreOffersOnOldProtocol - offer.description or GameStore.getDefaultDescription(offer.type, offer.count)")
			msg:addU32(offerPrice)
			if offer.state then
				if offer.state == GameStore.States.STATE_SALE then
					local daySub = offer.validUntil - os.sdate("*t").day
					if daySub >= 0 then
						msg:addByte(offer.state)
						msg:addU32(os.stime() + daySub * 86400)
						msg:addU32(offer.basePrice)
						haveSaleOffer = 1
					else
						msg:addByte(GameStore.States.STATE_NONE)
					end
				else
					msg:addByte(offer.state)
				end
			else
				msg:addByte(GameStore.States.STATE_NONE)
			end

			msg:addByte(disabled)
			if disabled == 1 then
				msg:addString(disabledReason, "sendShowStoreOffersOnOldProtocol - disabledReason")
			end

			if offer.type == GameStore.OfferTypes.OFFER_TYPE_MOUNT then
				msg:addByte(1)
				msg:addString((offer.name):gsub("% ", "_") .. ".png", "sendShowStoreOffersOnOldProtocol - (offer.name).png")
			elseif offer.type == GameStore.OfferTypes.OFFER_TYPE_OUTFIT then
				msg:addByte(2)
				msg:addString(offer.icons[1], "sendShowStoreOffersOnOldProtocol - offer.icons[1]")
				msg:addString(offer.icons[2], "sendShowStoreOffersOnOldProtocol - offer.icons[2]")
			else
				msg:addByte(#offer.icons)
				for k, icon in ipairs(offer.icons) do
					msg:addString(icon, "sendShowStoreOffersOnOldProtocol - icon")
				end
			end

			msg:addU16(0) -- Suboffers
		end
	end

	player:sendButtonIndication(haveSaleOffer, 1)
	msg:sendToPlayer(player)
end

function sendStoreTransactionHistory(playerId, page, entriesPerPage)
	local player = Player(playerId)
	if not player then
		return false
	end

	local entries = GameStore.retrieveHistoryEntries(player:getAccountId(), page, entriesPerPage) -- this makes everything easy!
	if #entries == 0 then
		return addPlayerEvent(sendStoreError, 250, playerId, GameStore.StoreErrors.STORE_ERROR_HISTORY, "You don't have any entries yet.")
	end

	local oldProtocol = player:getClient().version < 1200
	local totalEntries = GameStore.retrieveHistoryTotalPages(player:getAccountId())
	local totalPages = math.ceil(totalEntries / entriesPerPage)

	local msg = NetworkMessage()
	msg:addByte(GameStore.SendingPackets.S_OpenTransactionHistory)
	msg:addU32(totalPages > 0 and page - 1 or 0x0) -- current page
	msg:addU32(totalPages > 0 and totalPages or 0x0) -- total page
	msg:addByte(#entries)

	for k, entry in ipairs(entries) do
		if not oldProtocol then
			msg:addU32(0)
		end
		msg:addU32(entry.time)
		msg:addByte(entry.mode) -- 0 = normal, 1 = gift, 2 = refund
		msg:add32(entry.amount)
		if not oldProtocol then
			msg:addByte(entry.type or 0x00) -- 0 = transferable tibia coin, 1 = normal tibia coin
		end
		msg:addString(entry.description, "sendStoreTransactionHistory - entry.description")
		if not oldProtocol then
			msg:addByte(0) -- details
		end
	end
	msg:sendToPlayer(player)
end

function sendStorePurchaseSuccessful(playerId, message)
	local player = Player(playerId)
	if not player then
		return false
	end

	local oldProtocol = player:getClient().version < 1200
	local transferableCoins = player:getTransferableCoins()
	local regularCoins = player:getTibiaCoins()
	local totalCoins = GameStore.getStorePurchasableCoins(player)
	local msg = NetworkMessage()
	msg:addByte(GameStore.SendingPackets.S_CompletePurchase)
	msg:addByte(0x00)
	msg:addString(message, "sendStorePurchaseSuccessful - message")
	if oldProtocol then
		-- Send all coins can be used for buy store offers
		msg:addU32(totalCoins)
		-- Send transferable coins can be used on transfer
		msg:addU32(transferableCoins)
	end

	msg:sendToPlayer(player)
end

function sendStoreError(playerId, errorType, message)
	local player = Player(playerId)
	if not player then
		return false
	end

	local msg = NetworkMessage()
	msg:addByte(GameStore.SendingPackets.S_StoreError)
	msg:addByte(errorType)
	msg:addString(message, "sendStoreError - message")
	msg:sendToPlayer(player)
end

function sendStoreBalanceUpdating(playerId, updating)
	local player = Player(playerId)
	if not player then
		return false
	end

	local msg = NetworkMessage()
	msg:addByte(GameStore.SendingPackets.S_CoinBalanceUpdating)
	msg:addByte(0x00)
	msg:sendToPlayer(player)

	if updating then
		sendUpdatedStoreBalances(playerId)
	end
end

function sendUpdatedStoreBalances(playerId)
	local player = Player(playerId)
	if not player then
		return false
	end

	local transferableCoins = player:getTransferableCoins()
	local regularCoins = player:getTibiaCoins()
	local totalCoins = GameStore.getStorePurchasableCoins(player)
	local msg = NetworkMessage()
	msg:addByte(GameStore.SendingPackets.S_CoinBalanceUpdating)
	msg:addByte(0x01)

	msg:addByte(GameStore.SendingPackets.S_CoinBalance)
	msg:addByte(0x01)

	-- Send total of coins that can be used in store purchases.
	msg:addU32(totalCoins)
	-- Send transferable subset (used in market/gift and transferable-only checks).
	msg:addU32(transferableCoins)

	local oldProtocol = player:getClient().version < 1200
	if not oldProtocol then
		-- How many are reserved for a Character Auction
		-- We currently do not have this system implemented, so we will send 0
		msg:addU32(0)
	end

	msg:sendToPlayer(player)
end

function sendRequestPurchaseData(playerId, offerId, type)
	local player = Player(playerId)
	if not player then
		return false
	end

	local msg = NetworkMessage()
	msg:addByte(GameStore.SendingPackets.S_RequestPurchaseData)
	msg:addU32(offerId)
	msg:addByte(type)
	msg:sendToPlayer(player)
end

-- CIP HirelingNameChange (S 0xDB) via C++ ProtocolGame::sendHirelingNameChange.
-- Zeros open a store-style name prompt; the client answers with SetHirelingName (C 0xEC).
function sendHirelingNameChange(playerId, creatureId, objectId)
	local player = Player(playerId)
	if not player then
		return false
	end
	player:sendHirelingNameChange(creatureId or 0, objectId or 0)
	return true
end

GameStore.pendingHirelingNameOffers = GameStore.pendingHirelingNameOffers or {}

function parseSetHirelingName(playerId, msg)
	local player = Player(playerId)
	if not player then
		return false
	end

	local hirelingName = msg:getString()
	local offerId = GameStore.pendingHirelingNameOffers[playerId]
	if not offerId then
		return false
	end

	GameStore.pendingHirelingNameOffers[playerId] = nil
	local offer = GameStore.getOfferById(offerId)
	if not offer then
		return false
	end

	if offer.type == GameStore.OfferTypes.OFFER_TYPE_HIRELING_NAMECHANGE then
		return GameStore.processHirelingChangeNamePurchase(player, offer, GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_NAMECHANGE, hirelingName)
	end
	return false
end

--==GameStoreFunctions==--
GameStore.getCategoryByName = function(name)
	for k, category in ipairs(GameStore.Categories) do
		if category.name:lower() == name:lower() then
			if not category.offers then
				return GameStore.getCategoryByName(category.subclasses[1])
			end
			return category
		end
	end
	return nil
end

GameStore.getCategoryByOffer = function(id)
	for Cat_k, category in ipairs(GameStore.Categories) do
		if category.offers then
			for Off_k, offer in ipairs(category.offers) do
				if type(offer.id) == "number" then
					if offer.id == id then
						if not category.offers then
							return GameStore.getCategoryByName(category.subclasses[1])
						end
						return category
					end
				elseif type(offer.id) == "table" then
					for m, offerId in pairs(offer.id) do
						-- in case of outfits we have offer.id = {male = ..., female = ...}
						if offerId == id then
							if not category.offers then
								return GameStore.getCategoryByName(category.subclasses[1])
							end
							return category
						end
					end
				end
			end
		end
	end
	return nil
end

GameStore.getOfferById = function(id)
	for Cat_k, category in ipairs(GameStore.Categories) do
		if category.offers then
			for Off_k, offer in ipairs(category.offers) do
				if type(offer.id) == "number" then
					if offer.id == id then
						return offer
					end
				elseif type(offer.id) == "table" and (offer.type == GameStore.OfferTypes.OFFER_TYPE_OUTFIT or offer.type == GameStore.OfferTypes.OFFER_TYPE_OUTFIT_ADDON) then
					for m, offerId in pairs(offer.id) do
						-- in case of outfits we have offer.id = {male = ..., female = ...}
						if offerId == id then
							return offer
						end
					end

					-- case multi offer
				elseif type(offer.id) == "table" then
					-- copy: "newoffer = offer" changed the catalog itself (id/price of the first purchase stayed forever)
					local newoffer = {}
					for k, v in pairs(offer) do
						newoffer[k] = v
					end
					for i = 1, #offer.id do
						local offerId = offer.id[i]
						if offerId == id then
							newoffer.id = offerId
							newoffer.price = offer.price[i]
							return newoffer
						end
					end
				end
			end
		end
	end
	return nil
end

-- Using for multi offer
function GameStore.getOffersByName(name)
	local offers = {}
	for Cat_k, category in ipairs(GameStore.Categories) do
		if category.offers then
			for Off_k, offer in ipairs(category.offers) do
				if offer.name:lower() == name:lower() then
					table.insert(offers, offer)
				end
			end
		end
	end
	return offers
end

GameStore.haveCategoryRook = function()
	for Cat_k, category in ipairs(GameStore.Categories) do
		if category.offers and category.rookgaard then
			return true
		end
	end

	return false
end

GameStore.haveOfferRook = function(id)
	for Cat_k, category in ipairs(GameStore.Categories) do
		if category.offers and category.rookgaard then
			for Off_k, offer in ipairs(category.offers) do
				if offer.id == id then
					return true
				end
			end
		end
	end
	return nil
end

GameStore.insertHistory = function(accountId, mode, description, coinAmount, coinType)
	return db.query(string.format("INSERT INTO `store_history`(`account_id`, `mode`, `description`, `coin_type`, `coin_amount`, `time`) VALUES (%s, %s, %s, %s, %s, %s)", accountId, mode, db.escapeString(description), coinType, coinAmount, os.time()))
end

GameStore.retrieveHistoryTotalPages = function(accountId)
	local resultId = db.storeQuery("SELECT count(id) as total FROM store_history WHERE account_id = " .. accountId)
	if not resultId then
		return 0
	end

	local totalPages = Result.getNumber(resultId, "total")
	Result.free(resultId)
	return totalPages
end

GameStore.retrieveHistoryEntries = function(accountId, currentPage, entriesPerPage)
	local entries = {}
	local offset = currentPage > 1 and entriesPerPage * (currentPage - 1) or 0

	local resultId = db.storeQuery("SELECT * FROM `store_history` WHERE `account_id` = " .. accountId .. " ORDER BY `time` DESC LIMIT " .. offset .. ", " .. entriesPerPage .. ";")
	if resultId then
		repeat
			local entry = {
				mode = Result.getNumber(resultId, "mode"),
				description = Result.getString(resultId, "description"),
				amount = Result.getNumber(resultId, "coin_amount"),
				type = Result.getNumber(resultId, "coin_type"),
				time = Result.getNumber(resultId, "time"),
			}
			table.insert(entries, entry)
		until not Result.next(resultId)
		Result.free(resultId)
	end
	return entries
end

GameStore.getDefaultDescription = function(offerType, count)
	local t, descList = GameStore.OfferTypes
	if offerType == t.OFFER_TYPE_OUTFIT or offerType == t.OFFER_TYPE_OUTFIT_ADDON then
		descList = GameStore.DefaultDescriptions.OUTFIT
	elseif offerType == t.OFFER_TYPE_MOUNT then
		descList = GameStore.DefaultDescriptions.MOUNT
	elseif offerType == t.OFFER_TYPE_NAMECHANGE then
		descList = GameStore.DefaultDescriptions.NAMECHANGE
	elseif offerType == t.OFFER_TYPE_SEXCHANGE then
		descList = GameStore.DefaultDescriptions.SEXCHANGE
	elseif offerType == t.OFFER_TYPE_EXPBOOST then
		descList = GameStore.DefaultDescriptions.EXPBOOST
	elseif offerType == t.OFFER_TYPE_PREYSLOT then
		descList = GameStore.DefaultDescriptions.PREYSLOT
	elseif offerType == t.OFFER_TYPE_PREYBONUS then
		descList = GameStore.DefaultDescriptions.PREYBONUS
	elseif offerType == t.OFFER_TYPE_TEMPLE then
		descList = GameStore.DefaultDescriptions.TEMPLE
	end

	return descList[math.floor(math.random(1, #descList))] or ""
end

GameStore.canUseHirelingName = function(name)
	local result = {
		ability = false,
	}
	if name:len() < 3 or name:len() > 18 then
		result.reason = "The length of the hireling name must be between 3 and 18 characters."
		return result
	end

	local match = name:gmatch("%s+")
	local count = 0
	for v in match do
		count = count + 1
	end

	local matchtwo = name:match("^%s+")
	if matchtwo then
		result.reason = "The hireling name can't have whitespace at begin."
		return result
	end

	local matchthree = name:match("[^a-zA-Z ]")
	if matchthree then
		result.reason = "The hireling name has invalid characters"
		return result
	end

	if count > 1 then
		result.reason = "The hireling name have more than 1 whitespace."
		return result
	end

	-- just copied from znote aac.
	local words = { "owner", "gamemaster", "hoster", "admin", "staff", "tibia", "account", "god", "anal", "ass", "fuck", "sex", "hitler", "pussy", "dick", "rape", "adm", "cm", "gm", "tutor", "counsellor" }
	local split = name:split(" ")
	for k, word in ipairs(words) do
		for k, nameWord in ipairs(split) do
			if nameWord:lower() == word then
				result.reason = "You can't use word \"" .. word .. '" in your hireling name.'
				return result
			end
		end
	end

	local tmpName = name:gsub("%s+", "")
	for i = 1, #words do
		if tmpName:lower():find(words[i]) then
			result.reason = "You can't use word \"" .. words[i] .. '" with whitespace in your hireling name.'
			return result
		end
	end

	result.ability = true
	return result
end

GameStore.canChangeToName = function(name)
	local result = {
		ability = false,
	}

	if name:len() < 3 or name:len() > 29 then
		result.reason = "The length of your new name must be between 3 and 29 characters."
		return result
	end

	local match = name:gmatch("%s+")
	local count = 0
	for _ in match do
		count = count + 1
	end

	local matchtwo = name:match("^%s+")
	if matchtwo then
		result.reason = "Your new name can't have whitespace at the beginning."
		return result
	end

	if count > 2 then
		result.reason = "Your new name can't have more than 2 spaces."
		return result
	end

	if name:match("%s%s") then
		result.reason = "Your new name can't have consecutive spaces."
		return result
	end

	-- just copied from znote aac.
	local words = { "owner", "gamemaster", "hoster", "admin", "staff", "tibia", "account", "god", "anal", "ass", "fuck", "sex", "hitler", "pussy", "dick", "rape", "adm", "cm", "gm", "tutor", "counsellor" }
	local split = name:split(" ")
	for _, word in ipairs(words) do
		for _, nameWord in ipairs(split) do
			if nameWord:lower() == word then
				result.reason = "You can't use the word '" .. word .. "' in your new name."
				return result
			end
		end
	end

	local tmpName = name:gsub("%s+", "")
	for _, word in ipairs(words) do
		if tmpName:lower():find(word) then
			result.reason = "You can't use the word '" .. word .. "' even with spaces in your new name."
			return result
		end
	end

	if MonsterType(name) then
		result.reason = "Your new name '" .. name .. "' can't be a monster's name."
		return result
	elseif Npc(name) then
		result.reason = "Your new name '" .. name .. "' can't be an NPC's name."
		return result
	end

	local letters = "{}|_*+-=<>0123456789@#%^&()/*'\\.,:;~!\"$"
	for i = 1, letters:len() do
		local c = letters:sub(i, i)
		for j = 1, name:len() do
			local m = name:sub(j, j)
			if m == c then
				result.reason = "You can't use this character '" .. c .. "' in your new name."
				return result
			end
		end
	end
	result.ability = true
	return result
end

--
-- PURCHASE PROCESSOR FUNCTIONS
-- Must throw an error when the purchase has not been made: GameStore.reject (refused, nothing charged)
-- or GameStore.uncertain (may have been charged). Any other error is treated as unhandled (NETWORK + log).

--
-- ITEM PURCHASE HANDLERS (GameStore.runPurchase)
-- deliver records every item added to the Store Inbox in `delivered`; undo removes them all.

local function rejectUnlessCanReceive(player, itemId, count)
	local canReceive, errorMsg = player:canReceiveStoreItems(itemId, count)
	if not canReceive then
		GameStore.reject(errorMsg)
	end
end

local function deliverStoreInboxItem(player, delivered, itemId, amount, movable, setOwner)
	local item, created = player:addItemStoreInbox(itemId, amount, movable, setOwner)
	for _, createdItem in ipairs(created or {}) do
		delivered[#delivered + 1] = createdItem
	end
	if not item then
		GameStore.reject("Error adding item to store inbox.")
	end
	return item
end

local function removeDeliveredItems(player, offer, delivered)
	for i = #delivered, 1, -1 do
		if not delivered[i]:remove() then
			error(string.format("could not remove delivered item %d", delivered[i]:getId()))
		end
	end
	local inbox = player:getStoreInbox()
	if inbox and #delivered > 0 then
		player:sendUpdateContainer(inbox)
	end
end

local itemPurchaseHandlers = {
	validate = function(player, offer)
		rejectUnlessCanReceive(player, offer.itemtype, offer.count or 1)
	end,
	deliver = function(player, offer, delivered)
		-- Kept as before: one addItemStoreInbox(itemtype, count) per unit of count. For the non-stackable
		-- items this offer type is meant for, every call creates a single item, so `count` items are delivered.
		local offerCount = offer.count or 1
		for t = 1, offerCount do
			deliverStoreInboxItem(player, delivered, offer.itemtype, offerCount, offer.movable, offer.setOwner)
		end
	end,
	undo = removeDeliveredItems,
}
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_ITEM] = itemPurchaseHandlers
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_ITEM_UNIQUE] = itemPurchaseHandlers

GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_CHARGES] = {
	validate = function(player, offer)
		rejectUnlessCanReceive(player, offer.itemtype, 1)
	end,
	deliver = function(player, offer, delivered)
		deliverStoreInboxItem(player, delivered, offer.itemtype, offer.charges, offer.movable, offer.setOwner)
	end,
	undo = removeDeliveredItems,
}

GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_BANKING_LICENSE] = {
	validate = function(player, offer)
		if offer.disabled or player:getBankingLicense() then
			GameStore.reject("Banking License is unavailable or you already carry your certificate.")
		end
		rejectUnlessCanReceive(player, BankingLicense.itemId, 1)
	end,
	deliver = function(player, offer, delivered)
		local item = Game.createItem(BankingLicense.itemId, 1)
		if not item then
			GameStore.reject("Could not create your Banking License.")
		end
		item:setAttribute(ITEM_ATTRIBUTE_NAME, "banking license")
		item:setAttribute(ITEM_ATTRIBUTE_DESCRIPTION, "Your personal Banking License. Carry it in your backpack or Store Inbox to use !deposit, !withdraw and !transfer. This item cannot be traded.")
		item:setOwner(player)
		item:setAttribute(ITEM_ATTRIBUTE_STORE, systemTime())
		local inbox = player:getStoreInbox()
		if not inbox or inbox:addItemEx(item, INDEX_WHEREEVER) ~= RETURNVALUE_NOERROR then
			item:remove()
			GameStore.reject("Could not deliver your Banking License to the Store Inbox.")
		end
		delivered[#delivered + 1] = item
		-- Only paid certificates grant access to banking commands; the charge already happened.
		item:setCustomAttribute(BankingLicense.attribute, 1)
	end,
	undo = removeDeliveredItems,
}

--
-- ACCOUNT AND CHARACTER PURCHASE HANDLERS (GameStore.runPurchase)
-- deliver records each effect after it was applied; undo reverts only what was recorded.

local function undoInReverse(player, offer, delivered)
	for i = #delivered, 1, -1 do
		delivered[i]()
	end
end

local function deliverBlessings(player, delivered, blessIds, count)
	for _, blessId in ipairs(blessIds) do
		player:addBlessing(blessId, count)
		delivered[#delivered + 1] = function()
			player:removeBlessing(blessId, count)
		end
	end
end

GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_BLESSINGS] = {
	deliver = function(player, offer, delivered)
		deliverBlessings(player, delivered, { offer.blessid }, offer.count)
	end,
	undo = undoInReverse,
}

GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_ALLBLESSINGS] = {
	deliver = function(player, offer, delivered)
		deliverBlessings(player, delivered, { 1, 2, 3, 4, 5, 6, 7, 8 }, offer.count)
	end,
	undo = undoInReverse,
}

GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_INSTANT_REWARD_ACCESS] = {
	validate = function(player, offer)
		local limit = GameStore.ItemLimit.INSTANT_REWARD_ACCESS
		if player:getCollectionTokens() + offer.count >= limit + 1 then
			GameStore.reject("You cannot own more than " .. limit .. " reward tokens.")
		end
	end,
	deliver = function(player, offer, delivered)
		local previous = player:getCollectionTokens()
		player:setCollectionTokens(previous + offer.count)
		delivered[#delivered + 1] = function()
			player:setCollectionTokens(previous)
		end
	end,
	undo = undoInReverse,
}

-- Flag offers (charm expansion, third prey/task hunting slot, weekly task expansion). The bindings read the
-- flag when called without an argument and set it otherwise.
local function flagPurchaseHandlers(method, ownedMessage)
	return {
		validate = function(player, offer)
			if player[method](player) then
				GameStore.reject(ownedMessage)
			end
		end,
		deliver = function(player, offer, delivered)
			player[method](player, true)
			delivered[#delivered + 1] = function()
				player[method](player, false)
			end
		end,
		undo = undoInReverse,
	}
end

GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_CHARMS] = flagPurchaseHandlers("charmExpansion", "You already have charm expansion.")
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_PREYSLOT] = flagPurchaseHandlers("preyThirdSlot", "You already have unlocked all prey slots.")
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_HUNTINGSLOT] = flagPurchaseHandlers("taskHuntingThirdSlot", "You already have unlocked all task hunting slots.")
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_WEEKLYTASKEXPANSION] = flagPurchaseHandlers("weeklyTaskExpansion", "You already have the Permanent Weekly Task Expansion.")

function GameStore.processPremiumPurchase(player, offer)
	local days = offer.id - 3000
	if not player:purchaseStorePremium(days, offer.price, offer.coinType == GameStore.CoinType.Transferable) then
		-- purchaseStorePremium charges and delivers in one transaction: a failure changed nothing
		GameStore.reject("The VIP purchase could not be completed. Your balance and VIP time were not changed.")
	end
	if configManager.getBoolean(configKeys.VIP_SYSTEM_ENABLED) then
		player:syncVipStatus(true)
	end
end

GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_STACKABLE] = {
	validate = function(player, offer)
		rejectUnlessCanReceive(player, offer.itemtype, offer.count)
		if not ItemType(offer.itemtype) then
			GameStore.reject("This offer is unavailable.")
		end
	end,
	deliver = function(player, offer, delivered)
		local inbox = player:getStoreInbox()
		local stackSize = ItemType(offer.itemtype):getStackSize()
		local remainingCount = offer.count
		while remainingCount > 0 do
			local countToAdd = math.min(remainingCount, stackSize)
			local inboxItem = inbox:addItem(offer.itemtype, countToAdd)
			if not inboxItem then
				GameStore.reject("Error adding item to store inbox.")
			end
			delivered[#delivered + 1] = inboxItem
			if not offer.movable then
				inboxItem:setAttribute(ITEM_ATTRIBUTE_STORE, systemTime())
			end
			remainingCount = remainingCount - countToAdd
		end
	end,
	undo = removeDeliveredItems,
}

local function getHouseOfferItemIds(offer)
	local itemIds = offer.itemtype
	if type(itemIds) ~= "table" then
		itemIds = { itemIds }
	end
	return itemIds
end

local houseRelatedPurchaseHandlers = {
	validate = function(player, offer)
		local canReceive, errorMsg = player:canReceiveStoreItems(#getHouseOfferItemIds(offer))
		if not canReceive then
			GameStore.reject(errorMsg)
		end
	end,
	deliver = function(player, offer, delivered)
		local function isCaskItem(itemId)
			return (itemId >= ITEM_HEALTH_CASK_START and itemId <= ITEM_HEALTH_CASK_END) or (itemId >= ITEM_MANA_CASK_START and itemId <= ITEM_MANA_CASK_END) or (itemId >= ITEM_SPIRIT_CASK_START and itemId <= ITEM_SPIRIT_CASK_END)
		end

		local inbox = player:getStoreInbox()
		local function addDecoKit(itemId)
			local decoKit = inbox:addItem(ITEM_DECORATION_KIT, 1)
			if not decoKit then
				GameStore.reject("Error adding item to store inbox.")
			end
			delivered[#delivered + 1] = decoKit
			decoKit:setAttribute(ITEM_ATTRIBUTE_DESCRIPTION, "You bought this item in the Store.\nUnwrap it in your own house to create a <" .. ItemType(itemId):getName() .. ">.")
			decoKit:setCustomAttribute("unWrapId", itemId)
			if not offer.movable then
				decoKit:setAttribute(ITEM_ATTRIBUTE_STORE, systemTime())
				decoKit:setAttribute(ITEM_ATTRIBUTE_OWNER, player:getGuid())
			end
			return decoKit
		end

		for _, itemId in ipairs(getHouseOfferItemIds(offer)) do
			if isCaskItem(itemId) then
				addDecoKit(itemId):setAttribute(ITEM_ATTRIBUTE_DATE, offer.count)
			else
				for i = 1, offer.count do
					addDecoKit(itemId)
				end
			end
		end
		player:sendUpdateContainer(inbox)
	end,
	undo = removeDeliveredItems,
}
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_HOUSE] = houseRelatedPurchaseHandlers
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_ITEM_BED] = houseRelatedPurchaseHandlers

local function getOfferLookType(player, offer)
	if player:getSex() == PLAYERSEX_MALE then
		return offer.sexId.male
	elseif player:getSex() == PLAYERSEX_FEMALE then
		return offer.sexId.female
	end
end

local outfitPurchaseHandlers = {
	validate = function(player, offer)
		local looktype = getOfferLookType(player, offer)
		local addon = offer.addon or 0
		if not looktype then
			GameStore.reject("This outfit seems not to suit your sex, we are sorry for that!")
		elseif (not player:hasOutfit(looktype, 0)) and (addon == 1 or addon == 2) then
			GameStore.reject("You must own the outfit before you can buy its addon.")
		elseif player:hasOutfit(looktype, addon) then
			GameStore.reject("You already own this outfit.")
		end
	end,
	deliver = function(player, offer, delivered)
		local addon = offer.addon or 0
		-- The player's own looktype first (it must work), then both sexes, as before
		local lookTypes = { getOfferLookType(player, offer), offer.sexId.male, offer.sexId.female }
		for index, lookType in ipairs(lookTypes) do
			if not player:hasOutfit(lookType, addon) then
				player:addOutfitAddon(lookType, addon)
				if player:hasOutfit(lookType, addon) then
					delivered[#delivered + 1] = function()
						if addon == 0 then
							player:removeOutfit(lookType)
						else
							player:removeOutfitAddon(lookType, addon)
						end
					end
				elseif index == 1 then
					GameStore.reject("There has been an issue with your outfit purchase.")
				end
			end
		end
	end,
	undo = undoInReverse,
}
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_OUTFIT] = outfitPurchaseHandlers
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_OUTFIT_ADDON] = outfitPurchaseHandlers

GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_MOUNT] = {
	validate = function(player, offer)
		if player:hasMount(offer.id) then
			GameStore.reject("You already own this mount.")
		end
	end,
	deliver = function(player, offer, delivered)
		if not player:addMount(offer.id) then
			GameStore.reject("There has been an issue with your mount purchase.")
		end
		delivered[#delivered + 1] = function()
			player:removeMount(offer.id)
		end
	end,
	undo = undoInReverse,
}

function GameStore.processNameChangePurchase(player, offer, productType, newName)
	if productType == GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_NAMECHANGE then
		local tile = Tile(player:getPosition())
		if tile then
			if not tile:hasFlag(TILESTATE_PROTECTIONZONE) then
				GameStore.reject("You can change name only in Protection Zone.")
			end
		end

		newName = newName:lower():trim():gsub("(%l)(%w*)", function(a, b)
			return string.upper(a) .. b
		end)

		local normalizedName = Game.getNormalizedPlayerName(newName, true)
		if normalizedName then
			GameStore.reject("This name is already used, please try again!")
		end

		local result = GameStore.canChangeToName(newName)
		if not result.ability then
			GameStore.reject(result.reason)
		end

		-- A namelocked character renames for free: charge a zero-price copy (never write the catalog offer)
		local purchaseOffer, namelockReason = offer, player:kv():get("namelock")
		if namelockReason then
			purchaseOffer = {}
			for k, v in pairs(offer) do
				purchaseOffer[k] = v
			end
			purchaseOffer.price = 0
		end

		-- Charge, rename and only then report success; a failed rename is refunded
		GameStore.runPurchase(player, purchaseOffer, {
			deliver = function()
				player:changeName(newName)
				-- the binding returns nothing useful: the name only changes when it was saved
				if player:getName() ~= newName then
					GameStore.reject("Your character could not be renamed.")
				end
			end,
			message = function()
				if namelockReason then
					return "Your character has been renamed successfully."
				end
				return string.format("You have purchased %s for %d coins.", offer.name, offer.price)
			end,
		})
	else
		return addPlayerEvent(sendRequestPurchaseData, 250, player:getId(), offer.id, GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_NAMECHANGE)
	end
end

GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_SEXCHANGE] = {
	deliver = function(player, offer, delivered)
		player:toggleSex()
		delivered[#delivered + 1] = function()
			player:toggleSex()
		end
	end,
	undo = undoInReverse,
}

-- The price comes from GameStore.getExpBoostPrice and makeCoinTransaction moves the boost counter
-- forward only when the coins were taken; undo moves it back with the boost itself.
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_EXPBOOST] = {
	deliver = function(player, offer, delivered)
		local previousTime, previousPercent = player:getXpBoostTime(), player:getXpBoostPercent()
		local chargedCount = player:getStorageValue(GameStore.Storages.expBoostCount)
		delivered[#delivered + 1] = function()
			player:setXpBoostPercent(previousPercent)
			player:setXpBoostTime(previousTime)
			if chargedCount > 1 then
				player:setStorageValue(GameStore.Storages.expBoostCount, chargedCount - 1)
			end
		end
		player:setXpBoostPercent(50)
		player:setXpBoostTime(previousTime + 3600)
	end,
	undo = undoInReverse,
}

-- addPreyCards is the only effect and there is no binding to take cards back, so there is nothing to undo
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_PREYBONUS] = {
	validate = function(player, offer)
		local limit = GameStore.ItemLimit.PREY_WILDCARD
		if player:getPreyCards() + offer.count >= limit + 1 then
			GameStore.reject("You cannot own more than " .. limit .. " prey wildcards.")
		end
	end,
	deliver = function(player, offer, delivered)
		player:addPreyCards(offer.count)
	end,
}

-- Validated and charged first; the teleport itself cannot be undone and does not fail
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_TEMPLE] = {
	validate = function(player, offer)
		local inPz = player:getTile():hasFlag(TILESTATE_PROTECTIONZONE)
		local inFight = player:isPzLocked() or player:getCondition(CONDITION_INFIGHT, CONDITIONID_DEFAULT)
		if not inPz and inFight then
			GameStore.reject("You can't use temple teleport in fight!")
		end
	end,
	deliver = function(player, offer, delivered)
		player:teleportTo(player:getTown():getTemplePosition())
		player:getPosition():sendMagicEffect(CONST_ME_TELEPORT)
		player:sendTextMessage(MESSAGE_EVENT_ADVANCE, "You have been teleported to your hometown.")
	end,
}

-- Undoes Player:addNewHireling when the delivery cannot be completed; returns false when the record stays
local function rollbackHirelingDelivery(hireling, lamp)
	if lamp then
		lamp:remove()
	end
	if not DeleteHireling(hireling) then
		logger.error("[GameStore.processHirelingPurchase] failed to roll back hireling '{}' (id {})", hireling.name, hireling.id)
		return false
	end
	return true
end

function GameStore.processHirelingPurchase(player, offer, productType, hirelingName, chosenSex)
	if player:getClient().version < 1200 then
		GameStore.reject("You cannot buy hirelings on client 10, please relog on client 12 and try again.")
	end

	if productType == GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_HIRELING then
		local requestedName = hirelingName
		hirelingName = hirelingName:lower():gsub("(%l)(%w*)", function(a, b)
			return string.upper(a) .. b
		end)

		if chosenSex ~= HIRELING_SEX.MALE and chosenSex ~= HIRELING_SEX.FEMALE then
			chosenSex = HIRELING_SEX.MALE
		end

		GameStore.runPurchase(player, offer, {
			desc = hirelingName,
			-- Step 1 checks may be stale by now: validate again before charging
			validate = function()
				if player:getHirelingsCount() >= GameStore.ItemLimit.HIRELING then
					GameStore.reject("You cannot have more than " .. GameStore.ItemLimit.HIRELING .. " hirelings.")
				end

				if not player:canPayForOffer(offer.price, offer.coinType) then
					GameStore.reject("You don't have enough coins. Your purchase has been cancelled.")
				end

				local result = GameStore.canUseHirelingName(requestedName)
				if not result.ability then
					GameStore.reject(result.reason)
				end
			end,
			deliver = function(_, _, delivered)
				local hireling, lamp = player:addNewHireling(hirelingName, chosenSex)
				if not hireling then
					GameStore.reject("Error delivering your hireling lamp, try again later.")
				end
				delivered.hireling, delivered.lamp = hireling, lamp
			end,
			undo = function(_, _, delivered)
				if delivered.hireling and not rollbackHirelingDelivery(delivered.hireling, delivered.lamp) then
					error("could not delete the hireling record")
				end
			end,
			summary = function()
				player:createTransactionSummary(offer.type, 1)
			end,
			message = function()
				return "You have successfully bought " .. hirelingName
			end,
		})
		-- If not, we ask him to do!
	else
		if player:getHirelingsCount() >= GameStore.ItemLimit.HIRELING then
			GameStore.reject("You cannot have more than " .. GameStore.ItemLimit.HIRELING .. " hirelings.")
		end
		-- New hireling needs name + sex: RequestPurchaseData type 3 opens HirelingConfigurationDialog.
		-- (S 0xDB HirelingNameChange is name-only; used by the rename offer path.)
		return addPlayerEvent(sendRequestPurchaseData, 250, player:getId(), offer.id, GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_HIRELING)
	end
end

-- Hireling Helpers

-- The hireling change offers are charged when the hireling is chosen in the selection modal, after the
-- store already got its 0xFE (the client waits for one terminal response per 0xFC, and the modal only works
-- with the store closed). Charge first, then apply; if applying fails, restore and refund. The outcome is
-- reported with an info modal.
local function chargeHirelingChange(player, offer, desc, apply, restore)
	local charged, charge = player:makeCoinTransaction(offer, desc)
	if not charged then
		player:showInfoModal("Error", "Transaction error. Nothing was charged.")
		return false
	end

	local applied, applyError = pcall(apply)
	if applied then
		sendUpdatedStoreBalances(player:getId())
		return true
	end

	logger.warn("[GameStore] - Hireling change '{}' failed after the charge. Stacktrace: {}", offer.name, applyError)
	local restored, restoreError = pcall(restore)
	if not restored then
		logger.error("[GameStore] - Could not restore the hireling after '{}' failed for player {} (account {}); the charge was kept. Error: {}", offer.name, player:getName(), player:getAccountId(), restoreError)
		player:showInfoModal("Error", "The change could not be completed. Please check your transaction history and contact support.")
	elseif player:refundCoinTransaction(offer, charge) then
		player:showInfoModal("Error", "The change could not be applied. Nothing was charged.")
	else
		logger.error("[GameStore] - Refund of '{}' failed for player {} (account {}, {} coins)", offer.name, player:getName(), player:getAccountId(), charge and charge.price or offer.price)
		player:showInfoModal("Error", "The change could not be applied and the refund failed. Please check your transaction history and contact support.")
	end
	sendUpdatedStoreBalances(player:getId())
	return false
end

local function HandleHirelingNameChange(playerId, offer, newHirelingName)
	local player = Player(playerId)
	if not player then
		return
	end

	local functionCallback = function(playerIdInFunction, data, hireling)
		local playerInFunction = Player(playerIdInFunction)
		if not playerInFunction then
			return
		end

		if not hireling then
			return playerInFunction:showInfoModal("Error", "You must select a hireling.")
		end

		if hireling.active > 0 then
			return playerInFunction:showInfoModal("Error", "Your hireling must be inside his/her lamp.")
		end

		local oldName = hireling.name
		local lamp = playerInFunction:findHirelingLamp(hireling:getId())
		local function describeLamp(name)
			if lamp then
				lamp:setAttribute(ITEM_ATTRIBUTE_DESCRIPTION, "This mysterious lamp summons your very own personal hireling.\nThis item cannot be traded.\nThis magic lamp is the home of " .. name .. ".")
			end
		end

		local changed = chargeHirelingChange(playerInFunction, data.offer, oldName .. " to " .. data.newHirelingName, function()
			hireling.name = data.newHirelingName
			describeLamp(hireling:getName())
		end, function()
			hireling.name = oldName
			describeLamp(oldName)
		end)
		if changed then
			logger.debug("{} has been renamed to {}", oldName, hireling.name)
		end
	end

	local eligibleHirelings = player:getHirelingsInLamp()
	if #eligibleHirelings == 0 then
		return player:showInfoModal("Error", "Your hireling must be inside his/her lamp.")
	end
	player:sendHirelingSelectionModal("Choose a Hireling", "Select a hireling below", functionCallback, { offer = offer, newHirelingName = newHirelingName }, eligibleHirelings)
end

function GameStore.processHirelingChangeNamePurchase(player, offer, productType, newHirelingName)
	-- Recheck on purchase and name submission, even if the store offer was enabled earlier.
	if #player:getHirelingsInLamp() == 0 then
		GameStore.pendingHirelingNameOffers[player:getId()] = nil
		return queueSendStoreAlertToUser("Your hireling must be inside his/her lamp.", 250, player:getId(), GameStore.StoreErrors.STORE_ERROR_INFORMATION)
	end

	if player:getClient().version < 1200 then
		GameStore.reject("You cannot buy hireling change name on client 10, please relog on client 12 and try again.")
	end

	if productType == GameStore.ClientOfferTypes.CLIENT_STORE_OFFER_NAMECHANGE then
		local result = GameStore.canUseHirelingName(newHirelingName)
		if not result.ability then
			GameStore.reject(result.reason)
		end

		newHirelingName = newHirelingName:lower():gsub("(%l)(%w*)", function(a, b)
			return string.upper(a) .. b
		end)

		local playerId = player:getId()
		-- The client keeps the purchase dialog open until it receives this packet.
		-- The actual charge and rename still happen only after the hireling is selected.
		local message = "Close the store window to select which hireling should be renamed to " .. newHirelingName
		addPlayerEvent(sendStorePurchaseSuccessful, 200, playerId, message)
		addPlayerEvent(HandleHirelingNameChange, 550, playerId, offer, newHirelingName)
	else
		-- CIP HirelingNameChange (S 0xDB); do not reuse character-name RequestPurchaseData (type 1).
		GameStore.pendingHirelingNameOffers[player:getId()] = offer.id
		return addPlayerEvent(sendHirelingNameChange, 250, player:getId(), 0, 0)
	end
end

local function HandleHirelingSexChange(playerId, offer)
	local player = Player(playerId)
	if not player then
		return
	end

	local functionCallback = function(playerIdInFunction, data, hireling)
		local playerInFunction = Player(playerIdInFunction)
		if not playerInFunction then
			return
		end

		if not hireling then
			return playerInFunction:showInfoModal("Error", "Your must select a hireling.")
		end

		if hireling.active > 0 then
			return playerInFunction:showInfoModal("Error", "Your hireling must be inside his/her lamp.")
		end

		local changeTo, sexString, lookType
		if hireling.sex == HIRELING_SEX.FEMALE then
			changeTo = HIRELING_SEX.MALE
			sexString = "male"
			lookType = HIRELING_OUTFIT_DEFAULT.male
		else
			changeTo = HIRELING_SEX.FEMALE
			sexString = "female"
			lookType = HIRELING_OUTFIT_DEFAULT.female
		end

		local oldSex, oldLookType = hireling.sex, hireling.looktype
		local changed = chargeHirelingChange(playerInFunction, data.offer, hireling:getName(), function()
			hireling.sex = changeTo
			hireling.looktype = lookType
		end, function()
			hireling.sex = oldSex
			hireling.looktype = oldLookType
		end)
		if changed then
			logger.debug("{} sex was changed to {}", hireling:getName(), sexString)
		end
	end

	player:sendHirelingSelectionModal("Choose a Hireling", "Select a hireling below", functionCallback, { offer = offer })
end

function GameStore.processHirelingChangeSexPurchase(player, offer)
	if player:getClient().version < 1200 then
		GameStore.reject("You cannot buy hireling change sex on client 10, please relog on client 12 and try again.")
	end

	local message = "Close the store window to select which hireling should have the sex changed."
	local playerId = player:getId()
	addPlayerEvent(sendStorePurchaseSuccessful, 200, playerId, message)
	addPlayerEvent(HandleHirelingSexChange, 550, playerId, offer)
end

-- Hireling skills and outfits are account-wide unlocks kept in the player's KV (hireling-skills / hireling-outfits)
local function hirelingUnlockPurchaseHandlers(kind)
	local isSkill = kind == "skill"
	local scope = isSkill and "hireling-skills" or "hireling-outfits"
	local function unlockName(offer)
		return isSkill and GetHirelingSkillNameById(offer.id) or GetHirelingOutfitNameById(offer.id)
	end

	return {
		validate = function(player, offer)
			if player:getClient().version < 1200 then
				GameStore.reject("You cannot buy hireling " .. kind .. " on client 10, please relog on client 12 and try again.")
			end
			if player:getHirelingsCount() <= 0 then
				GameStore.reject("You need to have a hireling.")
			end
			local name = unlockName(offer)
			if not name then
				GameStore.reject("This offer is unavailable [2]")
			end
			if (isSkill and player:hasHirelingSkill(name)) or (not isSkill and player:hasHirelingOutfit(name)) then
				GameStore.reject(isSkill and "This hireling skill is already unlocked." or "This hireling outfit is already unlocked.")
			end
		end,
		deliver = function(player, offer, delivered)
			local name = unlockName(offer)
			-- Recorded before unlocking: validate guaranteed it was not owned, so undo can always clear it
			delivered[#delivered + 1] = function()
				player:kv():scoped(scope):set(name, false)
			end
			if isSkill then
				player:enableHirelingSkill(name)
			else
				player:enableHirelingOutfit(name)
			end
			player:getPosition():sendMagicEffect(isSkill and CONST_ME_MAGIC_BLUE or CONST_ME_MAGIC_GREEN)
			player:sendTextMessage(MESSAGE_EVENT_ADVANCE, "A new hireling " .. kind .. " has been added to all your hirelings")
		end,
		undo = undoInReverse,
	}
end

GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_HIRELING_SKILL] = hirelingUnlockPurchaseHandlers("skill")
GameStore.PurchaseHandlers[GameStore.OfferTypes.OFFER_TYPE_HIRELING_OUTFIT] = hirelingUnlockPurchaseHandlers("outfit")

--==Player==--
-- Character auction coins
function Player.canRemoveCoins(self, coins)
	return self:getTibiaCoins() >= coins
end

function Player.removeCoinsBalance(self, coins)
	if self:canRemoveCoins(coins) then
		sendStoreBalanceUpdating(self:getId(), true)
		return self:removeTibiaCoins(coins) == true
	end

	return false
end

function Player.addCoinsBalance(self, coins, update)
	if not self:addTibiaCoins(coins) then
		return false
	end
	if update then
		sendStoreBalanceUpdating(self:getId(), true)
	end
	return true
end

-- Transferable coins
function Player.canRemoveTransferableCoins(self, coins)
	return self:getTransferableCoins() >= coins
end

function Player.removeTransferableCoinsBalance(self, coins)
	if self:canRemoveTransferableCoins(coins) then
		sendStoreBalanceUpdating(self:getId(), true)
		return self:removeTransferableCoins(coins) == true
	end

	return false
end

function Player.addTransferableCoinsBalance(self, coins, update)
	if not self:addTransferableCoins(coins) then
		return false
	end
	if update then
		sendStoreBalanceUpdating(self:getId(), true)
	end
	return true
end

--- Support Functions
function GameStore.getStorePurchasableCoins(player)
	if configManager.getBoolean(configKeys.STORE_COMBINED_COINS) then
		return player:getTotalStoreCoins()
	end

	if configManager.getNumber(configKeys.STORE_COIN_TYPE) == GameStore.CoinType.Transferable then
		return player:getTransferableCoins()
	end

	return player:getTibiaCoins()
end

function Player.getTotalStoreCoins(self)
	return (self:getTransferableCoins() or 0) + (self:getTibiaCoins() or 0)
end

local function removeCombinedCoinsBalance(self, coins)
	local removed = self:removeTransferableAndTibiaCoins(coins) == true
	if removed then
		sendStoreBalanceUpdating(self:getId(), true)
	end
	return removed
end

local function removeStoreCoinsBalance(self, coins, offerCoinType)
	if offerCoinType == GameStore.CoinType.Transferable then
		return self:removeTransferableCoinsBalance(coins)
	end

	if configManager.getBoolean(configKeys.STORE_COMBINED_COINS) then
		return removeCombinedCoinsBalance(self, coins)
	end

	if configManager.getNumber(configKeys.STORE_COIN_TYPE) == GameStore.CoinType.Transferable then
		return self:removeTransferableCoinsBalance(coins)
	end

	return self:removeCoinsBalance(coins)
end

local function getStoreHistoryCoinType(offer)
	if offer.coinType == GameStore.CoinType.Transferable then
		return GameStore.CoinType.Transferable
	end

	if configManager.getBoolean(configKeys.STORE_COMBINED_COINS) then
		return offer.coinType or GameStore.CoinType.Coin
	end

	return configManager.getNumber(configKeys.STORE_COIN_TYPE)
end

-- How many coins of each type a charge of `price` takes, following removeStoreCoinsBalance.
-- Combined coins use transferable coins first (AccountRepositoryDB::removeCoins), so the split is
-- computed from the balance read right before the charge.
local function getStoreChargeSplit(self, price, offerCoinType)
	if offerCoinType == GameStore.CoinType.Transferable then
		return 0, price
	end

	if configManager.getBoolean(configKeys.STORE_COMBINED_COINS) then
		local fromTransferable = math.min(math.max(self:getTransferableCoins() or 0, 0), price)
		return price - fromTransferable, fromTransferable
	end

	if configManager.getNumber(configKeys.STORE_COIN_TYPE) == GameStore.CoinType.Transferable then
		return 0, price
	end

	return price, 0
end

-- Returns true and the charge details ({ price, coins, transferable, coinType, desc }) when the coins
-- were taken; the details are what refundCoinTransaction needs to give the same coins back.
function Player.makeCoinTransaction(self, offer, desc)
	if desc then
		desc = offer.name .. " (" .. desc .. ")"
	else
		desc = offer.name
	end

	local expBoostNextCount
	if offer.type == GameStore.OfferTypes.OFFER_TYPE_EXPBOOST then
		-- never write offer.price (it is the catalog offer, the same for everyone): charge a copy
		local boostPrice, expBoostCount = GameStore.getExpBoostPrice(self)
		local copy = {}
		for k, v in pairs(offer) do
			copy[k] = v
		end
		copy.price = boostPrice or offer.price
		offer = copy
		expBoostNextCount = expBoostCount + 1
	end

	if offer.price <= 0 then
		return true, { price = 0, coins = 0, transferable = 0, coinType = getStoreHistoryCoinType(offer), desc = desc }
	end

	if not self:canPayForOffer(offer.price, offer.coinType) then
		return false
	end

	local fromCoins, fromTransferable = getStoreChargeSplit(self, offer.price, offer.coinType)
	local op = removeStoreCoinsBalance(self, offer.price, offer.coinType)
	-- the boost counter only moves forward when the coins were really taken
	if op and expBoostNextCount then
		self:setStorageValue(GameStore.Storages.expBoostCount, expBoostNextCount)
	end

	-- When the transaction is successful add to the history
	if op then
		GameStore.insertHistory(self:getAccountId(), GameStore.HistoryTypes.HISTORY_TYPE_NONE, desc, offer.price * -1, getStoreHistoryCoinType(offer))
		return op, { price = offer.price, coins = fromCoins, transferable = fromTransferable, coinType = getStoreHistoryCoinType(offer), desc = desc }
	end

	return op
end

-- Gives back the coins taken by makeCoinTransaction (same types and amounts, from its charge details)
-- and records the refund in the store history. Returns true only when every coin was given back.
function Player.refundCoinTransaction(self, offer, charge)
	if not charge or (charge.price or 0) <= 0 then
		return charge ~= nil
	end

	local refunded = 0
	if charge.transferable > 0 and self:addTransferableCoins(charge.transferable) == true then
		refunded = refunded + charge.transferable
	end
	if charge.coins > 0 and self:addTibiaCoins(charge.coins) == true then
		refunded = refunded + charge.coins
	end

	if refunded > 0 then
		sendStoreBalanceUpdating(self:getId(), true)
		local desc = (charge.desc or offer.name) .. " (refund)"
		if not GameStore.insertHistory(self:getAccountId(), GameStore.HistoryTypes.HISTORY_TYPE_REFUND, desc, refunded, charge.coinType) then
			logger.error("[Player.refundCoinTransaction] refunded {} coins to account {} for '{}' but could not record the store history", refunded, self:getAccountId(), offer.name)
		end
	end

	return refunded == charge.price
end

-- Verifies if the player has enough resources to afford a store offer.
-- When storeCombinedCoins is enabled, store purchases use transferable coins first, then regular coins.
-- When storeCombinedCoins is disabled, only the configured storeCoinType is used (unless the offer requires transferable coins).
-- Player-to-player coin transfers use only transferable coins (see parseTransferableCoins).
-- @param coinsToRemove (number) - The amount of coins required for the offer.
-- @param offerCoinType (number|nil) - The coin type required by the offer.
-- @return (boolean) - Returns true if the player can pay for the offer, false otherwise.
function Player.canPayForOffer(self, coinsToRemove, offerCoinType)
	if offerCoinType == GameStore.CoinType.Transferable then
		return self:getTransferableCoins() >= coinsToRemove
	end

	if configManager.getBoolean(configKeys.STORE_COMBINED_COINS) then
		return self:getTotalStoreCoins() >= coinsToRemove
	end

	if configManager.getNumber(configKeys.STORE_COIN_TYPE) == GameStore.CoinType.Transferable then
		return self:getTransferableCoins() >= coinsToRemove
	end

	return self:getTibiaCoins() >= coinsToRemove
end

--- Other players functions

function Player.sendButtonIndication(self, value1, value2)
	local msg = NetworkMessage()
	msg:addByte(0x19)
	msg:addByte(value1) -- Sale
	msg:addByte(value2) -- New Item
	msg:sendToPlayer(self)
end

function Player.toggleSex(self)
	local currentSex = self:getSex()
	local playerOutfit = self:getOutfit()

	playerOutfit.lookAddons = 0
	if currentSex == PLAYERSEX_FEMALE then
		self:setSex(PLAYERSEX_MALE)
		playerOutfit.lookType = 128
	else
		self:setSex(PLAYERSEX_FEMALE)
		playerOutfit.lookType = 136
	end
	self:setOutfit(playerOutfit)
end

local function getHomeOffers(playerId)
	local player = Player(playerId)
	if not player then
		return {}
	end

	local GameStoreCategories = GameStore.Categories

	local offers = {}
	if GameStoreCategories then
		for k, category in ipairs(GameStoreCategories) do
			if category.offers then
				for _, offer in ipairs(category.offers) do
					if offer.home then
						table.insert(offers, offer)
					end
				end
			end
		end
	end

	return offers
end

function sendHomePage(playerId)
	local player = Player(playerId)
	if not player then
		return false
	end

	local msg = NetworkMessage()
	msg:addByte(GameStore.SendingPackets.S_StoreOffers)

	msg:addString("Home", "sendHomePage - Home")
	msg:addU32(0x0) -- Redirect ID (not used here)
	msg:addByte(0x0) -- Window Type
	msg:addByte(0x0) -- Collections Size
	msg:addU16(0x00) -- Collection Name

	local disableReasons = {}
	local homeOffers = getHomeOffers(player:getId())
	for p, offer in pairs(homeOffers) do
		local canBuy = player:canBuyOffer(offer)
		if canBuy.disabled == 1 then
			for index, disableTable in ipairs(disableReasons) do
				if canBuy.disabledReason == disableTable.reason then
					offer.disabledReadonIndex = index
				end
			end

			if offer.disabledReadonIndex == nil then
				offer.disabledReadonIndex = #disableReasons
				table.insert(disableReasons, canBuy.disabledReason)
			end
		end
	end

	msg:addU16(#disableReasons)
	for _, reason in ipairs(disableReasons) do
		msg:addString(reason, "sendHomePage - reason")
	end

	msg:addU16(#homeOffers) -- offers
	for p, offer in pairs(homeOffers) do
		local offerPrice = offer.type == GameStore.OfferTypes.OFFER_TYPE_EXPBOOST and GameStore.getExpBoostPrice(player) or offer.price
		if offer.type == GameStore.OfferTypes.OFFER_TYPE_NAMECHANGE and player:kv():get("namelock") then
			offerPrice = 0
		end

		msg:addString(offer.name, "sendHomePage - offer.name")
		msg:addByte(0x1) -- ?
		msg:addU32(offer.id or 0) -- id
		msg:addU16(0x1)
		msg:addU32(offerPrice)
		msg:addByte(offer.coinType or 0x00)

		msg:addByte((offer.disabledReadonIndex ~= nil) and 1 or 0)
		if offer.disabledReadonIndex ~= nil then
			msg:addByte(0x01)
			msg:addU16(offer.disabledReadonIndex)
			offer.disabledReadonIndex = nil -- Reseting the table to nil disable reason
		end

		if offer.state then
			if offer.state == GameStore.States.STATE_SALE then
				local daySub = offer.validUntil - os.date("*t").day
				if daySub >= 0 then
					msg:addByte(offer.state)
				else
					msg:addByte(GameStore.States.STATE_NONE)
				end
			else
				msg:addByte(offer.state)
			end
		else
			msg:addByte(GameStore.States.STATE_NONE)
		end

		local type = convertType(offer.type)

		msg:addByte(type)
		if type == GameStore.ConverType.SHOW_NONE then
			msg:addString(offer.icons[1], "sendHomePage - offer.icons[1]")
		elseif type == GameStore.ConverType.SHOW_MOUNT then
			local mount = Mount(offer.id)
			if not mount then
				msg:addU16(0)
			else
				msg:addU16(mount:getClientId())
			end
		elseif type == GameStore.ConverType.SHOW_ITEM then
			msg:addU16(offer.itemtype)
		elseif type == GameStore.ConverType.SHOW_OUTFIT then
			msg:addU16(player:getSex() == PLAYERSEX_FEMALE and offer.sexId.female or offer.sexId.male)
			local outfit = player:getOutfit()
			msg:addByte(outfit.lookHead)
			msg:addByte(outfit.lookBody)
			msg:addByte(outfit.lookLegs)
			msg:addByte(outfit.lookFeet)
		end

		msg:addByte(0) -- TryOn Type
		msg:addU16(0) -- Collection
		msg:addU16(0) -- Popularity Score
		msg:addU32(0) -- State New Until
		msg:addByte(0) -- User Configuration
		msg:addU16(0) -- Products Capacity
	end

	local banner = HomeBanners
	msg:addByte(#banner.images)
	for m, image in ipairs(banner.images) do
		msg:addString(image, "sendHomePage - image")
		msg:addByte(0x04) -- Banner Type (offer)
		msg:addU32(0x00) -- Offer Id
		msg:addByte(0)
		msg:addByte(0)
	end

	msg:addByte(banner.delay) -- Delay to swtich images

	msg:sendToPlayer(player)
	return true
end

local STORE_CATALOG_PRELOAD_OPCODE = 178

local function encodeStorePreloadCategoryName(name)
	return (name:gsub(".", function(byte)
		return string.format("%02X", string.byte(byte))
	end))
end

local function getStorePreloadCategories(player)
	local categories = GameStore.Categories or {}
	if player:getVocation():getId() == 0 then
		categories = getCategoriesRook()
	end

	local result = {}
	local seen = {}
	for _, category in ipairs(categories) do
		if type(category) == "table" and type(category.name) == "string" and type(category.offers) == "table"
			and GameStore.getCategoryByName(category.name) == category then
			local key = category.name:lower()
			if not seen[key] then
				seen[key] = true
				result[#result + 1] = category
			end
		end
	end
	return result
end

sendStorePreloadBatch = function(playerId)
	local player = Player(playerId)
	if not player then
		return false, false
	end

	local categories = getStorePreloadCategories(player)
	local scopeCount = #categories + 1
	local function sendMarker(payload)
		local ok, sent = pcall(function()
			return player:sendExtendedOpcode(STORE_CATALOG_PRELOAD_OPCODE, payload)
		end)
		return ok and sent == true
	end

	if not sendMarker("SB1|B|" .. scopeCount) then
		logger.warn("[GameStore.preload] outcome=unavailable player={} reason=extended-opcode", playerId)
		return false, sendMarker("SB1|F|unavailable")
	end

	local function fail(reason, detail)
		logger.error("[GameStore.preload] outcome=failed player={} reason={} detail={}", playerId, reason, detail or "none")
		return false, sendMarker("SB1|F|" .. reason)
	end

	local ok, err = pcall(function()
		assert(sendMarker("SB1|S|H"), "home-marker")
		local homeOk, homeResult = pcall(sendHomePage, playerId)
		assert(homeOk and homeResult ~= false, "home-send")

		for _, category in ipairs(categories) do
			local marker = "SB1|S|C|" .. encodeStorePreloadCategoryName(category.name)
			assert(sendMarker(marker), "category-marker")
			local categoryOk, categoryResult = pcall(sendShowStoreOffers, playerId, category, nil, true)
			assert(categoryOk and categoryResult ~= false, "category-send")
		end

		assert(sendMarker("SB1|E"), "complete-marker")
	end)
	if not ok then
		local reason = tostring(err):find("home%-marker") and "home_send_failed"
			or tostring(err):find("category%-marker") and "category_send_failed"
			or tostring(err):find("complete%-marker") and "complete_send_failed"
			or tostring(err):find("home%-send") and "home_send_failed"
			or tostring(err):find("category%-send") and "category_send_failed"
			or "catalog_send_failed"
		return fail(reason, err)
	end

	logger.info("[GameStore.preload] outcome=sent player={} scopes={}", playerId, scopeCount)
	return true
end

function GameStore.sendCatalogPreloadBatch(playerId)
	return sendStorePreloadBatch(playerId)
end

--exporting the method so other scripts can use to open store
function Player:openStore(serviceName)
	local playerId = self:getId()
	openStore(playerId)

	--local serviceType = msg:getByte()
	local category = GameStore.Categories and GameStore.Categories[1] or nil

	if serviceName and serviceName:lower() == "home" then
		return sendHomePage(playerId)
	end

	if serviceName and GameStore.getCategoryByName(serviceName) then
		category = GameStore.getCategoryByName(serviceName)
	end

	if category then
		addPlayerEvent(sendShowStoreOffers, 50, playerId, category)
	end
end
