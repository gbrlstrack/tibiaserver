<?php
/**
 * Char Bazaar
 */
defined('MYAAC') or die('Direct access not allowed!');
$title = 'My Bids';

// Executa o processamento semiautomático do bazar
require SYSTEM . 'pages/char_bazaar/semifinishauction.php';

if (($template_name ?? null) === 'tibiacom' && !empty($config['eclipse_enabled'])) {
    $rows = [];
    if ($logged) {
        require SYSTEM . 'pages/char_bazaar/coins_balance.php';
        $bids = $db->query("SELECT id, account_id, auction_id, bid, date FROM myaac_charbazaar_bid WHERE account_id = {$account_logged->getId()} ORDER BY date DESC")->fetchAll();
        foreach ($bids as $bid) {
            $auction = $db->query("SELECT id, account_old, account_new, player_id, price, date_end, date_start, bid_account, bid_price, status FROM myaac_charbazaar WHERE id = {$bid['auction_id']}")->fetch();
            $character = $db->query("SELECT id, name, level FROM players WHERE id = {$auction['player_id']}")->fetch();
            $statusLabel = 'Aguardando';
            if ($auction['status'] == 1) {
                $statusLabel = $auction['account_new'] == $account_logged->getId() ? 'Vencedor' : 'Encerrado';
            } elseif ($auction['status'] == 2) {
                $statusLabel = 'Cancelado';
            }
            $rows[] = [
                'id'=>$auction['id'],
                'name'=>$character['name'],
                'end'=>$auction['date_end'],
                'bid'=>number_format($bid['bid'], 0, ',', ','),
                'status'=>$statusLabel,
                'href'=>'?subtopic=' . (strtotime($auction['date_end']) > time() ? 'currentcharactertrades' : 'pastcharactertrades') . '&details=' . $auction['id'],
                'canCancel'=>false,
            ];
        }
    }
    $twig->display('eclipse/pages/bazaar/personal-auctions.html.twig', ['rows'=>$rows,'viewerLogged'=>$logged,'mode'=>'bids']);
    return;
}

if (!$logged) {
    echo <<<HTML
        <div class="SmallBox">
            <div class="MessageContainer">
                <div class="BoxFrameHorizontal" style="background-image:url({$template_path}/images/global/content/box-frame-horizontal.gif);"></div>
                <div class="BoxFrameEdgeLeftTop" style="background-image:url({$template_path}/images/global/content/box-frame-edge.gif);"></div>
                <div class="BoxFrameEdgeRightTop" style="background-image:url({$template_path}/images/global/content/box-frame-edge.gif);"></div>
                <div class="Message">
                    <div class="BoxFrameVerticalLeft" style="background-image:url({$template_path}/images/global/content/box-frame-vertical.gif);"></div>
                    <div class="BoxFrameVerticalRight" style="background-image:url({$template_path}/images/global/content/box-frame-vertical.gif);"></div>
                    <table class="HintBox">
                        <tbody>
                            <tr>
                                <td>
                                    <div style="float: right;">
                                        <form action="?account/manage" method="post" style="padding:0px;margin:0px;">
                                            <div class="BigButton" style="background-image:url({$template_path}/images/global/buttons/sbutton.gif)">
                                                <div onmouseover="MouseOverBigButton(this);" onmouseout="MouseOutBigButton(this);">
                                                    <div class="BigButtonOver" style="background-image:url({$template_path}/images/global/buttons/sbutton_over.gif); visibility:hidden;"></div>
                                                    <input class="BigButtonText" type="submit" value="Login" title="Login">
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                    <p><b>Log in</b> to see all <b>your bids</b> for character auctions.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="BoxFrameHorizontal" style="background-image:url({$template_path}/images/global/content/box-frame-horizontal.gif);"></div>
                <div class="BoxFrameEdgeRightBottom" style="background-image:url({$template_path}/images/global/content/box-frame-edge.gif);"></div>
                <div class="BoxFrameEdgeLeftBottom" style="background-image:url({$template_path}/images/global/content/box-frame-edge.gif);"></div>
            </div>
        </div>
        <br>
    HTML;
} else {
    require SYSTEM . 'pages/char_bazaar/coins_balance.php';

    echo <<<HTML
    <div class="SmallBox">
        <div class="MessageContainer">
            <div class="BoxFrameHorizontal" style="background-image:url({$template_path}/images/global/content/box-frame-horizontal.gif);"></div>
            <div class="BoxFrameEdgeLeftTop" style="background-image:url({$template_path}/images/global/content/box-frame-edge.gif);"></div>
            <div class="BoxFrameEdgeRightTop" style="background-image:url({$template_path}/images/global/content/box-frame-edge.gif);"></div>
            <div class="Message">
                <div class="BoxFrameVerticalLeft" style="background-image:url({$template_path}/images/global/content/box-frame-vertical.gif);"></div>
                <div class="BoxFrameVerticalRight" style="background-image:url({$template_path}/images/global/content/box-frame-vertical.gif);"></div>
                <table class="HintBox">
                    <tbody>
                        <tr>
                            <td><p>Below you find all <b>your bids</b> for character auctions.</p></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="BoxFrameHorizontal" style="background-image:url({$template_path}/images/global/content/box-frame-horizontal.gif);"></div>
            <div class="BoxFrameEdgeRightBottom" style="background-image:url({$template_path}/images/global/content/box-frame-edge.gif);"></div>
            <div class="BoxFrameEdgeLeftBottom" style="background-image:url({$template_path}/images/global/content/box-frame-edge.gif);"></div>
        </div>
    </div>
    <br>
    <div class="TableContainer">
        <div class="CaptionContainer">
            <div class="CaptionInnerContainer">
                <div class="Text">My Bids</div>
            </div>
        </div>
        <table class="Table3" cellpadding="0" cellspacing="0">
            <tbody><tr><td><div class="InnerTableContainer">
                <table style="width:100%;"><tbody>
                    <tr><td><div class="TableContentContainer">
                        <table class="TableContent" width="100%" style="border:1px solid #faf0d7;">
                            <tbody>
                                <tr class="Odd">
                                    <td class="LabelV">Name</td>
                                    <td class="LabelV">End</td>
                                    <td class="LabelV">Status</td>
                                    <td class="LabelV">My Bid</td>
                                    <td class="LabelV">Options</td>
                                </tr>
    HTML;

    $getBidsbyAccount = $db->query("SELECT id, account_id, auction_id, bid, date FROM myaac_charbazaar_bid WHERE account_id = {$account_logged->getId()} ORDER BY date DESC")->fetchAll();
    $i_bg = 0;

    foreach ($getBidsbyAccount as $BidbyAccount) {
        $i_bg++;
        $getAuctionbyBid = $db->query("SELECT id, account_old, account_new, player_id, price, date_end, date_start, bid_account, bid_price, status FROM myaac_charbazaar WHERE id = {$BidbyAccount['auction_id']}")->fetch();
        $getCharacterbyAccount = $db->query("SELECT id, name, level FROM players WHERE id = {$getAuctionbyBid['player_id']}")->fetch();

        $Hoje = date('Y-m-d H:i:s');
        $End = $getAuctionbyBid['date_end'];

        if ($getAuctionbyBid['status'] == 1 && $getAuctionbyBid['account_new'] == $account_logged->getId()) {
            $bg_DateEnd = (strtotime($End) > strtotime($Hoje)) ? '' : 'green';
            $status_icon = "{$template_path}/images/premiumfeatures/icon_yes.png";
        } elseif ($getAuctionbyBid['status'] == 1 && $getAuctionbyBid['account_new'] != $account_logged->getId()) {
            $bg_DateEnd = (strtotime($End) > strtotime($Hoje)) ? '' : 'orange';
            $status_icon = "{$template_path}/images/premiumfeatures/icon_no.png";
        } elseif ($getAuctionbyBid['status'] == 2) {
            $bg_DateEnd = (strtotime($End) > strtotime($Hoje)) ? '' : 'red';
            $status_icon = "{$template_path}/images/premiumfeatures/icon_no.png";
        }

        echo "<tr bgcolor='" . getStyle($i_bg) . "'>";
        echo "<td style='color:{$bg_DateEnd};'>{$getCharacterbyAccount['name']}</td>";
        echo "<td style='color:{$bg_DateEnd};'>" . date('d M Y', strtotime($End)) . "</td>";
        echo "<td style='color:{$bg_DateEnd};'>";
        if ($getAuctionbyBid['status'] == 0) {
            echo "Waiting";
        } else {
            echo "<img src='{$status_icon}'>";
        }
        echo "</td>";
        echo "<td style='color:{$bg_DateEnd};'>" . number_format($BidbyAccount['bid'], 0, ',', ',') . " <img src='{$template_path}/images/account/icon-tibiacointrusted.png' class='VSCCoinImages' title='Transferable Tibia Coins'></td>";

        if (strtotime($End) > strtotime($Hoje)) {
            echo "<td><a href='?subtopic=currentcharactertrades&details={$getAuctionbyBid['id']}'><div class='BigButton' style='background-image:url({$template_path}/images/global/buttons/sbutton_green.gif)'>
                    <div onmouseover='MouseOverBigButton(this);' onmouseout='MouseOutBigButton(this);'>
                        <div class='BigButtonOver' style='background-image: url({$template_path}/images/global/buttons/sbutton_green_over.gif); visibility: hidden;'></div>
                        <input name='auction_confirm' class='BigButtonText' type='button' value='Access'>
                    </div>
                </div></a></td>";
        } else {
            echo "<td><a href='?subtopic=pastcharactertrades&details={$getAuctionbyBid['id']}'><div class='BigButton' style='background-image:url({$template_path}/images/global/buttons/sbutton_red.gif)'>
                    <div onmouseover='MouseOverBigButton(this);' onmouseout='MouseOutBigButton(this);'>
                        <div class='BigButtonOver' style='background-image: url({$template_path}/images/global/buttons/sbutton_red_over.gif); visibility: hidden;'></div>
                        <input name='auction_confirm' class='BigButtonText' type='button' value='Finished'>
                    </div>
                </div></a></td>";
        }

        echo "</tr>";
    }

    echo "</tbody></table></div></td></tr></tbody></table></div></td></tr></tbody></table></div>";
}
?>
