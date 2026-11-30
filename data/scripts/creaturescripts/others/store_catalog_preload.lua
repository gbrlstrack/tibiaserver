local OPCODE = 178
local RATE_WINDOW_SECONDS = 2
local MAX_REQUESTS_PER_WINDOW = 2
local requestWindows = {}

local function sendFrame(player, frame)
	local ok, result = pcall(player.sendExtendedOpcode, player, OPCODE, frame)
	return ok and result == true
end

local function allowRequest(player)
	local guid = player:getGuid()
	local now = os.time()
	local window = requestWindows[guid]
	if not window or now - window.startedAt >= RATE_WINDOW_SECONDS then
		requestWindows[guid] = { startedAt = now, count = 1 }
		return true
	end
	if window.count >= MAX_REQUESTS_PER_WINDOW then
		return false
	end
	window.count = window.count + 1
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
	if not allowRequest(player) then
		sendFrame(player, "SB1|F|rate_limited")
		return true
	end

	local client = player:getClient()
	if not client or client.version < 1200 then
		sendFrame(player, "SB1|F|unsupported")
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
	requestWindows[player:getGuid()] = nil
	player:registerEvent("StoreCatalogPreloadOpcode")
	player:registerEvent("StoreCatalogPreloadLogout")
	return true
end
login:register()

local logout = CreatureEvent("StoreCatalogPreloadLogout")
function logout.onLogout(player)
	requestWindows[player:getGuid()] = nil
	return true
end
logout:register()
