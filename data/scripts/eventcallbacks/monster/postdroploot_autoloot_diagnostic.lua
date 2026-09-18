-- Temporary automatic diagnostics: no player command or feature toggle is required.
local callback = EventCallback("MonsterPostDropLootAutoLootDiagnostic")
local nextReport = 0

logger.info("[AutoLoot diagnostic] Automatic kill diagnostic script loaded (v1).")

function callback.monsterPostDropLoot(monster, corpse)
	local now = os.time()
	if now < nextReport then
		return
	end
	nextReport = now + 30

	local player = Player(corpse:getCorpseOwner())
	if not player then
		logger.warn("[AutoLoot diagnostic] monster={} corpseOwner={} player not found", monster:getName(), corpse:getCorpseOwner())
		return
	end

	local pouchInInbox = false
	local inbox = player:getStoreInbox()
	if inbox then
		for _, item in ipairs(inbox:getItems(true)) do
			if item:getId() == ITEM_GOLD_POUCH then
				pouchInInbox = true
				break
			end
		end
	end

	if not player.getAutoLootStatus then
		logger.warn("[AutoLoot diagnostic] Running executable has no getAutoLootStatus. monster={} player={} config={} pouchInInbox={} legacyOption={}. Check the server build and executable path.",
			monster:getName(), player:getName(), tostring(configManager.getBoolean(configKeys.AUTOLOOT)), tostring(pouchInInbox), tostring(player:getFeature(Features.AutoLoot)))
		return
	end

	local status = player:getAutoLootStatus()
	logger.info("[AutoLoot diagnostic] monster={} player={} config={} pouchInInbox={} enginePouch={} enabled={} acceptedOnly={} filterCount={} corpseItems={}",
		monster:getName(), player:getName(), tostring(status.configured), tostring(pouchInInbox), tostring(status.hasPouch), tostring(status.enabled), tostring(status.acceptedOnly), status.filterCount, #corpse:getItems(true))
end

callback:register()
