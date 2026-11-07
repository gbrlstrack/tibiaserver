-- Run from the repository root with LuaJIT; no game or database connection.
local function read(path)
	local file = assert(io.open(path, "r"))
	local source = file:read("*a")
	file:close()
	return source
end
local registered = {}
for name in read("src/lua/functions/core/game/lua_enums.cpp"):gmatch("registerEnum%(L,%s*([%w_]+)%)") do
	registered[name] = true
end
local conditionParameters = {}
local parameterEnum = assert(read("src/creatures/creatures_definitions.hpp"):match("enum ConditionParam_t%s*{(.-)};"))
for line in parameterEnum:gmatch("[^\n]+") do
	local name, value = line:match("^%s*(CONDITION_PARAM_[%w_]+)%s*=%s*(%d+)")
	if name then conditionParameters[name] = tonumber(value) end
end
local attributeSubIds = {}
local subIds = assert(read("src/utils/utils_definitions.hpp"):match("enum class AttrSubId_t%s*{(.-)};"))
for name in subIds:gmatch("([%w_]+)%s*,") do attributeSubIds["AttrSubId_" .. name] = true end
if arg[1] == "--legacy-enums" then
	registered.CONDITION_PARAM_BUFF_HEALINGRECEIVED = nil
end
local nextConstant = 1000
setmetatable(_G, { __index = function(t, name)
	-- Native condition parameters and stance/virtue names must actually be exported.
	if name:match('^CONDITION_PARAM_') then
		if not registered[name] then return nil end
		assert(conditionParameters[name], 'Unknown native condition parameter: ' .. name)
		rawset(t, name, conditionParameters[name])
		return conditionParameters[name]
	end
	if (name:match('^STANCE_') or name:match('^VIRTUE_')) and not registered[name] then return nil end
	if name:match('^AttrSubId_') and not attributeSubIds[name] then return nil end
	if name:match('^STANCE_') or name:match('^VIRTUE_') or name:match('^CONDITION') or name:match('^AttrSubId_') or name:match('^CONST_') or name:match('^SOUND_') then
		nextConstant = nextConstant + 1
		rawset(t, name, nextConstant)
		return nextConstant
	end
end })
Vocation = {}
dofile('data/libs/functions/vocation.lua')
function Condition(kind)
	return { kind = kind, parameters = {}, setParameter = function(self, key, value) assert(type(key) == "number", "Missing native condition parameter"); self.parameters[key] = value end }
end
dofile('data/libs/systems/stances.lua')

local function newPlayer(vocation, saved)
	local p = { vocation = vocation, primary = STANCE_NONE, elemental = STANCE_NONE, virtue = VIRTUE_NONE,
		conditions = {}, saved = saved or {}, effects = {}, harmony = 0, setters = 0, conversions = 0, adds = 0 }
	function p:getPlayer() return self end
	function p:getVocation() return { getBaseId = function() return self.vocation end } end
	function p:getStance() return self.primary end
	function p:getElementalStance() return self.elemental end
	function p:setStance(value)
		self.setters = self.setters + 1
		self.primary = self.primary == value and STANCE_NONE or value
		self.saved.primary, self.saved.elemental = self.primary, self.elemental
		return true
	end
	function p:setElementalStance(value)
		self.setters = self.setters + 1
		self.conversions = 0
		self.elemental = self.elemental == value and STANCE_NONE or value
		self.saved.primary, self.saved.elemental = self.primary, self.elemental
		return true
	end
	function p:getVirtue() return self.virtue end
	function p:setVirtue(value)
		self.virtue = value
		return value ~= VIRTUE_NONE
	end
	function p:getHarmony() return self.harmony end
	function p:setHarmony(value) self.harmony = value end
	function p:getPosition() return { sendMagicEffect = function(_, effect) self.effects[#self.effects + 1] = effect end } end
	function p:getCondition(_, _, subId) return self.conditions[subId] end
	function p:removeCondition(_, _, subId) self.conditions[subId] = nil end
	function p:addCondition(condition)
		self.adds = self.adds + 1
		if self.failNextAdd then self.failNextAdd = false; return false end
		self.conditions[condition.parameters[CONDITION_PARAM_SUBID]] = condition
		return true
	end
	function p:kv()
		return { scoped = function()
			return { get = function(_, key) return self.saved[key] end, set = function(_, key, value) self.saved[key] = value end }
		end }
	end
	return p
end
local function countConditions(p)
	local count = 0
	for _ in pairs(p.conditions) do count = count + 1 end
	return count
end
local cases = {
	{ 'protector', VOCATION.BASE_ID.KNIGHT, STANCE_PROTECTOR, AttrSubId_BloodRageProtector, CONDITION_PARAM_SKILL_SHIELDPERCENT, 130 },
	{ 'blood_rage', VOCATION.BASE_ID.KNIGHT, STANCE_BLOOD_RAGE, AttrSubId_BloodRageProtector, CONDITION_PARAM_DISABLE_DEFENSE, true },
	{ 'sharpshooter', VOCATION.BASE_ID.PALADIN, STANCE_SHARPSHOOTER, AttrSubId_Sharpshooter, CONDITION_PARAM_SKILL_DISTANCEPERCENT, 140 },
	{ 'divine_defiance', VOCATION.BASE_ID.PALADIN, STANCE_DIVINE_DEFIANCE, AttrSubId_DivineDefiance },
	{ 'shared_conservation', VOCATION.BASE_ID.DRUID, STANCE_SHARED_CONSERVATION, AttrSubId_DruidSharedConservation, conditionParameters.CONDITION_PARAM_BUFF_HEALINGRECEIVED, 110 },
	{ 'elemental_synthesis', VOCATION.BASE_ID.DRUID, STANCE_ELEMENTAL_SYNTHESIS, AttrSubId_DruidElementalSynthesis },
	{ 'aura_of_sapped_strength', VOCATION.BASE_ID.SORCERER, STANCE_SAP_STRENGTH },
	{ 'aura_of_exposed_weakness', VOCATION.BASE_ID.SORCERER, STANCE_EXPOSE_WEAKNESS },
}
local checks = 0
for _, from in ipairs(cases) do
	for _, to in ipairs(cases) do
		if from[2] == to[2] then
			local p = newPlayer(from[2])
			assert(Stances.selectPrimary(p, from[3]))
			assert(Stances.selectPrimary(p, to[3]))
			assert(p.primary == to[3])
			assert(countConditions(p) == (to[4] and 1 or 0), to[1] .. ': previous buff survived')
			if to[4] then
				local params = p.conditions[to[4]].parameters
				assert(params[CONDITION_PARAM_TICKS] == -1 and params[CONDITION_PARAM_BUFF_SPELL])
				if to[5] then assert(params[to[5]] == to[6], to[1] .. ': bonus changed') end
			end
			local setters, adds = p.setters, p.adds
			assert(Stances.selectPrimary(p, to[3]))
			assert(p.primary == to[3] and p.setters == setters and p.adds == adds, 'Re-selection changed stance')
			local restored = newPlayer(to[2], { primary = p.saved.primary, elemental = p.saved.elemental })
			Stances.restore(restored)
			assert(restored.primary == to[3] and countConditions(restored) == countConditions(p), 'Login lost buff')
			assert(#restored.effects == 0, 'Login replayed cast effects')
			checks = checks + 1
		end
	end
end
-- Missing condition is repaired without toggling the selected stance.
local p = newPlayer(VOCATION.BASE_ID.KNIGHT)
assert(Stances.selectPrimary(p, STANCE_BLOOD_RAGE))
p.conditions = {}
assert(Stances.selectPrimary(p, STANCE_BLOOD_RAGE))
assert(p.primary == STANCE_BLOOD_RAGE and countConditions(p) == 1)
-- Failed application preserves the old choice and condition.
p.failNextAdd = true
assert(not Stances.selectPrimary(p, STANCE_PROTECTOR))
assert(p.primary == STANCE_BLOOD_RAGE)
assert(p.conditions[AttrSubId_BloodRageProtector].parameters[CONDITION_PARAM_DISABLE_DEFENSE])
-- Stale sibling conditions are removed even when re-selecting the current stance.
p = newPlayer(VOCATION.BASE_ID.PALADIN)
assert(Stances.selectPrimary(p, STANCE_SHARPSHOOTER))
p.conditions[AttrSubId_DivineDefiance] = Condition(CONDITION_ATTRIBUTES)
assert(Stances.selectPrimary(p, STANCE_SHARPSHOOTER))
assert(countConditions(p) == 1)
-- Other buffs are outside the managed stance group.
p.conditions[999999] = Condition(CONDITION_ATTRIBUTES)
assert(Stances.selectPrimary(p, STANCE_DIVINE_DEFIANCE))
assert(p.conditions[999999] and countConditions(p) == 2)
assert(not Stances.selectPrimary(p, STANCE_PROTECTOR))
assert(p.primary == STANCE_DIVINE_DEFIANCE and countConditions(p) == 2)

local elements = { STANCE_MASTER_OF_FLAMES, STANCE_MASTER_OF_THUNDER, STANCE_MASTER_OF_DECAY }
for _, from in ipairs(elements) do
	for _, to in ipairs(elements) do
		p = newPlayer(VOCATION.BASE_ID.SORCERER)
		assert(Stances.selectPrimary(p, STANCE_SAP_STRENGTH))
		assert(Stances.selectElemental(p, from))
		assert(Stances.selectElemental(p, to))
		assert(p.elemental == to and p.primary == STANCE_SAP_STRENGTH and countConditions(p) == 1)
		p.conversions = 1
		local setters = p.setters
		assert(Stances.selectElemental(p, to))
		assert(p.conversions == 1 and p.setters == setters, 'Re-selection cleared prepared conversion')
		local restored = newPlayer(VOCATION.BASE_ID.SORCERER, { primary = p.saved.primary, elemental = p.saved.elemental })
		Stances.restore(restored)
		assert(restored.primary == p.primary and restored.elemental == to, 'Login lost one of the independent groups')
		assert(countConditions(restored) == 1)
		checks = checks + 1
	end
end
local virtues = { VIRTUE_HARMONY, VIRTUE_JUSTICE, VIRTUE_SUSTAIN }
for _, from in ipairs(virtues) do
	for _, to in ipairs(virtues) do
		p = newPlayer(VOCATION.BASE_ID.MONK)
		assert(Stances.selectVirtue(p, from))
		assert(Stances.selectVirtue(p, to))
		assert(Stances.selectVirtue(p, to) and p.virtue == to)
		if to == VIRTUE_HARMONY then assert(p.harmony >= 1) end
		Stances.restore(p)
		assert(p.virtue == to)
		checks = checks + 1
	end
end
-- Invalid/foreign saved choices must not restore buffs to another vocation.
p = newPlayer(VOCATION.BASE_ID.DRUID, { primary = STANCE_SHARPSHOOTER, elemental = STANCE_MASTER_OF_FLAMES })
p.virtue = VIRTUE_JUSTICE
Stances.restore(p)
assert(p.primary == STANCE_NONE and p.elemental == STANCE_NONE and p.virtue == VIRTUE_NONE)
assert(countConditions(p) == 0 and p.saved.primary == STANCE_NONE and p.saved.elemental == STANCE_NONE)
-- Crippling auras toggle independently of the elemental group and persist off.
for _, aura in ipairs({ STANCE_SAP_STRENGTH, STANCE_EXPOSE_WEAKNESS }) do
	p = newPlayer(VOCATION.BASE_ID.SORCERER)
	assert(Stances.selectElemental(p, STANCE_MASTER_OF_FLAMES))
	assert(Stances.toggleCrippling(p, aura) and p.primary == aura)
	local other = aura == STANCE_SAP_STRENGTH and STANCE_EXPOSE_WEAKNESS or STANCE_SAP_STRENGTH
	assert(Stances.toggleCrippling(p, other) and p.primary == other)
	assert(p.elemental == STANCE_MASTER_OF_FLAMES)
	assert(Stances.toggleCrippling(p, other) and p.primary == STANCE_NONE)
	assert(p.saved.primary == STANCE_NONE and p.saved.elemental == STANCE_MASTER_OF_FLAMES)
	local restored = newPlayer(VOCATION.BASE_ID.SORCERER, p.saved)
	Stances.restore(restored)
	assert(restored.primary == STANCE_NONE and restored.elemental == STANCE_MASTER_OF_FLAMES)
	assert(Stances.toggleCrippling(p, aura) and p.primary == aura)
	checks = checks + 1
end
p = newPlayer(VOCATION.BASE_ID.KNIGHT)
assert(not Stances.toggleCrippling(p, STANCE_SAP_STRENGTH) and p.primary == STANCE_NONE)
assert(not Stances.toggleCrippling(p, STANCE_PROTECTOR) and p.primary == STANCE_NONE)
-- Each elemental posture must coexist with either aura in both switch directions.
for _, element in ipairs(elements) do
	for _, aura in ipairs({ STANCE_SAP_STRENGTH, STANCE_EXPOSE_WEAKNESS }) do
		p = newPlayer(VOCATION.BASE_ID.SORCERER)
		assert(Stances.toggleCrippling(p, aura))
		assert(Stances.selectElemental(p, element))
		assert(p.primary == aura and p.elemental == element)
		local other = aura == STANCE_SAP_STRENGTH and STANCE_EXPOSE_WEAKNESS or STANCE_SAP_STRENGTH
		assert(Stances.toggleCrippling(p, other))
		assert(p.primary == other and p.elemental == element)
		for _, nextElement in ipairs(elements) do
			assert(Stances.selectElemental(p, nextElement))
			assert(p.primary == other and p.elemental == nextElement, 'Elemental switch disabled aura')
		end
		assert(Stances.selectElemental(p, element))
		local restored = newPlayer(VOCATION.BASE_ID.SORCERER, p.saved)
		Stances.restore(restored)
		assert(restored.primary == other and restored.elemental == element)
		assert(Stances.toggleCrippling(p, other))
		assert(p.primary == STANCE_NONE and p.elemental == element)
		checks = checks + 1
	end
end
-- Check all real spell callbacks delegate to the selection lifecycle.
local registered
function Spell()
	registered = setmetatable({}, { __index = function() return function() end end })
	function registered:words(value) self.incantation = value end
	return registered
end
for _, case in ipairs(cases) do
	dofile('data/scripts/spells/support/' .. case[1] .. '.lua')
	p = newPlayer(case[2])
	assert(registered.onCastSpell(p, {}))
	assert(p.primary == case[3])
	assert(registered.onCastSpell(p, {}))
	if case[2] == VOCATION.BASE_ID.SORCERER then
		assert(p.primary == STANCE_NONE, 'Recasting aura must disable it')
		assert(registered.incantation == (case[3] == STANCE_SAP_STRENGTH and 'exori kor tempo' or 'exori moe tempo'))
	else
		assert(p.primary == case[3])
	end
end
for i, name in ipairs({ 'master_of_flames', 'master_of_thunder', 'master_of_decay' }) do
	dofile('data/scripts/spells/support/' .. name .. '.lua')
	p = newPlayer(VOCATION.BASE_ID.SORCERER)
	assert(registered.onCastSpell(p, {}))
	assert(registered.onCastSpell(p, {}) and p.elemental == elements[i])
end
for i, name in ipairs({ 'virtue_of_harmony', 'virtue_of_justice', 'virtue_of_sustain' }) do
	dofile('data/scripts/spells/support/' .. name .. '.lua')
	p = newPlayer(VOCATION.BASE_ID.MONK)
	assert(registered.onCastSpell(p, {}))
	assert(registered.onCastSpell(p, {}) and p.virtue == virtues[i])
end
print('Stances: ' .. checks .. ' transition/login scenarios and 14 real spell callbacks passed')
