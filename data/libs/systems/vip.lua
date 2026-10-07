local config = {
	outfits = {},
	mounts = {},
}

PaymentVipState = PaymentVipState or {}

function Player.onRemoveVip(self)
	self:sendTextMessage(MESSAGE_ADMINISTRATOR, "Your VIP status has expired. All VIP benefits have been removed.")

	for _, outfit in ipairs(config.outfits) do
		self:removeOutfit(outfit)
	end

	for _, mount in ipairs(config.mounts) do
		self:removeMount(mount)
	end

	local playerOutfit = self:getOutfit()
	if table.contains(config.outfits, playerOutfit.lookType) then
		if self:getSex() == PLAYERSEX_FEMALE then
			playerOutfit.lookType = 136
		else
			playerOutfit.lookType = 128
		end
		playerOutfit.lookAddons = 0

		self:setOutfit(playerOutfit)
	end

	self:kv():scoped("account"):remove("vip-system")
	PaymentVipState[self:getId()] = false
end

function Player.onAddVip(self, days, silent)
	if not silent then
		self:sendTextMessage(MESSAGE_EVENT_ADVANCE, string.format("You have been granted %s days of VIP status.", days))
	end

	for _, outfit in ipairs(config.outfits) do
		self:addOutfitAddon(outfit, 3)
	end

	for _, mount in ipairs(config.mounts) do
		self:addMount(mount)
	end

	self:kv():scoped("account"):set("vip-system", true)
	PaymentVipState[self:getId()] = true
end

function Player.sendVipStatus(self)
	if self:getVipDays() == 0xFFFF then
		self:sendTextMessage(MESSAGE_LOGIN, "You have unlimited VIP status.")
		return true
	end

	local playerVipTime = self:getVipTime()
	if playerVipTime < os.time() then
		self:sendTextMessage(MESSAGE_STATUS, "Your VIP status is currently inactive.")
		return true
	end

	local remainingTime = playerVipTime - os.time()
	local timeStr = Game.getTimeInWords(remainingTime)

	self:sendTextMessage(MESSAGE_LOGIN, string.format("You have %s of VIP time remaining.", timeStr))
	return true
end

-- Account duration comes from the database; applied benefits are tracked per character.
function Player.syncVipStatus(self, silent)
	if not configManager.getBoolean(configKeys.VIP_SYSTEM_ENABLED) then
		return true
	end
	local active = self:isVip()
	local previous = PaymentVipState[self:getId()]
	if previous == active then
		return true
	end
	if active then
		self:onAddVip(self:getVipDays(), silent)
	elseif previous == true or self:kv():scoped("account"):get("vip-system") then
		self:onRemoveVip()
	else
		PaymentVipState[self:getId()] = false
	end
	if configManager.getBoolean(configKeys.XP_DISPLAY_MODE) then
		local baseRate = self:getFinalBaseRateExperience() * 100
		local bonus = math.min(configManager.getNumber(configKeys.VIP_BONUS_EXP), 100)
		if active and bonus > 0 then
			baseRate = baseRate * (1 + bonus / 100)
		end
		if self:isPremium() and os.time() < CakeQuest.get(CakeQuest.Keys.WorldBonusUntil, 0) then
			baseRate = baseRate * (1 + CakeQuest.Config.EXP_BONUS_PERCENT / 100)
		end
		self:setBaseXpGain(baseRate)
	end
	self:reloadData()
	return true
end
