-- Run from the repository root with LuaJIT. Exercises the real spell scripts
-- with lightweight combat captures; no running server is required.
local constants = 1000
setmetatable(_G, { __index = function(t, key)
	if key:match('^COMBAT_') or key:match('^CONDITION_') or key:match('^CONST_') or key:match('^STANCE_') or key:match('^AREA') or key:match('^CALLBACK_') or key:match('^SOUND_') or key:match('^WHEEL_') then
		constants = constants + 1
		rawset(t, key, constants)
		return constants
	end
end })
local spell, hits, events
local noop = function() end
function Spell()
	spell = setmetatable({}, { __index = function() return noop end })
	return spell
end
function Condition(kind)
	return { kind = kind, setParameter = noop, addDamage = noop }
end
Combat = setmetatable({}, { __call = function()
	return setmetatable({
		params = {}, setArea = noop, setCallback = noop,
		setParameter = function(self, key, value) self.params[key] = value end,
		addCondition = function(self, condition) self.condition = condition end,
		execute = function(self)
			hits[#hits + 1] = { type = self.params[COMBAT_PARAM_TYPE], effect = self.params[COMBAT_PARAM_EFFECT], condition = self.condition and self.condition.kind }
			return true
		end,
	}, { __index = Combat })
end })
dofile("data/libs/functions/combat.lua")
function createCombatArea(...) return { ... } end
function addEvent(fn, _, ...) events[#events + 1] = { fn, ... } end
function Tile() return true end
local player = { conversion = STANCE_NONE }
function player:getPlayer() return self end
function player:isPlayer() return true end
function player:getId() return 1 end
function player:getElementalStance() error('Attack spell used active stance instead of prepared conversion') end
function player:getSpellElementalStance() return self.conversion end
function player:getWheelSpellAdditionalArea() return true end
function player:instantSkillWOD() return true end
function player:upgradeSpellsWOD() return WHEEL_GRADE_NONE end
function player:revelationStageWOD() return 3 end
function player:getPosition() return { sendMagicEffect = noop } end
function Player() return player end
local var = { getPosition = function() return {} end }
local groups = {
	[COMBAT_FIREDAMAGE] = { 'fire_wave', 'great_fire_wave', 'flame_strike', 'strong_flame_strike', 'ultimate_flame_strike', 'hells_core', 'scorch', 'ignite', "apprentice's_strike" },
	[COMBAT_ENERGYDAMAGE] = { 'energy_wave', 'energy_beam', 'great_energy_beam', 'strong_energy_strike', 'ultimate_energy_strike', 'rage_of_the_skies', 'buzz', 'electrify', 'energy_strike', 'lightning' },
	[COMBAT_DEATHDAMAGE] = { 'death_strike', 'great_death_beam', 'death_echo', 'curse' },
	[COMBAT_ICEDAMAGE] = { 'ice_strike' },
	[COMBAT_EARTHDAMAGE] = { 'terra_strike' },
}
local stances = { [STANCE_MASTER_OF_FLAMES] = COMBAT_FIREDAMAGE, [STANCE_MASTER_OF_THUNDER] = COMBAT_ENERGYDAMAGE, [STANCE_MASTER_OF_DECAY] = COMBAT_DEATHDAMAGE }
local conditionTypes = { [COMBAT_FIREDAMAGE] = CONDITION_FIRE, [COMBAT_ENERGYDAMAGE] = CONDITION_ENERGY, [COMBAT_DEATHDAMAGE] = CONDITION_CURSED }
local checks = 0
for nativeType, names in pairs(groups) do
	for _, name in ipairs(names) do
		dofile('data/scripts/spells/attack/' .. name .. '.lua')
		local function cast(stance, expected)
			player.conversion, hits, events = stance, {}, {}
			assert(spell.onCastSpell(player, var))
			-- A delayed echo must keep its cast-time element even if the next cast changes state.
			player.conversion = STANCE_NONE
			for _, event in ipairs(events) do event[1](unpack(event, 2)) end
			assert(#hits > 0, name .. ': missing hit')
			for _, hit in ipairs(hits) do
				assert(hit.type == expected, name .. ': incorrect damage type')
				if hit.condition then assert(hit.condition == conditionTypes[expected], name .. ': incorrect DoT type') end
			end
			checks = checks + 1
			return hits[1].effect
		end
		local nativeEffect = cast(STANCE_NONE, nativeType)
		for stance, expected in pairs(stances) do
			cast(stance, expected)
			assert(cast(STANCE_NONE, nativeType) == nativeEffect, name .. ': conversion leaked into next cast')
		end
	end
end
print('Elemental spell scripts: ' .. checks .. ' cast scenarios passed')
