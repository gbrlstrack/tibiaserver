<?php
$twig = require __DIR__ . '/../fixture/eclipse/bootstrap.php';

function bazaarCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$auction = [
    'id'=>35, 'detailsUrl'=>'?subtopic=currentcharactertrades&details=35',
    'name'=>'Personagem A', 'level'=>120, 'vocation'=>'Knight', 'sex'=>'Female', 'world'=>'StrackOT',
    'outfit'=>'', 'equipment'=>array_fill(1,10,'<span>Item</span>'), 'soul'=>100, 'capacity'=>500,
    'start'=>1700000000, 'end'=>1900000000, 'countdown'=>true, 'price'=>'350', 'ownBid'=>'400',
    'isNew'=>true, 'ownAuction'=>false, 'canViewByPost'=>true, 'status'=>null,
];
$current = $twig->render('eclipse/pages/bazaar/auction-list.html.twig', ['cards'=>[$auction], 'history'=>false, 'viewerLogged'=>true]);
bazaarCheck(str_contains($current,'name="auction_iden" value="35"') && str_contains($current,'name="auction_confirm" value="View Details"'),'Auction details POST changed');
bazaarCheck(str_contains($current,'data-ec-bazaar-deadline="1900000000"') && str_contains($current,'400 coins transferíveis'),'Deadline or viewer bid lost');
$guest = $twig->render('eclipse/pages/bazaar/auction-list.html.twig', ['cards'=>[array_replace($auction,['ownBid'=>null,'canViewByPost'=>false])], 'history'=>false, 'viewerLogged'=>false]);
bazaarCheck(str_contains($guest,'Entrar') && !str_contains($guest,'name="auction_iden"') && !str_contains($guest,'400 coins transferíveis'),'Guest view exposed private bid or form');
$empty = $twig->render('eclipse/pages/bazaar/auction-list.html.twig', ['cards'=>[], 'history'=>false, 'viewerLogged'=>false]);
bazaarCheck(str_contains($empty,'Sem leilões disponíveis') && str_contains($empty,'Criar leilão'),'Auction empty state lost');
echo "PASS E01 active auctions, guest visibility, details POST and empty list\n";

$finished = array_replace($auction,['status'=>'Encerrado','countdown'=>false,'canViewByPost'=>false,'price'=>'700','ownAuction'=>true]);
$cancelled = array_replace($finished,['id'=>36,'status'=>'Cancelado','ownAuction'=>false]);
$history = $twig->render('eclipse/pages/bazaar/auction-list.html.twig', ['cards'=>[$finished,$cancelled], 'history'=>true, 'viewerLogged'=>true]);
bazaarCheck(str_contains($history,'Lance vencedor') && str_contains($history,'Encerrado') && str_contains($history,'Cancelado') && str_contains($history,'Meu leilão'),'Auction history lost state or winning bid');
bazaarCheck(!str_contains($history,'data-ec-bazaar-deadline') && !str_contains($history,'name="auction_confirm"'),'History exposed an active auction control');
echo "PASS E03 finished and cancelled history without active auction controls\n";

$detail = [
    'auction'=>['id'=>35,'price'=>350,'bid_price'=>700,'date_start'=>1700000000,'date_end'=>1900000000,'status'=>0],
    'character'=>['name'=>'Teste','level'=>120,'health'=>100,'healthmax'=>200,'mana'=>40,'manamax'=>80,'cap'=>500,'soul'=>100,'created'=>1700000000,'experience'=>8500000,'balance'=>1000],
    'vocation'=>'Knight','sex'=>'Female','outfit'=>'','equipment'=>$auction['equipment'],
    'history'=>false,'countdown'=>true,'ownBid'=>400,'canBid'=>true,'ownAuction'=>false,
    'blessings'=>0,'twist'=>'no','charmPoints'=>2,'charmUsedPoints'=>0,'charmExpansion'=>'no',
    'skills'=>[['label'=>'Sword Fighting','level'=>100,'percent'=>50]],
    'charms'=>[['name'=>'Wound','available'=>true]],'quests'=>['Quest secreta'=>false,'Quest feita'=>true],
    'backUrl'=>'?subtopic=currentcharactertrades',
];
$detailPage = $twig->render('eclipse/pages/bazaar/auction-details.html.twig',$detail);
bazaarCheck(str_contains($detailPage,'name="maxbid"') && str_contains($detailPage,'action="?subtopic=currentcharactertrades&amp;action=bid"') && str_contains($detailPage,'name="auction_iden" value="35"'),'Auction bid form contract lost');
bazaarCheck(str_contains($detailPage,'Quest feita') && !str_contains($detailPage,'Quest secreta') && str_contains($detailPage,'Sword Fighting'),'Auction details lost completed quest filter or skill');
$ownDetail = $twig->render('eclipse/pages/bazaar/auction-details.html.twig',array_replace($detail,['canBid'=>false,'ownAuction'=>true]));
bazaarCheck(!str_contains($ownDetail,'name="maxbid"') && str_contains($ownDetail,'Meu leilão'),'Owner received a bid field');
echo "PASS E02 auction details, bid POST, owner state and completed quests\n";
