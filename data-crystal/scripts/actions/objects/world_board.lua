local scriptConfig = {
	itemId = 19236,
	registerPositions = {
		{ x = 350, y = 642, z = 6 },
	},
}

local worldBoard = Action()

function worldBoard.onUse(player, item, fromPosition, target, toPosition, isHotkey)
	-- If the item id is not the one on the worldboard, it will return here
	if item:getId() ~= scriptConfig.itemId then
		return false
	end

	local serverName = configManager.getString(configKeys.SERVER_NAME)
	local website = configManager.getString(configKeys.URL):gsub("/+$", "")
	local communicates = {
		string.format("Welcome to %s! Visit our website: %s/", serverName, website),
		string.format("Support %s with a donation: %s/?payments", serverName, website),
		string.format("For questions or issue reports, visit %s/", website),
	}

	for index, value in pairs(communicates) do
		player:sendTextMessage(MESSAGE_EVENT_ADVANCE, value)
	end
	return true
end

-- Usage: action:position(position, itemId)
-- Explanation: The variable "item id" is optional, the id or the name of the item can be added, the item will be created in the map if it does not exist. If it already exists on the map, it will send a warning informing (in the distro) so the id must be removed so that the warning disappears keeping only the position)
for index, value in pairs(scriptConfig.registerPositions) do
	worldBoard:position(value, scriptConfig.itemId)
end

worldBoard:register()
