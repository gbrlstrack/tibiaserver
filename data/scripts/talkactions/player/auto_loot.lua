local feature = TalkAction("!autoloot")

function feature.onSay(player, words, param)
	if not configManager.getBoolean(configKeys.AUTOLOOT) then
		player:sendCancelMessage("Automatic looting is disabled on this server.")
		return true
	end
	player:sendTextMessage(MESSAGE_EVENT_ADVANCE, "AutoLoot is automatic while you carry a Loot Pouch. Configure accepted or skipped items in Quick Loot. Without a Loot Pouch, use manual Quick Loot.")
	return true
end

feature:separator(" ")
feature:groupType("normal")
feature:register()
