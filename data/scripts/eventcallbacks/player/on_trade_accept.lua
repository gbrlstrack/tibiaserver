local callback = EventCallback("PlayerOnTradeAcceptBaseEvent")

function callback.playerOnTradeAccept(player, target, item, targetItem)
	local function containsOwnedItem(owner, candidate, visited)
		if not candidate then
			return false
		end
		local uid = candidate.uid
		if visited[uid] then
			return false
		end
		visited[uid] = true
		if candidate:getOwnerId() == owner:getGuid() then
			return true
		end
		if candidate:isContainer() then
			for _, nested in ipairs(candidate:getItems()) do
				if containsOwnedItem(owner, nested, visited) then
					return true
				end
			end
		end
		return false
	end
	if containsOwnedItem(player, item, {}) or containsOwnedItem(target, targetItem, {}) then
		return false
	end
	player:closeForge()
	target:closeForge()
	player:closeImbuementWindow()
	target:closeImbuementWindow()
	return true
end

callback:register()
