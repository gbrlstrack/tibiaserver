<?php
/** Settle each expired auction once, using the same balance writer as payments. */
defined('MYAAC') or die('Direct access not allowed!');
require_once __DIR__ . '/../../../payments/src/AccountWriter.php';

function processExpiredAuctions($db, $charbazaar_tax, $charbazaar_create) {
    $ids = $db->query("SELECT id FROM myaac_charbazaar WHERE date_end < NOW() AND status=0 ORDER BY id LIMIT 100")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $auctionId) {
        try {
            \Crystal\Payments\AccountWriter::transaction($db, function () use ($db, $auctionId, $charbazaar_tax, $charbazaar_create) {
                $statement = $db->prepare('SELECT * FROM myaac_charbazaar WHERE id=? AND date_end < NOW() FOR UPDATE');
                $statement->execute([$auctionId]);
                $auction = $statement->fetch(PDO::FETCH_ASSOC);
                if (!$auction || (int)$auction['status'] !== 0) return;
                if ((int)$auction['bid_account'] > 0) {
                    $profit = (int)floor((int)$auction['bid_price'] * (100 - (float)$charbazaar_tax) / 100);
                    if ($profit < 0) throw new DomainException('invalid_bazaar_tax');
                    \Crystal\Payments\AccountWriter::changeCoins($db, (int)$auction['account_old'], 'coins_transferable', $profit, 'Bazaar sale');
                    $recipient = (int)$auction['bid_account'];
                    $status = 1;
                } else {
                    \Crystal\Payments\AccountWriter::changeCoins($db, (int)$auction['account_old'], 'coins_transferable', (int)$charbazaar_create, 'Bazaar expired auction refund');
                    $recipient = (int)$auction['account_old'];
                    $status = 2;
                }
                $db->prepare('UPDATE players SET account_id=? WHERE id=?')->execute([$recipient,$auction['player_id']]);
                $db->prepare('UPDATE myaac_charbazaar SET status=?,account_new=? WHERE id=?')->execute([$status,$recipient,$auctionId]);
            });
        } catch (Throwable $error) {
            error_log('Bazaar settlement failed; auction=' . (int)$auctionId);
            return false;
        }
    }
    return true;
}
processExpiredAuctions($db, $config['bazaar_tax'], $config['bazaar_create']);
