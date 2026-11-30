local OPCODE = 178
local requestSessions = {}

local function sendFrame(player, frame)
	local ok, result = pcall(player.sendExtendedOpcode, player, OPCODE, frame)
	return ok and result == true
end

local function claimSessionRequest(player)
	local guid = player:getGuid()
	if requestSessions[guid] then return false end
	requestSessions[guid] = true
	return true
end

local event = CreatureEvent("StoreCatalogPreloadOpcode")
function event.onExtendedOpcode(player, opcode, buffer)
	if opcode ~= OPCODE or buffer ~= "SB1|P" then
		return true
	end
	if not player then
		return true
	end
	local client = player:getClient()
	if not client or client.version < 1200 then
		sendFrame(player, "SB1|F|unsupported")
		return true
	end
	if not claimSessionRequest(player) then
		return true
	end

	local opened, openResult = pcall(openStore, player:getId())
	if not opened or openResult == false then
		sendFrame(player, "SB1|F|open_failed")
		return true
	end
	if not GameStore or type(GameStore.sendCatalogPreloadBatch) ~= "function" then
		sendFrame(player, "SB1|F|unsupported")
		return true
	end

	local ok, result, failureNotified = pcall(GameStore.sendCatalogPreloadBatch, player:getId())
	if not ok then
		logger.error("[StoreCatalogPreload] Batch failed for player {}: {}", player:getName(), result)
		sendFrame(player, "SB1|F|server_error")
	elseif result == false and not failureNotified then
		sendFrame(player, "SB1|F|server_error")
	end
	return true
end
event:register()

local login = CreatureEvent("StoreCatalogPreloadLogin")
function login.onLogin(player)
	requestSessions[player:getGuid()] = nil
	player:registerEvent("StoreCatalogPreloadOpcode")
	player:registerEvent("StoreCatalogPreloadLogout")
	return true
end
login:register()

local logout = CreatureEvent("StoreCatalogPreloadLogout")
function logout.onLogout(player)
	requestSessions[player:getGuid()] = nil
	return true
end
logout:register()
