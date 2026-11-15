-- Actual boat positions in world.otbm differ slightly from TibiaWiki's dock
-- markers. Land on the adjacent walkable dock, never on the solid boat itself.
local routes = {
	{ boat = Position(33789, 32868, 7), destination = Position(33634, 32770, 7) }, -- Silvertides -> Fading Isles
	{ boat = Position(33633, 32770, 7), destination = Position(33778, 32661, 7) }, -- Fading Isles -> Naga Cemetery
	{ boat = Position(33777, 32660, 7), destination = Position(33904, 32760, 7) }, -- Naga Cemetery -> Emerald Gardens
	{ boat = Position(33903, 32759, 7), destination = Position(33790, 32868, 7) }, -- Emerald Gardens -> Silvertides
}

local nagaBoats = Action()

function nagaBoats.onUse(player, item, fromPosition, target, toPosition, isHotkey)
	local route
	for _, entry in ipairs(routes) do
		if item:getPosition() == entry.boat then
			route = entry
			break
		end
	end
	if not route then
		return false
	end

	if not configManager.getBoolean(configKeys.TOGGLE_FREE_QUEST) or not player:kv():scoped("free-quests"):get("within-the-tides-shortcuts") then
		player:sendCancelMessage("You have not earned the nagas' permission to use this boat.")
		return true
	end

	local destinationTile = Tile(route.destination)
	if not destinationTile then
		player:sendCancelMessage(RETURNVALUE_NOTPOSSIBLE)
		return true
	end
	local result = destinationTile:queryAdd(player)
	if result ~= RETURNVALUE_NOERROR then
		player:sendCancelMessage(result)
		return true
	end

	local departure = player:getPosition()
	if player:teleportTo(route.destination) then
		departure:sendMagicEffect(CONST_ME_TELEPORT)
		player:getPosition():sendMagicEffect(CONST_ME_TELEPORT)
	end
	return true
end

-- Bind the boat item type as it has no action/unique id in the map.
-- Position filtering keeps decorative boats and carried items out of the route.
nagaBoats:id(39756)
nagaBoats:register()
