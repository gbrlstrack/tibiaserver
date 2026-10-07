-- Runs on the game dispatcher. This consumer only refreshes state; it never grants benefits.
local updates = GlobalEvent("PaymentAccountUpdates")
local schemaReady = false
local nextSchemaCheck = 0

function updates.onThink(interval, lastExecution)
	local now = os.time()
	if not schemaReady and now >= nextSchemaCheck then
		nextSchemaCheck = now + 60
		local schema = db.storeQuery("SELECT COUNT(*) AS `tables_count` FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('myaac_payment_outbox', 'myaac_payment_consumers')")
		if schema then
			schemaReady = Result.getNumber(schema, "tables_count") == 2
			Result.free(schema)
		end
	end

	-- Capture the batch before refresh. Newer events are left for the next tick.
	local lastEvent
	if schemaReady then
		local batch = db.storeQuery("SELECT COALESCE(MAX(`id`), 0) AS `event_id` FROM `myaac_payment_outbox`")
		if batch then
			lastEvent = Result.getString(batch, "event_id")
			Result.free(batch)
		end
	end

	local complete = true
	local online = {}
	for _, player in ipairs(Game.getPlayers()) do
		online[player:getId()] = true
		local ok, refreshed = pcall(function()
			if not player:refreshAccount() then
				return false
			end
			return player:syncVipStatus(true)
		end)
		if not ok or not refreshed then
			if not ok then
				PaymentVipState[player:getId()] = nil
			end
			complete = false
		end
	end
	for id in pairs(PaymentVipState) do
		if not online[id] then
			PaymentVipState[id] = nil
		end
	end

	if complete and lastEvent then
		local world = configManager.getNumber(configKeys.WORLD_ID)
		-- Monotonic cursor per world; a failed refresh never advances it.
		db.query("INSERT INTO `myaac_payment_consumers` (`world_id`, `last_event_id`, `updated_at`) VALUES (" .. world .. ", " .. lastEvent .. ", " .. now .. ") ON DUPLICATE KEY UPDATE `last_event_id` = GREATEST(`last_event_id`, VALUES(`last_event_id`)), `updated_at` = VALUES(`updated_at`)")
	end
	return true
end

updates:interval(2000)
updates:register()
