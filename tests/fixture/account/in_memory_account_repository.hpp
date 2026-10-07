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
#pragma once

#include <algorithm>
#include <vector>
#include <string>
#include <utility>
#include <limits>

#include "test_injection.hpp"
#include "lib/di/container.hpp"

#include "enums/account_coins.hpp"
#include "enums/account_errors.hpp"
#include "account/account_info.hpp"
#include "account/account_repository.hpp"

namespace di = boost::di;

namespace tests {
	class InMemoryAccountRepository : public AccountRepository {
	public:
		static di::extension::injector<> &install(di::extension::injector<> &injector) {
			injector.install(di::bind<AccountRepository>.to<InMemoryAccountRepository>().in(di::singleton));
			return injector;
		}

		void addAccount(const std::string &descriptor, const AccountInfo &acc) {
			// `accounts`.`id` is the primary key in AccountRepositoryDB, which reads a
			// row back with WHERE `id` = ?, so at most one account can ever carry a
			// given id. Mirror that here: a write reusing an id replaces the entry
			// holding it, rather than leaving two for loadByID to pick between by
			// unspecified iteration order.
			for (auto it = accounts.begin(); it != accounts.end();) {
				if (it->first != descriptor && it->second.id == acc.id) {
					it = accounts.erase(it);
				} else {
					++it;
				}
			}

			accounts[descriptor] = acc;
		}

		bool loadByID(const uint32_t &id, AccountInfo &acc) final {
			for (const auto &account : accounts) {
				if (account.second.id == id) {
					acc = account.second;
					return true;
				}
			}

			return false;
		}

		bool loadByEmailOrName(bool oldProtocol, const std::string &email, AccountInfo &acc) final {
			auto account = accounts.find(email);

			if (account == accounts.end()) {
				return false;
			}

			acc = account->second;
			return true;
		}

		bool loadBySession(const std::string &sessionKey, AccountInfo &acc) final {
			auto account = accounts.find(sessionKey);

			if (account == accounts.end()) {
				return false;
			}

			acc = account->second;
			return true;
		}

		bool save(const AccountInfo &accInfo) final {
			if (failSave) {
				return false;
			}
			for (auto &[descriptor, stored] : accounts) {
				if (stored.id == accInfo.id) {
					stored.accountType = accInfo.accountType;
					stored.houseBidId = accInfo.houseBidId;
					return true;
				}
			}
			return false;
		}

		bool getPassword(const uint32_t &id, std::string &password) final {
			password = password_;
			return !failGetPassword;
		}

		bool getCoins(const uint32_t &id, const uint8_t &type, uint32_t &coins) final {
			auto accountCoins = coins_.find(id);

			if (accountCoins == coins_.end()) {
				return false;
			}

			auto coinsOfType = accountCoins->second.find(type);

			if (coinsOfType == accountCoins->second.end()) {
				return false;
			}

			coins = coinsOfType->second;
			return true;
		}

		bool setCoins(const uint32_t &id, const uint8_t &type, const uint32_t &amount) final {
			auto accountCoins = coins_.find(id);

			if (accountCoins == coins_.end()) {
				coins_[id] = phmap::flat_hash_map<uint8_t, uint32_t>();
			}

			coins_[id][type] = amount;
			return !failAddCoins;
		}

		uint8_t adjustCoins(uint32_t id, uint8_t type, int64_t delta, const std::string &detail) final {
			uint32_t before = 0;
			if (failAddCoins || !getCoins(id, type, before)) {
				return enumToValue(AccountErrors_t::Storage);
			}
			if (delta < -static_cast<int64_t>(before)) {
				return enumToValue(AccountErrors_t::RemoveCoins);
			}
			if (delta > static_cast<int64_t>(std::numeric_limits<uint32_t>::max()) - before || (!detail.empty() && failTransactions)) {
				return enumToValue(AccountErrors_t::Storage);
			}
			coins_[id][type] = before + delta;
			if (!detail.empty() && delta != 0) {
				registerCoinsTransaction(id, enumToValue(delta > 0 ? CoinTransactionType::Add : CoinTransactionType::Remove),
					static_cast<uint32_t>(delta > 0 ? delta : -delta), type, detail);
			}
			return enumToValue(AccountErrors_t::Ok);
		}

		uint8_t transferCoins(uint32_t from, uint32_t to, uint32_t amount, const std::string &sender, const std::string &receiver) final {
			const auto type = enumToValue(CoinType::Transferable);
			uint32_t beforeFrom = 0, beforeTo = 0;
			if (from == to || amount == 0) {
				return enumToValue(AccountErrors_t::RemoveCoins);
			}
			if (failAddCoins || failTransactions || !getCoins(from, type, beforeFrom) || !getCoins(to, type, beforeTo)) {
				return enumToValue(AccountErrors_t::Storage);
			}
			if (beforeFrom < amount) {
				return enumToValue(AccountErrors_t::RemoveCoins);
			}
			if (amount > std::numeric_limits<uint32_t>::max() - beforeTo) {
				return enumToValue(AccountErrors_t::Storage);
			}
			coins_[from][type] = beforeFrom - amount;
			coins_[to][type] = beforeTo + amount;
			registerCoinsTransaction(from, enumToValue(CoinTransactionType::Remove), amount, type, "You transferred this amount to " + receiver);
			registerCoinsTransaction(to, enumToValue(CoinTransactionType::Add), amount, type, sender + " transferred you this amount.");
			return enumToValue(AccountErrors_t::Ok);
		}

		bool refreshPremium(AccountInfo &acc) final {
			if (failSave) {
				return false;
			}
			for (auto &[descriptor, stored] : accounts) {
				if (stored.id == acc.id) {
					acc.premiumLastDay = stored.premiumLastDay;
					acc.premiumRemainingDays = stored.premiumRemainingDays == 0xFFFF ? 0xFFFF :
						(stored.premiumLastDay > getTimeNow() ? (stored.premiumLastDay - getTimeNow()) / 86400 : 0);
					acc.premiumDaysPurchased = stored.premiumDaysPurchased;
					return true;
				}
			}
			return false;
		}

		bool changePremium(AccountInfo &acc, int32_t days, bool replace, uint32_t price = 0, uint8_t primaryType = 0, uint8_t secondaryType = 0, const std::string &detail = "") final {
			if (failSave) {
				return false;
			}
			for (auto &[descriptor, stored] : accounts) {
				if (stored.id != acc.id) {
					continue;
				}
				if (stored.premiumRemainingDays == 0xFFFF) {
					return false;
				}
				const int64_t now = getTimeNow();
				const int64_t expiry = (replace ? now : std::max<int64_t>(stored.premiumLastDay, now)) + static_cast<int64_t>(days) * 86400;
				const int64_t purchased = stored.premiumDaysPurchased + static_cast<int64_t>(std::max(days, 0));
				if (expiry > std::numeric_limits<uint32_t>::max() || purchased > std::numeric_limits<int32_t>::max()) {
					return false;
				}
				if (price > 0) {
					uint32_t first = 0, second = 0;
					if (failAddCoins || failTransactions || !getCoins(acc.id, primaryType, first)
						|| (primaryType != secondaryType && !getCoins(acc.id, secondaryType, second))
						|| static_cast<uint64_t>(first) + second < price) {
						return false;
					}
					const uint32_t takeFirst = std::min(first, price);
					coins_[acc.id][primaryType] = first - takeFirst;
					if (price > takeFirst) {
						coins_[acc.id][secondaryType] = second - (price - takeFirst);
					}
					if (takeFirst > 0) {
						registerCoinsTransaction(acc.id, enumToValue(CoinTransactionType::Remove), takeFirst, primaryType, detail);
					}
					if (price > takeFirst) {
						registerCoinsTransaction(acc.id, enumToValue(CoinTransactionType::Remove), price - takeFirst, secondaryType, detail);
					}
				}
				stored.premiumLastDay = expiry > now ? expiry : 0;
				stored.premiumRemainingDays = expiry > now ? (expiry - now) / 86400 : 0;
				stored.premiumDaysPurchased = purchased;
				acc.premiumLastDay = stored.premiumLastDay;
				acc.premiumRemainingDays = stored.premiumRemainingDays;
				acc.premiumDaysPurchased = stored.premiumDaysPurchased;
				return true;
			}
			return false;
		}

		uint8_t removeCoins(
			const uint32_t &id,
			const uint8_t &primaryType,
			const uint8_t &secondaryType,
			const uint32_t &amount,
			const std::string &detail,
			uint32_t &primaryCoinsRemoved,
			uint32_t &secondaryCoinsRemoved
		) final {
			if (primaryType == secondaryType) {
				return enumToValue(AccountErrors_t::Storage);
			}

			if (failAddCoins || (!detail.empty() && failTransactions)) {
				primaryCoinsRemoved = 0;
				secondaryCoinsRemoved = 0;
				return enumToValue(AccountErrors_t::Storage);
			}

			auto accountCoins = coins_.find(id);
			if (accountCoins == coins_.end()) {
				return enumToValue(AccountErrors_t::RemoveCoins);
			}

			const auto primaryIt = accountCoins->second.find(primaryType);
			const auto secondaryIt = accountCoins->second.find(secondaryType);
			const uint32_t primaryCoins = primaryIt == accountCoins->second.end() ? 0 : primaryIt->second;
			const uint32_t secondaryCoins = secondaryIt == accountCoins->second.end() ? 0 : secondaryIt->second;

			if (static_cast<uint64_t>(primaryCoins) + static_cast<uint64_t>(secondaryCoins) < amount) {
				return enumToValue(AccountErrors_t::RemoveCoins);
			}

			primaryCoinsRemoved = std::min(primaryCoins, amount);
			secondaryCoinsRemoved = amount - primaryCoinsRemoved;

			coins_[id][primaryType] = primaryCoins - primaryCoinsRemoved;
			coins_[id][secondaryType] = secondaryCoins - secondaryCoinsRemoved;

			if (!detail.empty()) {
				if (primaryCoinsRemoved > 0) {
					registerCoinsTransaction(id, enumToValue(CoinTransactionType::Remove), primaryCoinsRemoved, primaryType, detail);
				}
				if (secondaryCoinsRemoved > 0) {
					registerCoinsTransaction(id, enumToValue(CoinTransactionType::Remove), secondaryCoinsRemoved, secondaryType, detail);
				}
			}

			return enumToValue(AccountErrors_t::Ok);
		}

		bool registerCoinsTransaction(
			const uint32_t &id,
			uint8_t type,
			uint32_t coins,
			const uint8_t &coinType,
			const std::string &description
		) final {
			auto accountCoins = coinsTransactions_.find(id);

			if (accountCoins == coinsTransactions_.end()) {
				coinsTransactions_[id] = std::vector<std::tuple<uint8_t, uint32_t, uint8_t, std::string>>();
			}

			if (failTransactions) {
				return false;
			}
			coinsTransactions_[id].emplace_back(type, coins, coinType, description);
			return true;
		}

		bool getCharacterByAccountIdAndName(const uint32_t &id, const std::string &name) final {
			for (auto it = accounts.begin(); it != accounts.end(); ++it) {
				if (it->second.id == id) {
					if (it->second.players.find(name) != it->second.players.end()) {
						return true;
					}
				}
			}
			return false;
		}

		InMemoryAccountRepository &reset() {
			accounts.clear();
			coins_.clear();
			coinsTransactions_.clear();
			failSave = false;
			failTransactions = false;
			failAddCoins = false;
			failGetPassword = false;
			failAuthenticateFromSession = false;
			password_ = "123456";

			return *this;
		}

		bool failSave = false;
		bool failTransactions = false;
		bool failAddCoins = false;
		bool failGetPassword = false;
		bool failAuthenticateFromSession = false;
		std::string password_ = "123456";
		phmap::flat_hash_map<std::string, AccountInfo> accounts;
		phmap::flat_hash_map<uint32_t, phmap::flat_hash_map<uint8_t, uint32_t>> coins_;
		phmap::flat_hash_map<uint32_t, std::vector<std::tuple<uint8_t, uint32_t, uint8_t, std::string>>> coinsTransactions_;
	};
}

template <>
struct TestInjection<AccountRepository> {
	using type = tests::InMemoryAccountRepository;
};
