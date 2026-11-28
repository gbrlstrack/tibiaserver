-- Run from the server root with Lua or LuaJIT.
dofile("data-global/lib/core/storages.lua")
local events, registered, received = {}, {}, {}
local player, dialog = { level = 49, storage = -1 }, nil
function CreatureEvent(name)
	return { register = function(event) events[name] = event end }
end
function Player(id) assert(id == player:getId()); return player end
function addEvent(callback, _, id) callback(id) end
function player:getId() return 100 end
function player:getGuid() return 42 end
function player:getLevel() return self.level end
function player:registerEvent(name) registered[name] = assert(events[name]) end
function player:getStorageValue(key) assert(key == 30061); return self.storage end
function player:setStorageValue(key, value) assert(key == 30061); self.storage = value end
function player:sendExtendedOpcode(opcode, state) assert(opcode == 176); self.status = state end
function player:sendTextMessage() end
function player:save() return true end
function ItemType(id) return { getName = function() return tostring(id) end } end

function ModalWindow(id, title, message)
	assert(type(id) == "number" and title and message)
	local window = { id = id, choices = {}, buttons = {} }
	function window:addChoice(index, name) self.choices[index] = name end
	function window:addButton(index, name) self.buttons[index] = name end
	function window:setDefaultEnterButton(index) self.enter = index end
	function window:setDefaultEscapeButton(index) self.escape = index end
	function window:sendToPlayer(target) assert(target == player); dialog = self end
	return window
end
dofile("data/libs/functions/modal_window_helper.lua")

SKILL_LEVEL, ITEM_ATTRIBUTE_CHARGES, RETURNVALUE_NOERROR = 8, 22, 0
Game = { createItem = function(id, count)
	assert(count == 1)
	local item = { id = id }
	function item:setAttribute(key, value) assert(key == ITEM_ATTRIBUTE_CHARGES); self.charges = value end
	function item:setOwner(owner) self.owner = owner end
	return item
end }
local inbox = {}
function inbox:getItems() return received end
function inbox:getMaxCapacity() return 20 end
function inbox:addItemEx(item) table.insert(received, item); return RETURNVALUE_NOERROR end
function player:getStoreInbox() return inbox end

dofile("data/scripts/creaturescripts/others/level_50_exercise_reward.lua")
local login = events.Level50ExerciseRewardLogin.onLogin
local advance = events.Level50ExerciseRewardAdvance.onAdvance
login(player)
local request = registered.Level50ExerciseRewardOpcode.onExtendedOpcode
local answer = registered.Level50ExerciseRewardModal.onModalWindow
assert(player.status == "claimed")
request(player, 176, "open")
assert(dialog == nil)
player.level = 50
advance(player, SKILL_LEVEL, 49, 50)
assert(player.status == "available")
request(player, 176, "open")
assert(#dialog.choices == 8 and dialog.buttons[dialog.enter] == "Resgatar" and dialog.buttons[dialog.escape] == "Fechar")
answer(player, dialog.id, dialog.escape, 255)
assert(player.status == "available" and #received == 0)

for choice = 1, 8 do
	player.level, player.storage = 65, -1
	login(player)
	assert(player.status == "available")
	request(player, 176, "open")
	assert(dialog.choices[choice] == tostring(55023 + choice))
	answer(player, dialog.id, dialog.enter, choice)
	local item = assert(received[choice])
	assert(item.id == 55023 + choice and item.charges == 15000 and item.owner == player)
	assert(player.status == "claimed" and player.storage == 1)
	answer(player, dialog.id, dialog.enter, choice)
	login(player)
	dialog = nil
	request(player, 176, "open")
	assert(dialog == nil and #received == choice and player.status == "claimed")
end
print("PASS level 49 to 50, eligible login, dismiss, eight choices, one claim and claimed login")
