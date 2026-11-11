<?php
require_once __DIR__ . '/../../payments/src/AccountWriter.php'; global $db, $account_logged, $twig;
/**
 * Add Account Coins
 *
 * @package   MyAAC
 * @author    João Paulo (Tryller/jprzimba)
 * @copyright 2023 MyAAC
 */
defined('MYAAC') or die('Direct access not allowed!');

$title = 'Add Tibia Coins';
$base = BASE_URL . 'admin/?p=add_account_coins';

function echo_success($message)
{
    echo '<p class="success">' . $message . '</p>';
}

function echo_error($message)
{
    global $error;
    echo '<p class="error">' . $message . '</p>';
    $error = true;
}

$query = $db->query("SELECT `id`, `name`, `email`, `coins`, `coins_transferable` FROM `accounts` WHERE ID > 1;");
$accounts = $query->fetchAll();

if (isset($_POST['add_coins']) && $account_logged->isSuperAdmin()) {
    $coinsToAdd = (int)$_POST['coins_'] ?? 0;
    $coinType = $_POST['coin_type'] ?? 'coins';

    if ($coinsToAdd < 1) {
        echo_error("You need to add 1 or more Tibia Coins!");
    } else {
        $coinColumn = $coinType === 'transferable' ? 'coins_transferable' : 'coins';
        try {
            foreach ($accounts as $acc) {
                $newCoins = (int)$acc[$coinColumn] + $coinsToAdd;
                \Crystal\Payments\AccountWriter::changeCoins($db, (int)$acc['id'], $coinColumn, $coinsToAdd, 'Admin coin grant');
            }
            echo_success("You have added {$coinsToAdd} Tibia Coins ({$coinType}) to all accounts.");
            $accounts = $db->query("SELECT `id`, `name`, `email`, `coins`, `coins_transferable` FROM `accounts` WHERE ID > 1;")->fetchAll();
        } catch (Throwable $error) {
            echo_error($error->getMessage());
        }
    }
}
$twig->display('admin.coin-grants.html.twig', [
    'player_grant' => false,
    'action_url' => $base,
    'authorized' => $account_logged->isSuperAdmin(),
    'accounts' => $accounts,
]);
