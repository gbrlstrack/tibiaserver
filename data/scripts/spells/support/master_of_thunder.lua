local spell = Spell("instant")

function spell.onCastSpell(creature, variant)
	local player = creature:getPlayer()
	return player and Stances.selectElemental(player, STANCE_MASTER_OF_THUNDER) or false
end

spell:name("Master of Thunder")
spell:words("uteta vis")
spell:group("support", "stance")
spell:vocation("sorcerer;true", "master sorcerer;true")
spell:id(305)
spell:cooldown(30 * 1000)
spell:groupCooldown(2 * 1000, 30 * 1000)
spell:level(20)
spell:mana(400)
spell:needLearn(false)
spell:isSelfTarget(true)
spell:isAggressive(false)
spell:isPremium(false)

spell:register()
