local spell = Spell("instant")

function spell.onCastSpell(creature, variant)
	local player = creature:getPlayer()
	return player and Stances.selectPrimary(player, STANCE_ELEMENTAL_SYNTHESIS) or false
end

spell:name("Elemental Synthesis")
spell:words("utito dru")
spell:group("support", "stance")
spell:vocation("druid;true", "elder druid;true")
spell:id(319)
spell:cooldown(2 * 1000)
spell:groupCooldown(2 * 1000, 2 * 1000)
spell:level(100)
spell:mana(200)
spell:needLearn(false)
spell:isSelfTarget(true)
spell:isAggressive(false)
spell:isPremium(false)

spell:register()
