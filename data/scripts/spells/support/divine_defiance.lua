local spell = Spell("instant")

function spell.onCastSpell(creature, variant)
	local player = creature:getPlayer()
	return player and Stances.selectPrimary(player, STANCE_DIVINE_DEFIANCE) or false
end

spell:name("Divine Defiance")
spell:words("utori hur")
spell:group("support", "stance")
spell:vocation("paladin;true", "royal paladin;true")
spell:id(314)
spell:cooldown(2 * 1000)
spell:groupCooldown(2 * 1000, 2 * 1000)
spell:level(100)
spell:mana(200)
spell:needLearn(false)
spell:isSelfTarget(true)
spell:isAggressive(false)
spell:isPremium(false)

spell:register()
