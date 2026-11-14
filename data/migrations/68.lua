function onUpdateDatabase()
	logger.info("Updating database to version 68 (persist Cyclopedia house bids)")
	if not db.query([[
		ALTER TABLE `houses`
			MODIFY COLUMN `highest_bid` BIGINT UNSIGNED NOT NULL DEFAULT 0,
			MODIFY COLUMN `internal_bid` BIGINT UNSIGNED NOT NULL DEFAULT 0,
			ADD COLUMN IF NOT EXISTS `bid_rent` INT UNSIGNED DEFAULT NULL
	]]) then
		error("Could not update the house auction columns")
	end
end
