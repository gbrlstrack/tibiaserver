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
			local container = item:getContainer()
			if container then
				for _, child in ipairs(container:getItems(true)) do
					if matches(child) then
						return child
					end
				end
			end
		end
	end
	return nil
end
