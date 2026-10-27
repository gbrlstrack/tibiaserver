function Combat:getPositions(creature, variant)
	local positions = {}
	function onTargetTile(creature, position)
		positions[#positions + 1] = position
	end

	self:setCallback(CALLBACK_PARAM_TARGETTILE, "onTargetTile")
	self:execute(creature, variant)
	return positions
end

function Combat:getTargets(creature, variant)
	local targets = {}
	function onTargetCreature(creature, target)
		targets[#targets + 1] = target
	end

	self:setCallback(CALLBACK_PARAM_TARGETCREATURE, "onTargetCreature")
	self:execute(creature, variant)
	return targets
end

-- Reset shared combat objects on every cast so a prepared conversion cannot leak
-- into another spell or another player's cast.
function Combat:setSpellElement(creature, nativeType, nativeEffect, nativeMissile, nativeChainEffect)
	local combatType, effect, missile = nativeType, nativeEffect, nativeMissile
	local player = creature:getPlayer()
	local stance = player and player:getSpellElementalStance() or STANCE_NONE
	if stance == STANCE_MASTER_OF_FLAMES then
		combatType, effect, missile = COMBAT_FIREDAMAGE, CONST_ME_HITBYFIRE, CONST_ANI_FIRE
	elseif stance == STANCE_MASTER_OF_THUNDER then
		combatType, effect, missile = COMBAT_ENERGYDAMAGE, CONST_ME_ENERGYHIT, CONST_ANI_ENERGY
	elseif stance == STANCE_MASTER_OF_DECAY then
		combatType, effect, missile = COMBAT_DEATHDAMAGE, CONST_ME_SMALLCLOUDS, CONST_ANI_DEATH
	end
	self:setParameter(COMBAT_PARAM_TYPE, combatType)
	self:setParameter(COMBAT_PARAM_EFFECT, effect)
	self:setParameter(COMBAT_PARAM_DISTANCEEFFECT, missile)
	if nativeChainEffect then
		self:setParameter(COMBAT_PARAM_CHAIN_EFFECT, stance == STANCE_NONE and nativeChainEffect or effect)
	end
end
