BankingLicense = {
	itemId = 6498, -- Reuse the existing certificate appearance without replacing quest items.
	attribute = "store.bankingLicense",
}

function Player:getBankingLicense()
	local function matches(item)
		return item:getId() == BankingLicense.itemId
			and item:getCustomAttribute(BankingLicense.attribute) == 1
			and item:getOwnerId() == self:getGuid()
	end
	-- Include equipped items, nested backpacks and the Store Inbox, but not depots.
	for slot = CONST_SLOT_FIRST, CONST_SLOT_LAST do
		local item = self:getSlotItem(slot)
		if item then
			if matches(item) then
				return item
			end
			-- getSlotItem already assigns the Container metatable. getContainer()
			-- returns raw userdata in this engine, so do not call methods on it.
			if item:isContainer() then
				for _, child in ipairs(item:getItems(true)) do
					if matches(child) then
						return child
					end
				end
			end
		end
	end
	return nil
end
