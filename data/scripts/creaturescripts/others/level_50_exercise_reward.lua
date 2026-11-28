local opcode = 176
local modalId = 65001
local modalButtonClaim = 0
local rewardStorage = tonumber(Storage.PlayerWeaponReward)
local charges = 15000
local weapons = { 55024, 55025, 55026, 55027, 55028, 55029, 55030, 55031 }
local pending = {}

local function canClaim(player)
	return player:getLevel() >= 50 and player:getStorageValue(rewardStorage) ~= 1
end

local function sendStatus(player)
	player:sendExtendedOpcode(opcode, canClaim(player) and "available" or "claimed")
end

local function sendModal(player)
	if not canClaim(player) then
		sendStatus(player)
		return
	end

	local window = ModalWindow({ title = "Presente de level 50", message = "Escolha uma arma de treino com 15.000 cargas. Ela ficará vinculada a este personagem." })
	for _, itemId in ipairs(weapons) do
		local itemType = ItemType(itemId)
		window:addChoice(itemType:getName())
	end
	window:addButton(0, "Resgatar")
	window:addButton(1, "Fechar")
	window:setDefaultEnterButton(0)
	window:setDefaultEscapeButton(1)
	pending[player:getGuid()] = true
	window:sendToPlayer(player)
end

local event = CreatureEvent("Level50ExerciseRewardOpcode")
function event.onExtendedOpcode(player, receivedOpcode, buffer)
	if receivedOpcode ~= opcode then
		return true
	end
	if buffer == "?" then
		sendStatus(player)
	elseif buffer == "open" then
		sendModal(player)
	end
	return true
end
event:register()

local modal = CreatureEvent("Level50ExerciseRewardModal")
function modal.onModalWindow(player, id, buttonId, choiceId)
	if id ~= modalId then
		return true
	end
	local guid = player:getGuid()
	if not pending[guid] then
		return true
	end
	pending[guid] = nil
	if buttonId ~= modalButtonClaim or not canClaim(player) or choiceId < 0 or choiceId >= #weapons then
		sendStatus(player)
		return true
	end

	local itemId = weapons[choiceId + 1]
	local itemType = ItemType(itemId)
	if not itemType then
		sendStatus(player)
		return true
	end

	local item = Game.createItem(itemId, 1)
	if not item then
		player:sendTextMessage(MESSAGE_FAILURE, "Não foi possível criar a recompensa. Tente novamente.")
		sendStatus(player)
		return true
	end
	item:setAttribute(ITEM_ATTRIBUTE_DESCRIPTION, "This exercise weapon is bound to its owner and cannot be traded or sold.")
	item:setAttribute(ITEM_ATTRIBUTE_CHARGES, charges)
	item:setOwner(player)
	local inbox = player:getStoreInbox()
	if not inbox or #inbox:getItems() >= inbox:getMaxCapacity() or inbox:addItemEx(item, INDEX_WHEREEVER, FLAG_NOLIMIT) ~= RETURNVALUE_NOERROR then
		item:remove()
		player:sendTextMessage(MESSAGE_FAILURE, "Libere espaço na Store Inbox para receber a recompensa.")
		sendStatus(player)
		return true
	end

	player:setStorageValue(rewardStorage, 1)
	if not player:save() then
		player:setStorageValue(rewardStorage, -1)
		item:remove()
		player:sendTextMessage(MESSAGE_FAILURE, "Não foi possível salvar a recompensa. Tente novamente.")
		sendStatus(player)
		return true
	end
	player:sendExtendedOpcode(opcode, "claimed")

	player:sendTextMessage(MESSAGE_EVENT_ADVANCE, string.format("Você recebeu uma %s vinculada, com %d cargas.", itemType:getName(), charges))
	sendStatus(player)
	return true
end
modal:register()

	if item:getOwnerId() == self:getGuid() then
		local destinationPlayer = toCylinder and toCylinder.getPlayer and toCylinder:getPlayer()
		if destinationPlayer and destinationPlayer:getGuid() ~= self:getGuid() then
			self:sendCancelMessage(RETURNVALUE_NOTPOSSIBLE)
			return false
		end
		if toPosition.x ~= CONTAINER_POSITION and toPosition.x ~= 65535 then
			self:sendCancelMessage(RETURNVALUE_NOTPOSSIBLE)
			return false
		end
	end
	return true
end
movement:register()

local login = CreatureEvent("Level50ExerciseRewardLogin")
function login.onLogin(player)
	player:registerEvent("Level50ExerciseRewardOpcode")
	player:registerEvent("Level50ExerciseRewardModal")
	player:registerEvent("Level50ExerciseRewardLogout")
	sendStatus(player)
	return true
end
login:register()

local advance = CreatureEvent("Level50ExerciseRewardAdvance")
function advance.onAdvance(player, skill, oldLevel, newLevel)
	if skill == SKILL_LEVEL and oldLevel < 50 and newLevel >= 50 then
		sendStatus(player)
	end
	return true
end
advance:register()

local logout = CreatureEvent("Level50ExerciseRewardLogout")
function logout.onLogout(player)
	pending[player:getGuid()] = nil
	return true
end
logout:register()
