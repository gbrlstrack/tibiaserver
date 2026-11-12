local opcode = 174
local receive = CreatureEvent("ItemTogglesOpcode")

function receive.onExtendedOpcode(player, receivedOpcode, buffer)
	if receivedOpcode ~= opcode then
		return true
	end

	local toggle, value = buffer:match("^([af])([01])$")
	if buffer ~= "?" and not toggle then
		return true
	end

	if toggle == "a" then
		local status = player:getAutoLootStatus()
		if status.configured and status.hasPouch then
			if value == "1" then
				player:kv():remove("lootPouch.autoLootDisabled")
			else
				player:kv():set("lootPouch.autoLootDisabled", true)
			end
		end
	elseif toggle == "f" then
		if value == "1" then
			player:kv():remove("talkaction.potions.flask")
		else
			player:kv():set("talkaction.potions.flask", true)
		end
	end

	player:sendItemToggleState()
	return true
end

receive:register()

local login = CreatureEvent("ItemTogglesLogin")

function login.onLogin(player)
	player:registerEvent("ItemTogglesOpcode")
	return true
end

login:register()
