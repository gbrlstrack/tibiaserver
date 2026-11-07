-- A stance is a persistent choice, not a timed spell. Keep its selection and
-- attribute condition together; every switch removes the previous group's buff.
Stances = {}

-- ConditionParam_t::CONDITION_PARAM_BUFF_HEALINGRECEIVED is implemented as 83.
-- Older executables support the parameter but did not export its Lua name.
local healingReceived = CONDITION_PARAM_BUFF_HEALINGRECEIVED or 83

local function buff(subId, parameters)
	local condition = Condition(CONDITION_ATTRIBUTES)
	condition:setParameter(CONDITION_PARAM_SUBID, subId)
	condition:setParameter(CONDITION_PARAM_TICKS, -1)
	condition:setParameter(CONDITION_PARAM_BUFF_SPELL, true)
	for parameter, value in pairs(parameters or {}) do
		condition:setParameter(parameter, value)
	end
	return condition
end

local primary = {
	[STANCE_PROTECTOR] = {
		vocation = VOCATION.BASE_ID.KNIGHT, effect = 299, subId = AttrSubId_BloodRageProtector,
		condition = buff(AttrSubId_BloodRageProtector, {
			[CONDITION_PARAM_SKILL_SHIELDPERCENT] = 130,
			[CONDITION_PARAM_BUFF_DAMAGEDEALT] = 85,
			[CONDITION_PARAM_BUFF_DAMAGERECEIVED] = 85,
		}),
	},
	[STANCE_BLOOD_RAGE] = {
		vocation = VOCATION.BASE_ID.KNIGHT, effect = 5, subId = AttrSubId_BloodRageProtector,
		condition = buff(AttrSubId_BloodRageProtector, {
			[CONDITION_PARAM_SKILL_MELEEPERCENT] = 130,
			[CONDITION_PARAM_BUFF_DAMAGERECEIVED] = 115,
			[CONDITION_PARAM_DISABLE_DEFENSE] = true,
		}),
	},
	[STANCE_SHARPSHOOTER] = {
		vocation = VOCATION.BASE_ID.PALADIN, effect = 5, subId = AttrSubId_Sharpshooter,
		condition = buff(AttrSubId_Sharpshooter, { [CONDITION_PARAM_SKILL_DISTANCEPERCENT] = 140 }),
	},
	[STANCE_DIVINE_DEFIANCE] = {
		vocation = VOCATION.BASE_ID.PALADIN, effect = 299, subId = AttrSubId_DivineDefiance,
		condition = buff(AttrSubId_DivineDefiance),
	},
	[STANCE_SHARED_CONSERVATION] = {
		vocation = VOCATION.BASE_ID.DRUID, effect = 287, subId = AttrSubId_DruidSharedConservation,
		condition = buff(AttrSubId_DruidSharedConservation, { [healingReceived] = 110 }),
	},
	[STANCE_ELEMENTAL_SYNTHESIS] = {
		vocation = VOCATION.BASE_ID.DRUID, effect = 388, subId = AttrSubId_DruidElementalSynthesis,
		condition = buff(AttrSubId_DruidElementalSynthesis),
	},
	[STANCE_SAP_STRENGTH] = { vocation = VOCATION.BASE_ID.SORCERER, effect = 311 },
	[STANCE_EXPOSE_WEAKNESS] = { vocation = VOCATION.BASE_ID.SORCERER, effect = 288 },
}

local elemental = {
	[STANCE_MASTER_OF_FLAMES] = {
		vocation = VOCATION.BASE_ID.SORCERER, effect = 5, subId = AttrSubId_SorcererMasterOfFlames,
		condition = buff(AttrSubId_SorcererMasterOfFlames),
	},
	[STANCE_MASTER_OF_THUNDER] = {
		vocation = VOCATION.BASE_ID.SORCERER, effect = 287, subId = AttrSubId_SorcererMasterOfThunder,
		condition = buff(AttrSubId_SorcererMasterOfThunder),
	},
	[STANCE_MASTER_OF_DECAY] = {
		vocation = VOCATION.BASE_ID.SORCERER, effect = 285, subId = AttrSubId_SorcererMasterOfDecay,
		condition = buff(AttrSubId_SorcererMasterOfDecay),
	},
}

local function clearConditions(player, definitions, keepSubId)
	for _, definition in pairs(definitions) do
		if definition.subId and definition.subId ~= keepSubId then
			player:removeCondition(CONDITION_ATTRIBUTES, CONDITIONID_COMBAT, definition.subId)
		end
	end
end

local function select(player, stance, definitions, getter, setter, showEffect)
	local definition = definitions[stance]
	if not definition or player:getVocation():getBaseId() ~= definition.vocation then
		return false
	end

	local current = player[getter](player)
	local previous = definitions[current]
	local previousCondition = previous and previous.subId and player:getCondition(CONDITION_ATTRIBUTES, CONDITIONID_COMBAT, previous.subId)
	-- Re-selecting must not call the native toggle setter or clear a Sorcerer's
	-- prepared elemental conversion. It can still repair a missing condition.
	local keep = current == stance and previousCondition and definition.subId
	clearConditions(player, definitions, keep)
	if definition.condition and not keep and not player:addCondition(definition.condition) then
		if previousCondition then
			player:addCondition(previousCondition)
		end
		return false
	end

	if current ~= stance and not player[setter](player, stance) then
		clearConditions(player, definitions)
		if previousCondition then
			player:addCondition(previousCondition)
		end
		return false
	end
	if showEffect ~= false and (current ~= stance or (definition.condition and not keep)) then
		player:getPosition():sendMagicEffect(definition.effect)
	end
	return true
end

function Stances.selectPrimary(player, stance, showEffect)
	return select(player, stance, primary, "getStance", "setStance", showEffect)
end

function Stances.toggleCrippling(player, stance)
	if (stance ~= STANCE_SAP_STRENGTH and stance ~= STANCE_EXPOSE_WEAKNESS)
		or player:getVocation():getBaseId() ~= VOCATION.BASE_ID.SORCERER then
		return false
	end
	if player:getStance() == stance then
		if not player:setStance(stance) then
			return false
		end
		player:getPosition():sendMagicEffect(CONST_ME_POFF)
		return true
	end
	return Stances.selectPrimary(player, stance)
end

function Stances.selectElemental(player, stance, showEffect)
	return select(player, stance, elemental, "getElementalStance", "setElementalStance", showEffect)
end

function Stances.selectVirtue(player, virtue, showEffect)
	if player:getVocation():getBaseId() ~= VOCATION.BASE_ID.MONK
		or (virtue ~= VIRTUE_HARMONY and virtue ~= VIRTUE_JUSTICE and virtue ~= VIRTUE_SUSTAIN) then
		return false
	end
	local current = player:getVirtue()
	-- Virtues already have permanent, mutually exclusive native state and SQL persistence.
	if not player:setVirtue(virtue) then
		return false
	end
	if virtue == VIRTUE_HARMONY and player:getHarmony() == 0 then
		player:setHarmony(1)
	end
	if showEffect ~= false and current ~= virtue then
		player:getPosition():sendMagicEffect(CONST_ME_MAGIC_BLUE)
	end
	return true
end

function Stances.restore(player)
	local saved = player:kv():scoped("stance")
	local restoredPrimary = saved:get("primary")
	local restoredElemental = saved:get("elemental")
	if not Stances.selectPrimary(player, restoredPrimary, false) then
		clearConditions(player, primary)
		if player:getStance() ~= STANCE_NONE then
			player:setStance(STANCE_NONE)
		end
		saved:set("primary", STANCE_NONE)
	end
	if not Stances.selectElemental(player, restoredElemental, false) then
		clearConditions(player, elemental)
		if player:getElementalStance() ~= STANCE_NONE then
			player:setElementalStance(STANCE_NONE)
		end
		saved:set("elemental", STANCE_NONE)
	end
	local virtue = player:getVirtue()
	if not Stances.selectVirtue(player, virtue, false) and virtue ~= VIRTUE_NONE then
		player:setVirtue(VIRTUE_NONE)
	end
end
