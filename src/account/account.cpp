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

#include "account/account.hpp"

#include "account/account_repository_db.hpp"
#include "config/configmanager.hpp"
#include "utils/definitions.hpp"
#include "security/argon.hpp"
#include "utils/tools.hpp"

#include "enums/account_type.hpp"
#include "enums/account_coins.hpp"
#include "enums/account_errors.hpp"

Account::Account(const uint32_t &id) {
	m_descriptor.clear();
	m_account.id = id;
	m_account.premiumRemainingDays = 0;
	m_account.premiumLastDay = 0;
	m_account.accountType = ACCOUNT_TYPE_NORMAL;
}

Account::Account(std::string descriptor) :
	m_descriptor(std::move(descriptor)) {
	m_account.id = 0;
	m_account.premiumRemainingDays = 0;
	m_account.premiumLastDay = 0;
	m_account.accountType = ACCOUNT_TYPE_NORMAL;
}

uint8_t Account::load() {
	if (m_account.id != 0 && g_accountRepository().loadByID(m_account.id, m_account)) {
		m_accLoaded = true;
		return enumToValue(AccountErrors_t::Ok);
	}

	if (!m_descriptor.empty() && g_accountRepository().loadByEmailOrName(getProtocolCompat(), m_descriptor, m_account)) {
		m_accLoaded = true;
		return enumToValue(AccountErrors_t::Ok);
	}

	if (!m_descriptor.empty() && g_accountRepository().loadBySession(m_descriptor, m_account)) {
		m_accLoaded = true;
		return enumToValue(AccountErrors_t::Ok);
	}

	updatePremiumTime();
	return enumToValue(AccountErrors_t::LoadingAccount);
}

uint8_t Account::reload() {
	if (!m_accLoaded) {
		return enumToValue(AccountErrors_t::NotInitialized);
	}

	return load();
}

uint8_t Account::save() {
	if (!m_accLoaded) {
		return enumToValue(AccountErrors_t::NotInitialized);
	}

	if (!g_accountRepository().save(m_account)) {
		return enumToValue(AccountErrors_t::Storage);
	}

	return enumToValue(AccountErrors_t::Ok);
}

std::tuple<uint32_t, uint8_t> Account::getCoins(const uint8_t &type) const {
	if (!m_accLoaded) {
		return { 0, enumToValue(AccountErrors_t::NotInitialized) };
	}

	uint32_t coins = 0;
	if (!g_accountRepository().getCoins(m_account.id, type, coins)) {
		return { 0, enumToValue(AccountErrors_t::Storage) };
	}

	return { coins, enumToValue(AccountErrors_t::Ok) };
}

uint8_t Account::addCoins(const uint8_t &type, const uint32_t &amount, const std::string &detail) {
	if (!m_accLoaded) {
		return enumToValue(AccountErrors_t::NotInitialized);
	}

	if (amount == 0) {
		return enumToValue(AccountErrors_t::Ok);
	}

	return g_accountRepository().adjustCoins(m_account.id, type, static_cast<int64_t>(amount), detail);
}

uint8_t Account::removeCoins(const uint8_t &type, const uint32_t &amount, const std::string &detail) {
	if (!m_accLoaded) {
		return enumToValue(AccountErrors_t::NotInitialized);
	}
	if (amount == 0) {
		return enumToValue(AccountErrors_t::Ok);
	}
	return g_accountRepository().adjustCoins(m_account.id, type, -static_cast<int64_t>(amount), detail);
}

uint8_t Account::transferCoins(uint32_t recipientId, uint32_t amount, const std::string &sender, const std::string &receiver) {
	if (!m_accLoaded) {
		return enumToValue(AccountErrors_t::NotInitialized);
	}
	return g_accountRepository().transferCoins(m_account.id, recipientId, amount, sender, receiver);
}

uint8_t Account::removeCoins(const uint8_t &primaryType, const uint8_t &secondaryType, const uint32_t &amount, const std::string &detail) {
	if (!m_accLoaded) {
		return enumToValue(AccountErrors_t::NotInitialized);
	}

	if (amount == 0) {
		return enumToValue(AccountErrors_t::Ok);
	}

	if (primaryType == secondaryType) {
		return removeCoins(primaryType, amount, detail);
	}

	uint32_t primaryCoinsRemoved = 0;
	uint32_t secondaryCoinsRemoved = 0;
	auto result = g_accountRepository().removeCoins(
		m_account.id,
		primaryType,
		secondaryType,
		amount,
		detail,
		primaryCoinsRemoved,
		secondaryCoinsRemoved
	);

	if (result != enumToValue(AccountErrors_t::Ok)) {
		return result;
	}
	return enumToValue(AccountErrors_t::Ok);
}

void Account::registerCoinTransaction(const uint8_t &transactionType, const uint8_t &type, const uint32_t &amount, const std::string &detail) {
	if (!m_accLoaded) {
		return;
	}

	if (detail.empty()) {
		return;
	}

	if (!g_accountRepository().registerCoinsTransaction(m_account.id, transactionType, amount, type, detail)) {
		g_logger().error(
			"Failed to register transaction: 'account:[{}], transaction "
			"type:[{}], coins:[{}], coin type:[{}], description:[{}]",
			m_account.id, transactionType, amount, type, detail
		);
	}
}

[[nodiscard]] uint32_t Account::getID() const {
	return m_account.id;
};

std::string Account::getDescriptor() const {
	return m_descriptor;
}

std::string Account::getPassword() {
	if (!m_accLoaded) {
		return "";
	}

	std::string password;
	if (!g_accountRepository().getPassword(m_account.id, password)) {
		password.clear();
		g_logger().error("Failed to get password for account[{}]!", m_account.id);
	}

	return password;
}

uint8_t Account::addPremiumDays(const int32_t &days) {
	if (m_accLoaded) {
		return enumToValue(g_accountRepository().changePremium(m_account, days, false) ? AccountErrors_t::Ok : AccountErrors_t::Storage);
	}
	// Unloaded instances can be used as local values, but never persist a snapshot.
	if (m_account.premiumRemainingDays == 0xFFFF) {
		return enumToValue(AccountErrors_t::Ok);
	}
	const int64_t expiry = std::max<int64_t>(m_account.premiumLastDay, getTimeNow()) + static_cast<int64_t>(days) * 86400;
	if (expiry > std::numeric_limits<uint32_t>::max()) {
		return enumToValue(AccountErrors_t::InvalidLastDay);
	}
	m_account.premiumLastDay = expiry > getTimeNow() ? expiry : 0;
	m_account.premiumRemainingDays = m_account.premiumLastDay > getTimeNow() ? (m_account.premiumLastDay - getTimeNow()) / 86400 : 0;
	if (days > 0) {
		m_account.premiumDaysPurchased += days;
	}
	return enumToValue(AccountErrors_t::Ok);
}

uint8_t Account::setPremiumDays(const int32_t &days) {
	if (m_accLoaded) {
		return enumToValue(g_accountRepository().changePremium(m_account, days, true) ? AccountErrors_t::Ok : AccountErrors_t::Storage);
	}
	const int64_t expiry = static_cast<int64_t>(getTimeNow()) + static_cast<int64_t>(days) * 86400;
	if (days > 0 && expiry > std::numeric_limits<uint32_t>::max()) {
		return enumToValue(AccountErrors_t::InvalidLastDay);
	}
	m_account.premiumRemainingDays = days > 0 ? days : 0;
	m_account.premiumLastDay = days > 0 ? expiry : 0;
	return enumToValue(AccountErrors_t::Ok);
}

bool Account::purchasePremium(int32_t days, uint32_t price, uint8_t primaryType, uint8_t secondaryType, const std::string &detail) {
	return m_accLoaded && days > 0 && g_accountRepository().changePremium(m_account, days, false, price, primaryType, secondaryType, detail);
}

bool Account::refreshPremium() {
	return m_accLoaded && g_accountRepository().refreshPremium(m_account);
}

[[nodiscard]] uint32_t Account::getPremiumRemainingDays() const {
	if (m_account.premiumRemainingDays == 0xFFFF) {
		return 0xFFFF;
	}
	uint32_t remainingDays = static_cast<uint32_t>((m_account.premiumLastDay - getTimeNow()) / 86400);
	if (remainingDays == 0 && m_account.premiumLastDay > getTimeNow()) {
		return 1;
	}

	return m_account.premiumLastDay > getTimeNow() ? remainingDays : 0;
}

[[nodiscard]] uint32_t Account::getPremiumDaysPurchased() const {
	return m_account.premiumDaysPurchased;
}

uint8_t Account::setAccountType(const uint8_t &accountType) {
	m_account.accountType = accountType;
	return enumToValue(AccountErrors_t::Ok);
}

[[nodiscard]] uint8_t Account::getAccountType() const {
	return m_account.accountType;
}

void Account::updatePremiumTime() {
	if (m_account.premiumRemainingDays == 0xFFFF) {
		return;
	}
	m_account.premiumRemainingDays = m_account.premiumLastDay > getTimeNow() ? (m_account.premiumLastDay - getTimeNow()) / 86400 : 0;
	// Time passing is not a premium write. A stale login/save must never erase an extension.
}

std::tuple<phmap::flat_hash_map<std::string, Character>, uint8_t>
Account::getAccountPlayers() const {
	auto valueToReturn = enumToValue(m_accLoaded ? AccountErrors_t::Ok : AccountErrors_t::NotInitialized);
	return { m_account.players, valueToReturn };
}

void Account::setProtocolCompat(bool toggle) {
	m_account.oldProtocol = toggle;
}
bool Account::getProtocolCompat() const {
	return m_account.oldProtocol;
}

bool Account::authenticate() {
	// authenticate called without secret, so we use session authentication
	return authenticateSession();
}

bool Account::authenticate(const std::string &secret) {
	return authenticatePassword(secret);
}

bool Account::authenticateSession() {
	if (m_account.sessionExpires < getTimeNow()) {
		g_logger().error("Session expired for account[{}] expired at [{}] current time [{}]!", m_account.id, m_account.sessionExpires, getTimeNow());
		return false;
	}
	return true;
}

bool Account::authenticatePassword(const std::string &password) {
	if (Argon2 {}.argon(password.c_str(), getPassword())) {
		return true;
	}

	if (transformToSHA1(password) == getPassword()) {
		return true;
	}

	g_logger().error("Password '{}' doesn't match any account", getPassword());
	return false;
}

uint32_t Account::getAccountAgeInDays() const {
	return static_cast<uint32_t>(std::ceil((getTimeNow() - m_account.creationTime) / 86400));
}

[[nodiscard]] time_t Account::getPremiumLastDay() const {
	return m_account.premiumLastDay;
}

uint32_t Account::getHouseBidId() const {
	return m_account.houseBidId;
}

void Account::setHouseBidId(uint32_t houseId) {
	m_account.houseBidId = houseId;
}
