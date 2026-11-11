<?php if (empty($config['eclipse_enabled']) || ($template_name ?? null) !== 'tibiacom'): ?>
<style>
    .VSCCoinImages.first {
        margin-right: 8px;
    }
</style>
<?php endif; ?>
<?php
$getAccount = $db->query("SELECT `id`, `premdays`, `coins`, `coins_transferable` FROM `accounts` WHERE `id` = {$account_logged->getId()}");
$account = $getAccount->fetch();
if (($template_name ?? null) === 'tibiacom' && !empty($config['eclipse_enabled'])) {
    $twig->display('eclipse/pages/bazaar/coins-balance.html.twig', [
        'coins'=>$account['coins'],
        'transferable'=>$account['coins_transferable'],
    ]);
    return;
}
?>
<div class="CharacterTradeTibiaCoinBalance">
    <?= $account['coins'] ?>
    <img src="<?= $template_path; ?>/images/account/icon-tibiacoin.png" class="VSCCoinImages first"
         title="Tibia Coins">

    <?= $account['coins_transferable'] ?>
    <img src="<?= $template_path; ?>/images/account/icon-tibiacointrusted.png" class="VSCCoinImages"
         title="Transferable Tibia Coins">
</div>
