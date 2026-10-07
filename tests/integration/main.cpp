#include "pch.hpp"
#include "account/account_repository_db.hpp"
#include "account/account_info.hpp"
#include "database/database.hpp"
#include "enums/account_coins.hpp"
#include "utils/tools.hpp"
#include <atomic>
#include <cstdlib>
#include <thread>
#include <stdexcept>

// No default production connection. The only supported fixture is the explicit
// local synthetic database documented in docs/payments-validation.md.
void require(bool ok, const char* message) {
    if (!ok) throw std::runtime_error(message);
}
int main(int argc, char** argv) {
    const char* fixture = std::getenv("CRYSTAL_PAYMENTS_TEST_SOCKET");
    if (!fixture || std::string(fixture) != "/tmp/crystal-payments-test/mysql.sock") {
        std::cout << "SKIP: set CRYSTAL_PAYMENTS_TEST_SOCKET to the isolated payments fixture.\n";
        return 0;
    }
    try {
        auto &db = g_database();
        const std::string host = "localhost", user = "root", password, name = "payments_test", socket = fixture;
        require(db.connect(&host, &user, &password, &name, 3306, &socket, 4), "fixture connect");
        AccountRepositoryDB repo;
        const uint8_t transferable = enumToValue(CoinType::Transferable);
        if (argc > 1 && std::string(argv[1]) == "--cross-runtime") {
            AccountInfo premium;
            premium.id = 99103;
            for (int i = 0; i < 50; ++i) {
                require(repo.adjustCoins(99103, transferable, 1, "C++ concurrent fixture") == 0, "cross runtime coins");
                require(repo.changePremium(premium, 1, false), "cross runtime premium");
            }
            std::cout << "C++ cross-runtime writer passed\n";
            return 0;
        }
        require(db.executeQuery("INSERT INTO accounts(id,name,password,email,coins_transferable) VALUES(99101,'cpp-payments-a','','',1000),(99102,'cpp-payments-b','','',0) ON DUPLICATE KEY UPDATE coins_transferable=VALUES(coins_transferable),premdays=0,lastday=0,premdays_purchased=0"), "seed accounts");
        // Force the second ledger write to fail; both balances must roll back.
        require(db.executeQuery("DROP TRIGGER IF EXISTS fixture_fail_credit"), "drop fixture trigger");
        require(db.executeQuery("CREATE TRIGGER fixture_fail_credit BEFORE INSERT ON coins_transactions FOR EACH ROW BEGIN IF NEW.account_id=99102 AND NEW.type=1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'; END IF; END"), "fixture trigger");
        require(repo.transferCoins(99101, 99102, 100, "fixture a", "fixture b") != 0, "transfer failure returned");
        uint32_t first = 0, second = 0;
        require(repo.getCoins(99101, transferable, first) && first == 1000, "sender rollback");
        require(repo.getCoins(99102, transferable, second) && second == 0, "receiver rollback");
        require(db.executeQuery("DROP TRIGGER fixture_fail_credit"), "remove fixture trigger");
        require(repo.transferCoins(99101, 99102, 100, "fixture a", "fixture b") == 0, "transfer succeeds");
        require(repo.getCoins(99101, transferable, first) && first == 900, "sender debit");
        require(repo.getCoins(99102, transferable, second) && second == 100, "receiver credit");
        require(db.executeQuery("UPDATE accounts SET coins_transferable=1000 WHERE id=99101"), "concurrent seed");
        std::atomic<bool> successful {true};
        auto mutate = [&](int64_t delta) {
            AccountRepositoryDB concurrent;
            for (int i = 0; i < 50; ++i) {
                if (concurrent.adjustCoins(99101, transferable, delta, "concurrent fixture") != 0) successful = false;
            }
        };
        std::thread credit(mutate, 1), debit(mutate, -1);
        credit.join(); debit.join();
        require(successful, "concurrent operation result");
        require(repo.getCoins(99101, transferable, first) && first == 1000, "no lost update");
        require(repo.adjustCoins(99101, transferable, -1001, "overdraw") != 0, "overdraw blocked");
        AccountInfo current, stale;
        current.id = stale.id = 99101;
        stale.premiumLastDay = stale.premiumRemainingDays = stale.premiumDaysPurchased = 0;
        const auto expiry = getTimeNow() + 86400 + 123;
        require(db.executeQuery(fmt::format("UPDATE accounts SET lastday={},premdays=1,premdays_purchased=1 WHERE id=99101", expiry)), "premium seed");
        require(repo.changePremium(current, 30, false), "extend premium");
        require(current.premiumLastDay == expiry + 30 * 86400, "preserve fraction");
        require(repo.save(stale), "stale account save");
        require(repo.refreshPremium(stale) && stale.premiumLastDay == current.premiumLastDay, "stale save preserves purchase");
        require(db.executeQuery("UPDATE accounts SET premdays=65535,lastday=0 WHERE id=99101"), "unlimited seed");
        require(!repo.changePremium(current, 30, false), "unlimited blocked");
        require(repo.refreshPremium(current) && current.premiumRemainingDays == 65535, "unlimited preserved");
        require(!DBTransaction::executeWithinTransactionRollbackOnFailure([&] {
            require(db.executeQuery("UPDATE accounts SET coins_transferable=123 WHERE id=99102"), "rollback update");
            return false;
        }), "failed callback returns failure");
        require(repo.getCoins(99102, transferable, second) && second == 100, "failed callback rolled back");
        std::cout << "Payments C++ transactional integration passed\n";
        return 0;
    } catch (const std::exception &error) {
        std::cerr << "Integration failed: " << error.what() << '\n';
        return 1;
    }
}
