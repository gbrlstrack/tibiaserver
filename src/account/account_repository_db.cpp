////////////////////////////////////////////////////////////////////////
// Crystal Server - an opensource roleplaying game
////////////////////////////////////////////////////////////////////////
// This program is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// This program is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with this program.  If not, see <http://www.gnu.org/licenses/>.
////////////////////////////////////////////////////////////////////////

#include "account/account_repository_db.hpp"

#include "database/database.hpp"
#include "utils/definitions.hpp"
#include "utils/tools.hpp"
#include <algorithm>
#include "enums/account_type.hpp"
#include "enums/account_coins.hpp"
#include "enums/account_errors.hpp"
#include "account/account_info.hpp"
#include "game/game.hpp"
#include "game/worlds/gameworlds.hpp"

AccountRepositoryDB::AccountRepositoryDB() :
	coinTypeToColumn({ { enumToValue(CoinType::Normal), "coins" }, { enumToValue(CoinType::Tournament), "tournament_coins" }, { enumToValue(CoinType::Transferable), "coins_transferable" } }) { }

bool AccountRepositoryDB::loadByID(const uint32_t &id, AccountInfo &acc) {
	auto query = fmt::format("SELECT `id`, `type`, `premdays`, `lastday`, `creation`, `premdays_purchased`, 0 AS `expires` FROM `accounts` WHERE `id` = {}", id);
	return load(query, acc);
};

bool AccountRepositoryDB::loadByEmailOrName(bool oldProtocol, const std::string &emailOrName, AccountInfo &acc) {
	auto identifier = oldProtocol ? "name" : "email";
	auto query = fmt::format("SELECT `id`, `type`, `premdays`, `lastday`, `creation`, `premdays_purchased`, 0 AS `expires` FROM `accounts` WHERE `{}` = {}", identifier, g_database().escapeString(emailOrName));
	return load(query, acc);
};

bool AccountRepositoryDB::loadBySession(const std::string &sessionKey, AccountInfo &acc) {
	auto query = fmt::format(
		"SELECT `accounts`.`id`, `type`, `premdays`, `lastday`, `creation`, `premdays_purchased`, `account_sessions`.`expires` "
		"FROM `accounts` "
		"INNER JOIN `account_sessions` ON `account_sessions`.`account_id` = `accounts`.`id` "
		"WHERE `account_sessions`.`id` = {}",
		g_database().escapeString(transformToSHA1(sessionKey))
	);
	return load(query, acc);
};

bool AccountRepositoryDB::save(const AccountInfo &accInfo) {
	bool successful = g_database().executeQuery(
		fmt::format(
			"UPDATE `accounts` SET `type` = {}, `house_bid_id` = {} WHERE `id` = {}",
			accInfo.accountType,
			accInfo.houseBidId,
			accInfo.id
		)
	);

	if (!successful) {
		g_logger().error("Failed to save account:[{}]", accInfo.id);
	}

	return successful;
};

bool AccountRepositoryDB::getCharacterByAccountIdAndName(const uint32_t &id, const std::string &name) {
	auto result = g_database().storeQuery(fmt::format("SELECT `id` FROM `players` WHERE `account_id` = {} AND `name` = {}", id, g_database().escapeString(name)));
	if (!result) {
		g_logger().error("Failed to get character: [{}] from account: [{}]!", name, id);
		return false;
	}

	return result->countResults() == 1;
}

bool AccountRepositoryDB::getPassword(const uint32_t &id, std::string &password) {
	auto result = g_database().storeQuery(fmt::format("SELECT `password` FROM `accounts` WHERE `id` = {}", id));
	if (!result) {
		g_logger().error("Failed to get account:[{}] password!", id);
		return false;
	}

	password = result->getString("password");
	return true;
};

bool AccountRepositoryDB::getCoins(const uint32_t &id, const uint8_t &type, uint32_t &coins) {
	if (coinTypeToColumn.find(type) == coinTypeToColumn.end()) {
		g_logger().error("[{}]: invalid coin type:[{}]", __FUNCTION__, type);
		return false;
	}

	auto result = g_database().storeQuery(fmt::format(
		"SELECT `{}` FROM `accounts` WHERE `id` = {}",
		coinTypeToColumn.at(type),
		id
	));

	if (!result) {
		return false;
	}

	coins = result->getNumber<uint32_t>(coinTypeToColumn.at(type));

	return true;
};

bool AccountRepositoryDB::setCoins(const uint32_t &id, const uint8_t &type, const uint32_t &amount) {
	if (coinTypeToColumn.find(type) == coinTypeToColumn.end()) {
		g_logger().error("[{}]: invalid coin type:[{}]", __FUNCTION__, type);
		return false;
	}

	bool successful = g_database().executeQuery(fmt::format(
		"UPDATE `accounts` SET `{}` = {} WHERE `id` = {}",
		coinTypeToColumn.at(type),
		amount,
		id
	));

	if (!successful) {
		g_logger().error("Error setting account[{}] coins to [{}]", id, amount);
	}

	return successful;
};

uint8_t AccountRepositoryDB::adjustCoins(uint32_t id, uint8_t type, int64_t delta, const std::string &detail) {
	const auto column = coinTypeToColumn.find(type);
	if (column == coinTypeToColumn.end()) {
		return enumToValue(AccountErrors_t::Storage);
	}
	uint8_t result = enumToValue(AccountErrors_t::Storage);
	const bool success = DBTransaction::executeWithinTransactionRollbackOnFailure([&]() {
		auto row = g_database().storeQuery(fmt::format("SELECT `{}` FROM `accounts` WHERE `id` = {} FOR UPDATE", column->second, id));
		if (!row) {
			return false;
		}
		const int64_t balance = row->getNumber<uint32_t>(column->second);
		if (delta < -balance) {
			result = enumToValue(AccountErrors_t::RemoveCoins);
			return false;
		}
		if (delta > static_cast<int64_t>(std::numeric_limits<uint32_t>::max()) - balance) {
			return false;
		}
		if (!g_database().executeQuery(fmt::format("UPDATE `accounts` SET `{}` = {} WHERE `id` = {}", column->second, balance + delta, id))) {
			return false;
		}
		return detail.empty() || delta == 0 || registerCoinsTransaction(id,
			enumToValue(delta > 0 ? CoinTransactionType::Add : CoinTransactionType::Remove),
			static_cast<uint32_t>(delta > 0 ? delta : -delta), type, detail);
	});
	return success ? enumToValue(AccountErrors_t::Ok) : result;
}

uint8_t AccountRepositoryDB::transferCoins(uint32_t from, uint32_t to, uint32_t amount, const std::string &sender, const std::string &receiver) {
	if (from == to || amount == 0) {
		return enumToValue(AccountErrors_t::RemoveCoins);
	}
	uint8_t result = enumToValue(AccountErrors_t::Storage);
	const bool success = DBTransaction::executeWithinTransactionRollbackOnFailure([&]() {
		auto rows = g_database().storeQuery(fmt::format(
			"SELECT `id`, `coins_transferable` FROM `accounts` WHERE `id` IN ({}, {}) ORDER BY `id` FOR UPDATE", from, to));
		if (!rows || rows->countResults() != 2) {
			return false;
		}
		uint32_t senderBalance = 0;
		uint32_t receiverBalance = 0;
		do {
			if (rows->getNumber<uint32_t>("id") == from) {
				senderBalance = rows->getNumber<uint32_t>("coins_transferable");
			} else {
				receiverBalance = rows->getNumber<uint32_t>("coins_transferable");
			}
		} while (rows->next());
		if (senderBalance < amount) {
			result = enumToValue(AccountErrors_t::RemoveCoins);
			return false;
		}
		if (amount > std::numeric_limits<uint32_t>::max() - receiverBalance) {
			return false;
		}
		if (!g_database().executeQuery(fmt::format(
			"UPDATE `accounts` SET `coins_transferable` = CASE `id` WHEN {} THEN {} WHEN {} THEN {} END WHERE `id` IN ({}, {})",
			from, senderBalance - amount, to, receiverBalance + amount, from, to))) {
			return false;
		}
		const auto type = enumToValue(CoinType::Transferable);
		const auto sent = "You transferred this amount to " + receiver;
		const auto received = sender + " transferred you this amount.";
		if (!registerCoinsTransaction(from, enumToValue(CoinTransactionType::Remove), amount, type, sent)
			|| !registerCoinsTransaction(to, enumToValue(CoinTransactionType::Add), amount, type, received)) {
			return false;
		}
		// Store history uses its own coin enum: 1 means transferable.
		return g_database().executeQuery(fmt::format(
			"INSERT INTO `store_history` (`account_id`, `mode`, `description`, `coin_type`, `coin_amount`, `time`) VALUES ({}, 0, {}, 1, {}, {}), ({}, 0, {}, 1, {}, {})",
			from, g_database().escapeString(sent), -static_cast<int64_t>(amount), getTimeNow(),
			to, g_database().escapeString(received), amount, getTimeNow()));
	});
	return success ? enumToValue(AccountErrors_t::Ok) : result;
}

bool AccountRepositoryDB::refreshPremium(AccountInfo &acc) {
	auto row = g_database().storeQuery(fmt::format("SELECT `premdays`, `lastday`, `premdays_purchased` FROM `accounts` WHERE `id` = {}", acc.id));
	if (!row) {
		return false;
	}
	acc.premiumLastDay = row->getNumber<time_t>("lastday");
	acc.premiumRemainingDays = row->getNumber<uint32_t>("premdays") == 0xFFFF ? 0xFFFF :
		(acc.premiumLastDay > getTimeNow() ? (acc.premiumLastDay - getTimeNow()) / 86400 : 0);
	acc.premiumDaysPurchased = row->getNumber<uint32_t>("premdays_purchased");
	return true;
}

bool AccountRepositoryDB::changePremium(AccountInfo &acc, int32_t days, bool replace, uint32_t price, uint8_t primaryType, uint8_t secondaryType, const std::string &detail) {
	AccountInfo updated = acc;
	const bool success = DBTransaction::executeWithinTransactionRollbackOnFailure([&]() {
		auto row = g_database().storeQuery(fmt::format("SELECT `premdays`, `lastday`, `premdays_purchased`, `coins`, `coins_transferable`, `tournament_coins` FROM `accounts` WHERE `id` = {} FOR UPDATE", acc.id));
		if (!row) {
			return false;
		}
		if (row->getNumber<uint32_t>("premdays") == 0xFFFF) {
			// A finite mutation must never convert unlimited VIP into a finite expiry.
			return false;
		}
		const int64_t now = getTimeNow();
		const int64_t previous = row->getNumber<uint32_t>("lastday");
		int64_t expiry = (replace ? now : std::max(previous, now)) + static_cast<int64_t>(days) * 86400;
		if (expiry > std::numeric_limits<uint32_t>::max()) {
			return false;
		}
		expiry = expiry > now ? expiry : 0;
		const int64_t purchased = row->getNumber<uint32_t>("premdays_purchased") + static_cast<int64_t>(std::max(days, 0));
		if (purchased > std::numeric_limits<int32_t>::max()) {
			return false;
		}
		if (price > 0) {
			const auto primary = coinTypeToColumn.find(primaryType);
			const auto secondary = coinTypeToColumn.find(secondaryType);
			if (primary == coinTypeToColumn.end() || secondary == coinTypeToColumn.end()) {
				return false;
			}
			const uint32_t first = row->getNumber<uint32_t>(primary->second);
			const uint32_t second = primaryType == secondaryType ? 0 : row->getNumber<uint32_t>(secondary->second);
			if (static_cast<uint64_t>(first) + second < price) {
				return false;
			}
			const uint32_t takeFirst = std::min(first, price);
			const uint32_t takeSecond = price - takeFirst;
			if (!g_database().executeQuery(fmt::format("UPDATE `accounts` SET `{}` = {} WHERE `id` = {}", primary->second, first - takeFirst, acc.id))) {
				return false;
			}
			if (takeSecond > 0 && !g_database().executeQuery(fmt::format("UPDATE `accounts` SET `{}` = {} WHERE `id` = {}", secondary->second, second - takeSecond, acc.id))) {
				return false;
			}
			if ((takeFirst > 0 && !registerCoinsTransaction(acc.id, enumToValue(CoinTransactionType::Remove), takeFirst, primaryType, detail))
				|| (takeSecond > 0 && !registerCoinsTransaction(acc.id, enumToValue(CoinTransactionType::Remove), takeSecond, secondaryType, detail))) {
				return false;
			}
			if (!g_database().executeQuery(fmt::format(
				"INSERT INTO `store_history` (`account_id`, `mode`, `description`, `coin_type`, `coin_amount`, `time`) VALUES ({}, 0, {}, {}, {}, {})",
				acc.id, g_database().escapeString(detail), primaryType == enumToValue(CoinType::Transferable) ? 1 : 0, -static_cast<int64_t>(price), now))) {
				return false;
			}
		}
		updated.premiumLastDay = expiry;
		updated.premiumRemainingDays = expiry > now ? (expiry - now) / 86400 : 0;
		updated.premiumDaysPurchased = purchased;
		return g_database().executeQuery(fmt::format(
			"UPDATE `accounts` SET `lastday` = {}, `premdays` = {}, `premdays_purchased` = {} WHERE `id` = {}",
			expiry, updated.premiumRemainingDays, purchased, acc.id));
	});
	if (success) {
		acc.premiumLastDay = updated.premiumLastDay;
		acc.premiumRemainingDays = updated.premiumRemainingDays;
		acc.premiumDaysPurchased = updated.premiumDaysPurchased;
	}
	return success;
}

uint8_t AccountRepositoryDB::removeCoins(
	const uint32_t &id,
	const uint8_t &primaryType,
	const uint8_t &secondaryType,
	const uint32_t &amount,
	const std::string &detail,
	uint32_t &primaryCoinsRemoved,
	uint32_t &secondaryCoinsRemoved
) {
	if (primaryType == secondaryType) {
		g_logger().error("[{}]: primary and secondary coin types must be distinct. type:[{}]", __FUNCTION__, primaryType);
		return enumToValue(AccountErrors_t::Storage);
	}

	const auto primaryColumn = coinTypeToColumn.find(primaryType);
	const auto secondaryColumn = coinTypeToColumn.find(secondaryType);

	if (primaryColumn == coinTypeToColumn.end() || secondaryColumn == coinTypeToColumn.end()) {
		g_logger().error("[{}]: invalid coin types primary:[{}], secondary:[{}]", __FUNCTION__, primaryType, secondaryType);
		return enumToValue(AccountErrors_t::Storage);
	}

	uint8_t result = enumToValue(AccountErrors_t::Storage);
	const bool success = DBTransaction::executeWithinTransactionRollbackOnFailure([&]() {
		auto accountCoins = g_database().storeQuery(fmt::format(
			"SELECT `{}`, `{}` FROM `accounts` WHERE `id` = {} FOR UPDATE",
			primaryColumn->second,
			secondaryColumn->second,
			id
		));

		if (!accountCoins) {
			result = enumToValue(AccountErrors_t::Storage);
			return false;
		}

		const auto primaryCoins = accountCoins->getNumber<uint32_t>(primaryColumn->second);
		const auto secondaryCoins = accountCoins->getNumber<uint32_t>(secondaryColumn->second);

		if (static_cast<uint64_t>(primaryCoins) + static_cast<uint64_t>(secondaryCoins) < amount) {
			result = enumToValue(AccountErrors_t::RemoveCoins);
			return false;
		}

		primaryCoinsRemoved = std::min(primaryCoins, amount);
		secondaryCoinsRemoved = amount - primaryCoinsRemoved;

		const bool updated = g_database().executeQuery(fmt::format(
			"UPDATE `accounts` SET `{}` = {}, `{}` = {} WHERE `id` = {}",
			primaryColumn->second,
			primaryCoins - primaryCoinsRemoved,
			secondaryColumn->second,
			secondaryCoins - secondaryCoinsRemoved,
			id
		));

		if (!updated) {
			result = enumToValue(AccountErrors_t::Storage);
			return false;
		}

		if (!detail.empty() && primaryCoinsRemoved > 0) {
			if (!registerCoinsTransaction(id, enumToValue(CoinTransactionType::Remove), primaryCoinsRemoved, primaryType, detail)) {
				result = enumToValue(AccountErrors_t::Storage);
				return false;
			}
		}

		if (!detail.empty() && secondaryCoinsRemoved > 0) {
			if (!registerCoinsTransaction(id, enumToValue(CoinTransactionType::Remove), secondaryCoinsRemoved, secondaryType, detail)) {
				result = enumToValue(AccountErrors_t::Storage);
				return false;
			}
		}

		result = enumToValue(AccountErrors_t::Ok);
		return true;
	});

	if (!success) {
		primaryCoinsRemoved = 0;
		secondaryCoinsRemoved = 0;
		if (result == enumToValue(AccountErrors_t::Ok)) {
			return enumToValue(AccountErrors_t::Storage);
		}
	}

	return result;
};

bool AccountRepositoryDB::registerCoinsTransaction(
	const uint32_t &id,
	uint8_t type,
	uint32_t coins,
	const uint8_t &coinType,
	const std::string &description
) {
	bool successful = g_database().executeQuery(
		fmt::format(
			"INSERT INTO `coins_transactions` (`account_id`, `type`, `coin_type`, `amount`, `description`) VALUES ({}, {}, {}, {}, {})",
			id,
			type,
			coinType,
			coins,
			g_database().escapeString(description)
		)
	);

	if (!successful) {
		g_logger().error(
			"Error registering coin transaction! account_id:[{}], type:[{}], coin_type:[{}], coins:[{}], description:[{}]",
			id,
			type,
			coinType,
			coins,
			g_database().escapeString(description)
		);
	}

	return successful;
};

bool AccountRepositoryDB::loadAccountPlayers(AccountInfo &acc) {
	auto result = g_database().storeQuery(
		fmt::format("SELECT `name`, `deletion`, `world_id` FROM `players` WHERE `account_id` = {} AND `world_id` = {} ORDER BY `name` ASC", acc.id, g_game().worlds().getCurrentWorld()->id)
	);

	if (!result) {
		g_logger().error("Failed to load account[{}] players!", acc.id);
		return false;
	}

	do {
		const auto deletion = result->getNumber<uint64_t>("deletion");
		if (deletion != 0) {
			continue;
		}

		Character character = { deletion, static_cast<uint8_t>(result->getNumber<uint16_t>("world_id")) };
		acc.players.try_emplace(result->getString("name"), character);
	} while (result->next());

	return true;
}

bool AccountRepositoryDB::load(const std::string &query, AccountInfo &acc) {
	auto result = g_database().storeQuery(query);

	if (result == nullptr) {
		return false;
	}

	acc.id = result->getNumber<uint32_t>("id");
	acc.accountType = result->getNumber<uint16_t>("type");
	acc.premiumLastDay = result->getNumber<time_t>("lastday");
	acc.sessionExpires = result->getNumber<time_t>("expires");
	acc.premiumDaysPurchased = result->getNumber<uint32_t>("premdays_purchased");
	acc.creationTime = result->getNumber<uint32_t>("creation");
	acc.premiumRemainingDays = result->getNumber<uint32_t>("premdays") == 0xFFFF ? 0xFFFF : (acc.premiumLastDay > getTimeNow() ? (acc.premiumLastDay - getTimeNow()) / 86400 : 0);

	setupLoyaltyInfo(acc);

	return loadAccountPlayers(acc);
}

void AccountRepositoryDB::setupLoyaltyInfo(AccountInfo &acc) {
	if (acc.premiumDaysPurchased >= acc.premiumRemainingDays && acc.creationTime != 0) {
		return;
	}

	if (acc.premiumRemainingDays != 0xFFFF && acc.premiumDaysPurchased < acc.premiumRemainingDays) {
		acc.premiumDaysPurchased = acc.premiumRemainingDays;
	}

	if (acc.creationTime == 0) {
		acc.creationTime = getTimeNow();
	}

	// Loyalty repair updates only these fields and preserves concurrent premium grants.
	g_database().executeQuery(fmt::format(
		"UPDATE `accounts` SET `premdays_purchased` = GREATEST(`premdays_purchased`, {}), `creation` = IF(`creation` = 0, {}, `creation`) WHERE `id` = {}",
		acc.premiumDaysPurchased, acc.creationTime, acc.id));
}
