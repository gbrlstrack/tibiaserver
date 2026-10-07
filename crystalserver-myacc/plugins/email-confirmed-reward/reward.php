<?php
defined('MYAAC') or die('Direct access not allowed!');

require_once __DIR__ . '/../../payments/src/AccountWriter.php';
$reward = config('account_mail_confirmed_reward');

$hasCoinsTransferableColumn = $db->hasColumn('accounts', 'coins_transferable');
if (!$hasCoinsTransferableColumn && $reward['coins_transferable'] > 0) {
    log_append('email_confirm_error.log', 'accounts.coins_transferable column does not exist.');
}

$hasCoinsColumn = $db->hasColumn('accounts', 'coins');
if (!$hasCoinsColumn && $reward['coins'] > 0) {
    log_append('email_confirm_error.log', 'accounts.coins column does not exist.');
}

if (!isset($account) || !$account->isLoaded()) {
    log_append('email_confirm_error.log', 'Account not loaded.');
    return;
}

if ($hasCoinsTransferableColumn && $reward['coins_transferable'] > 0) {
    \Crystal\Payments\AccountWriter::changeCoins($db, (int)$account->getId(), 'coins_transferable', (int)$reward['coins_transferable'], 'Email confirmation reward');
    success(sprintf($reward['message'], $reward['coins_transferable'], 'coins transferable'));
}

if ($hasCoinsColumn && $reward['coins'] > 0) {
    \Crystal\Payments\AccountWriter::changeCoins($db, (int)$account->getId(), 'coins', (int)$reward['coins'], 'Email confirmation reward');
    success(sprintf($reward['message'], $reward['coins'], 'coins'));
}

if ($reward['premium_days'] > 0) {
    \Crystal\Payments\AccountWriter::addPremiumDays($db, (int)$account->getId(), (int)$reward['premium_days']);
    success(sprintf($reward['message'], $reward['premium_days'], 'premium days'));
}
