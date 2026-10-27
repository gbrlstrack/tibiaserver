local spell = Spell("instant")

function spell.onCastSpell(creature, variant)
	local player = creature:getPlayer()
	return player and Stances.selectVirtue(player, VIRTUE_JUSTICE) or false
end

spell:group("support", "stance")
spell:id(275)
spell:name("Virtue of Justice")
spell:words("utito virtu")
spell:level(20)
spell:mana(210)
spell:isPremium(false)
spell:needLearn(false)
spell:groupCooldown(2 * 1000, 2 * 1000)
spell:cooldown(10 * 1000)
spell:vocation("monk;true", "exalted monk;true")
spell:isSelfTarget(true)
spell:isAggressive(false)
spell:register()
