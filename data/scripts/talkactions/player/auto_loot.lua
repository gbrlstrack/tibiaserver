local feature = TalkAction("!autoloot")

function feature.onSay(player, words, param)
	local status = player.getAutoLootStatus and player:getAutoLootStatus()
	local hasPouch
	if status then
		hasPouch = status.hasPouch
	else
		hasPouch = player:getItemById(23721, true) ~= nil
	end
	if not hasPouch then
		player:sendCancelMessage("You must carry a Loot Pouch from the Store to use !autoloot.")
		return true
	end
	-- Older executables used features.autoloot; the pouch implementation does not.
	-- Check the running engine instead of reporting success from config.lua alone.
	if not player.getAutoLootStatus then
		local legacyValue = player:getFeature(Features.AutoLoot)
		player:sendTextMessage(MESSAGE_EVENT_ADVANCE, string.format(
			"AutoLoot diagnostic unavailable in this executable. Recompile and restart the server with the updated sources. Loaded autoLoot config: %s. Legacy character option: %s.",
			tostring(configManager.getBoolean(configKeys.AUTOLOOT)), tostring(legacyValue)
		))
		return true
	end

	local message = string.format(
		"AutoLoot (engine): %s. Config: %s. Loot Pouch detected: %s. Quick Loot filter: %s (%d entries).",
		status.enabled and "enabled" or "disabled",
		status.configured and "enabled" or "disabled",
		status.hasPouch and "yes" or "no",
		status.acceptedOnly and "accepted items only" or "skip listed items",
		status.filterCount
	)
	if status.acceptedOnly and status.filterCount == 0 then
		message = message .. " Your accepted list is empty: no drops will be collected. Add items or switch Quick Loot to skip listed items."
	end
	message = message .. " Collection is automatic with a Loot Pouch; on/off is not required."
	player:sendTextMessage(MESSAGE_EVENT_ADVANCE, message)
	return true
end

feature:separator(" ")
feature:groupType("normal")
feature:register()
