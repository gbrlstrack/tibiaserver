<?php
$twig = require __DIR__ . '/../fixture/eclipse/bootstrap.php';

function bazaarCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$result = $twig->render('eclipse/pages/bazaar/result.html.twig',['heading'=>'Lance inválido','message'=>'Necessário: 400 coins.','kind'=>'error','actionHref'=>'?subtopic=currentcharactertrades']);
bazaarCheck(str_contains($result,'Lance inválido') && str_contains($result,'Necessário: 400 coins.') && str_contains($result,'?subtopic=currentcharactertrades'),'Bazaar result heading, error or action lost');
$escapedResult = $twig->render('eclipse/pages/bazaar/result.html.twig',['message'=>'<script>alert(1)</script>']);
bazaarCheck(!str_contains($escapedResult,'<script>') && str_contains($escapedResult,'&lt;script&gt;'),'Result message must stay escaped');
echo "PASS E02 bid validation result and escaped message\n";
$created = $twig->render('eclipse/pages/bazaar/result.html.twig', [
    'heading' => 'Leilão criado',
    'message' => 'Seu leilão foi criado com sucesso.',
    'kind' => 'success',
    'actionHref' => '?subtopic=currentcharactertrades&details=35',
    'actionLabel' => 'Ver leilão',
]);
bazaarCheck(str_contains($created, 'ec-alert--success') && str_contains($created, 'currentcharactertrades&amp;details=35') && str_contains($created, 'Ver leilão'), 'Creation result lost its auction link');
echo "PASS E09 successful creation result links to the new auction\n";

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

$personalRows = [
    ['id'=>35,'name'=>'Meu personagem','start'=>1700000000,'end'=>1900000000,'bid'=>'350','status'=>'Aberto','href'=>'?subtopic=currentcharactertrades&details=35','canCancel'=>true],
    ['id'=>36,'name'=>'Leilão passado','start'=>1700000000,'end'=>1800000000,'bid'=>'700','status'=>'Encerrado','href'=>'?subtopic=pastcharactertrades&details=36','canCancel'=>false],
];
$personal = $twig->render('eclipse/pages/bazaar/personal-auctions.html.twig',['rows'=>$personalRows,'viewerLogged'=>true,'mode'=>'auctions']);
bazaarCheck(str_contains($personal,'name="auction_cancel_id" value="35"') && !str_contains($personal,'name="auction_cancel_id" value="36"'),'Cancel eligibility changed');
bazaarCheck(str_contains($personal,'action="?subtopic=owncharactertrades&amp;action=cancel"') && str_contains($personal,'data-ec-confirm='),'Cancel action or confirmation lost');
$personalGuest = $twig->render('eclipse/pages/bazaar/personal-auctions.html.twig',['rows'=>$personalRows,'viewerLogged'=>false,'mode'=>'auctions']);
bazaarCheck(!str_contains($personalGuest,'Meu personagem') && str_contains($personalGuest,'Entrar'),'Personal auctions exposed to a guest');
echo "PASS E04 personal auctions, guest state and cancellation POST\n";

$bidRows = [array_replace($personalRows[0],['status'=>'Vencedor','canCancel'=>false])];
$ownBids = $twig->render('eclipse/pages/bazaar/personal-auctions.html.twig',['rows'=>$bidRows,'viewerLogged'=>true,'mode'=>'bids']);
bazaarCheck(str_contains($ownBids,'Meus lances') && str_contains($ownBids,'Vencedor') && str_contains($ownBids,'350 coins transferíveis'),'Personal bid or outcome lost');
bazaarCheck(!str_contains($ownBids,'auction_cancel_id'),'Bid owner received seller cancellation control');
echo "PASS E05 personal bids and winning state without seller action\n";

$step1 = $twig->render('eclipse/pages/bazaar/create-step1.html.twig',['choices'=>[['value'=>5,'label'=>'Meu personagem | Level 100']]]);
bazaarCheck(str_contains($step1,'name="auction_character"') && str_contains($step1,'value="5"') && str_contains($step1,'name="auction_submit" value="Next"'),'Auction selection POST changed');
bazaarCheck(str_contains($step1,'step=2') && str_contains($step1,'aria-current="step"'),'Auction selection route or step lost');
echo "PASS E06 character selection and next-step POST\n";

$checkFixture = ['character'=>['id'=>5,'name'=>'Teste'],'canContinue'=>true,'checks'=>[['label'=>'Offline','result'=>'<span>Aprovado</span>']]];
$step2 = $twig->render('eclipse/pages/bazaar/create-step2.html.twig',$checkFixture);
bazaarCheck(str_contains($step2,'name="auction_character" value="5"') && str_contains($step2,'step=3') && !str_contains($step2,' disabled'),'Eligible character lost continuation');
$blocked = $twig->render('eclipse/pages/bazaar/create-step2.html.twig',array_replace($checkFixture,['canContinue'=>false]));
bazaarCheck(str_contains($blocked,' disabled') && str_contains($blocked,'atender a todos os requisitos'),'Failed eligibility did not disable continuation');
echo "PASS E07 eligibility results and disabled continuation\n";

$wizardCharacter = $detail['character'] + ['id'=>5,'maglevel'=>10];
foreach (['axe','club','dist','fishing','fist','shielding','sword'] as $skill) {
    $wizardCharacter['skill_'.$skill] = 20;
    $wizardCharacter['skill_'.$skill.'_tries'] = 30;
}
$wizard = ['character'=>$wizardCharacter,'vocation'=>'Knight','sex'=>'Female','premium'=>'Free Account','magicPercent'=>20];
$step3 = $twig->render('eclipse/pages/bazaar/create-step3.html.twig',$wizard);
bazaarCheck(str_contains($step3,'name="auction_price"') && str_contains($step3,'name="auction_days"') && str_contains($step3,'max="28"') && str_contains($step3,'step=4'),'Auction configuration constraints or target changed');
echo "PASS E08 auction configuration fields and duration limit\n";

$review = $wizard + ['price'=>350,'days'=>7,'taxPercent'=>12,'taxAmount'=>'42','netPrice'=>'308','startDate'=>'10 Nov 2026','endDate'=>'17 Nov 2026'];
$step4 = $twig->render('eclipse/pages/bazaar/create-step4.html.twig',$review);
bazaarCheck(str_contains($step4,'name="auction_price" value="350"') && str_contains($step4,'name="auction_days" value="7"') && str_contains($step4,'name="auction_character" value="5"') && str_contains($step4,'name="auction_confirm" value="Confirm"'),'Auction review hidden fields lost');
bazaarCheck(str_contains($step4,'42 coins transferíveis') && str_contains($step4,'308 coins transferíveis') && str_contains($step4,'step=5'),'Review values or final POST target changed');
echo "PASS E09 review amounts and final confirmation POST\n";

$balance = $twig->render('eclipse/pages/bazaar/coins-balance.html.twig',['coins'=>540,'transferable'=>0]);
bazaarCheck(str_contains($balance,'540') && str_contains($balance,'Coins transferíveis') && str_contains($balance,'>0<'),'Transferable zero balance lost');
echo "PASS E10 balances retain separate coin types and zero value\n";

$bidReview = ['auction'=>$detail['auction'],'character'=>$detail['character'],'vocation'=>'Knight','sex'=>'Female','coins'=>1000,'transferable'=>900,'bid'=>400,'bidFee'=>10,'validPrice'=>true,'validCoins'=>true];
$reviewPage = $twig->render('eclipse/pages/bazaar/bid-review.html.twig',$bidReview);
bazaarCheck(str_contains($reviewPage,'name="bid_iden" value="35"') && str_contains($reviewPage,'name="bid_max" value="400"') && str_contains($reviewPage,'name="bid_confirm" value="Submit Bid"'),'Bid final POST contract lost');
$invalidBid = $twig->render('eclipse/pages/bazaar/bid-review.html.twig',array_replace($bidReview,['validCoins'=>false]));
bazaarCheck(!str_contains($invalidBid,'name="bid_confirm"') && str_contains($invalidBid,'insuficiente'),'Invalid bid received final submit control');
echo "PASS E02 bid review and insufficient balance state\n";
