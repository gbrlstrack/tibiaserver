-- Runs on the game dispatcher. This consumer only refreshes state; it never grants benefits.
local updates = GlobalEvent("PaymentAccountUpdates")
local sources = {
	{ outbox = "myaac_payment_outbox", consumer = "myaac_payment_consumers" },
	{ outbox = "myaac_payment_restitution_outbox", consumer = "myaac_payment_restitution_consumers" },
	{ outbox = "myaac_payment_compensation_outbox", consumer = "myaac_payment_compensation_consumers" },
}
local nextSchemaCheck = 0

function updates.onThink(interval, lastExecution)
	local now = os.time()
	if now >= nextSchemaCheck then
		nextSchemaCheck = now + 60
		for _, source in ipairs(sources) do
			-- Missing v3 tables are normal on schema v2. Cache each source's
			-- availability, and discover an explicit migration on a later tick.
			local ok, ready = pcall(function()
				local schema = db.storeQuery("SELECT COUNT(*) AS `tables_count` FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('" .. source.outbox .. "', '" .. source.consumer .. "')")
				if not schema then
					return false
				end
				local present = Result.getNumber(schema, "tables_count") == 2
				Result.free(schema)
				return present
			end)
			source.ready = ok and ready
		end
	end

	-- Capture every batch before any refresh. Newer events wait for the next
	-- tick. Keep BIGINT ids as decimal strings (Lua numbers lose precision).
	local batches = {}
	for _, source in ipairs(sources) do
		if source.ready then
			local ok, lastEvent = pcall(function()
				local batch = db.storeQuery("SELECT COALESCE(MAX(`id`), 0) AS `event_id` FROM `" .. source.outbox .. "`")
				if not batch then
					return nil
				end
				local value = Result.getString(batch, "event_id")
				Result.free(batch)
				-- Only an unsigned decimal from the database can enter SQL.
				if type(value) == "string" and #value <= 20 and value:match("^%d+$") then
					return value
				end
				return nil
			end)
			if ok and lastEvent then
				batches[#batches + 1] = { consumer = source.consumer, lastEvent = lastEvent }
			end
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

	if complete then
		local world = configManager.getNumber(configKeys.WORLD_ID)
		for _, batch in ipairs(batches) do
			-- Independent monotonic cursors per source/world. A failed refresh
			-- advances none; failure to write one cursor cannot stop the others.
			pcall(function()
				db.query("INSERT INTO `" .. batch.consumer .. "` (`world_id`, `last_event_id`, `updated_at`) VALUES (" .. world .. ", " .. batch.lastEvent .. ", " .. now .. ") ON DUPLICATE KEY UPDATE `last_event_id` = GREATEST(`last_event_id`, VALUES(`last_event_id`)), `updated_at` = VALUES(`updated_at`)")
			end)
		end
	end
	return true
end

updates:interval(2000)
updates:register()
