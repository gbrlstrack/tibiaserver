<?php
$twig=require __DIR__.'/../fixture/eclipse/bootstrap.php';
$eclipseFixtureConfig['characters']=['deleted'=>false];
$config=['lua'=>['serverName'=>'StrackOT'],'characters'=>['balance'=>true,'outfit'=>true,'equipment'=>true,'skills'=>true],'signature_enabled'=>false,'account_country'=>true,'online_outfit'=>true,'team_display_outfit'=>true,'team_display_status'=>true,'team_display_lastlogin'=>true,'team_display_world'=>true,'towns'=>[1=>'Thais']];
$twig->addGlobal('config',$config);
$twig->addFunction(new Twig\TwigFunction('getStyle',fn($n)=>$n%2?'#222':'#111'));
$twig->addFunction(new Twig\TwigFunction('getPlayerLink',fn($name,$full=true)=>$full?'<a href="?characters/'.rawurlencode($name).'">'.htmlspecialchars($name).'</a>':'?characters/'.rawurlencode($name)));
$twig->addFunction(new Twig\TwigFunction('getWorldType',fn($n)=>'Open PvP'));
$twig->addFunction(new Twig\TwigFunction('hook',fn($n)=>''));
function check($condition,$message){if(!$condition)throw new RuntimeException($message);}
$search=$twig->render('characters.form.html.twig',['link'=>'?subtopic=characters','autofocus'=>true]);
check(str_contains($search,'name="name"')&&str_contains($search,'maxlength="29"')&&str_contains($search,'method="post"'),'Search contract lost');
check(str_contains($search,'autofocus'),'Search autofocus lost');
$eclipseFixtureConfig['eclipse_enabled']=false;
check(str_contains($twig->render('characters.form.html.twig',['link'=>'?characters','autofocus'=>false]),'TableContainer'),'Search legacy fallback missing');
$eclipseFixtureConfig['eclipse_enabled']=true;
echo "PASS B01 search contract and legacy fallback\n";
