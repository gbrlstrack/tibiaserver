<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(($argv[1]??'')!=='--report'){fwrite(STDERR,"Usage: PAYMENT_CONFIG_FILE=/private/payments.php php payments/bin/operations.php --report\n");exit(2);}
require dirname(__DIR__).'/bootstrap.php';
try {
    $options=\Crystal\Payments\Runtime::config();
    $actor=$options['campaign_admin_account_id']??null;
    if(!is_int($actor)||$actor<=0)throw new DomainException('campaign_admin_forbidden');
    $report=(new \Crystal\Payments\CampaignOperations(\Crystal\Payments\Runtime::database($options),$options))->report($actor);
    echo json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch(Throwable $error){fwrite(STDERR,"payment_operations_unavailable\n");exit(1);}
