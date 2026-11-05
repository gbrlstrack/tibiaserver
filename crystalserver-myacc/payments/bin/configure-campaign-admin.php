<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
$email=$argv[1]??'';
if(!is_string($email)||!filter_var($email,FILTER_VALIDATE_EMAIL)){fwrite(STDERR,"Uso: php payments/bin/configure-campaign-admin.php email-da-conta\n");exit(2);}
if(!getenv('PAYMENT_CONFIG_FILE'))putenv('PAYMENT_CONFIG_FILE=/home/tibiaserver/payments.php');
try{
    $path=realpath((string)getenv('PAYMENT_CONFIG_FILE'));if(!$path)throw new DomainException('payment_config_invalid');
    $hash=hash_file('sha256',$path);
    $config=\Crystal\Payments\Runtime::config();
    if(!is_string($hash)||!hash_equals($hash,hash_file('sha256',$path)))throw new DomainException('configuration_changed');
    $db=\Crystal\Payments\Runtime::database($config);
    $result=\Crystal\Payments\CampaignAccessConfig::bind($db,$path,$email,$hash);
    echo 'Strack, acesso às campanhas e à revisão vinculado à conta ID ',(int)$result['account_id'],'.',PHP_EOL;
    echo 'Campanhas e vendas mantêm a configuração anterior; nenhuma migração foi aplicada.',PHP_EOL;
    if($result['backup'])echo 'Cópia privada da configuração anterior: ',$result['backup'],PHP_EOL;
    $table=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='myaac_payment_schema'")->fetchColumn();
    $version=$table?(int)$db->query('SELECT MAX(version) FROM myaac_payment_schema')->fetchColumn():0;
    echo $version>=3?'Recarregue o painel.':'A conta está autorizada, mas o schema de campanhas ainda precisa ser instalado após a homologação.',PHP_EOL;
}catch(Throwable $error){
    $messages=['admin_account_not_found'=>'Nenhuma conta corresponde a esse e-mail no banco configurado.','admin_email_ambiguous'=>'Mais de uma conta usa esse e-mail; informe o ID correto antes de configurar.',
        'configuration_changed'=>'A configuração mudou durante a consulta. Execute novamente.','configuration_requires_manual_edit'=>'A configuração contém código não serializável e precisa de edição manual.',
        'private_config_required'=>'A configuração privada está legível por outros usuários. Corrija as permissões antes de continuar.','config_owner_required'=>'Execute como o proprietário da configuração privada.'];
    fwrite(STDERR,'Strack, '.($messages[$error->getMessage()]??'não foi possível configurar o acesso. Confira a conexão ao banco e as permissões do arquivo privado.').PHP_EOL);exit(1);
}
