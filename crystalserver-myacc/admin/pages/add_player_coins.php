<?php
require_once __DIR__ . '/../../payments/src/AccountWriter.php';
global $db, $account_logged, $twig;

/**
 * Add Tibia Coins to a Specific Player by Character Name
 *
 * @package   MyAAC
 * @author    João Paulo (Tryller/jprzimba)
 * @copyright 2023 MyAAC
 */
defined('MYAAC') or die('Direct access not allowed!');

$title = 'Add Player Coins';
$base = BASE_URL . 'admin/?p=add_player_coins';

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

if (isset($_POST['add_coins_to_player']) && $account_logged->isSuperAdmin()) {
    $characterName = trim($_POST['character_name'] ?? '');
    $coinsToAdd = (int)$_POST['coins_'] ?? 0;
    $coinType = $_POST['coin_type'] ?? 'coins';

    if ($coinsToAdd < 1) {
        echo_error("You need to add 1 or more Tibia Coins!");
    } elseif (empty($characterName)) {
        echo_error("Character name cannot be empty!");
    } else {
        $coinColumn = $coinType === 'transferable' ? 'coins_transferable' : 'coins';
        try {
            $characterQuery = $db->query("SELECT `account_id` FROM `players` WHERE `name` = " . $db->quote($characterName) . ";");
            $character = $characterQuery->fetch();

            if (!$character) {
                echo_error("Character '{$characterName}' does not exist!");
            } else {
                $accountID = $character['account_id'];
                $accountQuery = $db->query("SELECT `id`, `name`, `coins`, `coins_transferable` FROM `accounts` WHERE `id` = {$accountID};");
                $account = $accountQuery->fetch();

                if (!$account) {
                    echo_error("Account associated with character '{$characterName}' does not exist!");
                } else {
                    $newCoins = (int)$account[$coinColumn] + $coinsToAdd;
                    \Crystal\Payments\AccountWriter::changeCoins($db, (int)$accountID, $coinColumn, $coinsToAdd, 'Admin coin grant');
                    echo_success("You have added {$coinsToAdd} Tibia Coins ({$coinType}) to the account '{$account['name']}' (associated with character '{$characterName}').");
                    $accounts = $db->query("SELECT `id`, `name`, `email`, `coins`, `coins_transferable` FROM `accounts` WHERE ID > 1;")->fetchAll();
                }
            }
        } catch (Throwable $error) {
            echo_error($error->getMessage());
        }
    }
}
$twig->display('admin.coin-grants.html.twig', [
    'player_grant' => true,
    'action_url' => $base,
    'authorized' => $account_logged->isSuperAdmin(),
    'accounts' => $accounts,
]);
