<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/bootstrap.php';
$mode=$argv[1]??'';
if (!in_array($mode,['backup','audit','all','status','prune'],true) || (($argv[2]??'')!=='--run')) {
    fwrite(STDERR,"Usage: PAYMENT_CONFIG_FILE=/private/payments.php php payments/bin/archive.php backup|audit|all|status|prune --run\n");exit(2);
}
$started=hrtime(true);
try {
    $config=\Crystal\Payments\Runtime::config();
    $db=\Crystal\Payments\Runtime::database($config);
    $archive=new \Crystal\Payments\CampaignArchive($db,$config);
    $result=match($mode) {
        'backup'=>$archive->backup(), 'audit'=>$archive->exportAudit(), 'status'=>$archive->status(), 'prune'=>$archive->prune(),
        'all'=>['backup'=>$archive->backup(),'audit'=>$archive->exportAudit(),'retention'=>$archive->prune()],
    };
    fwrite(STDOUT,json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n");
} catch (\Throwable $error) {
    if(isset($db,$config) && !$db->inTransaction()) {
        try {(new \Crystal\Payments\CampaignAudit($db,$config['environment']))->attempt('archive',bin2hex(random_bytes(16)),'failed','archive_failure',(int)((hrtime(true)-$started)/1000000));}
        catch (\Throwable $unavailable) { /* The CLI still reports failure if the database is unavailable. */ }
    }
    // Never print PDO/process exceptions: infrastructure or credentials may be present.
    fwrite(STDERR,"Local archive operation failed. No restore validation is implied; inspect private configuration and storage.\n");exit(1);
}
