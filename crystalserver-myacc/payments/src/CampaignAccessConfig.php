<?php
declare(strict_types=1);
namespace Crystal\Payments;
use PDO;

/** CLI support: bind the administrator to a verified account ID, never to session email. */
final class CampaignAccessConfig
{
    public static function bind(PDO $db,string $path,string $email,string $expectedHash): array
    {
        if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new \DomainException('invalid_admin_email');
        $q=$db->prepare('SELECT id FROM accounts WHERE email=? LIMIT 2');$q->execute([$email]);
        $ids=$q->fetchAll(PDO::FETCH_COLUMN);
        if(count($ids)!==1)throw new \DomainException(count($ids)?'admin_email_ambiguous':'admin_account_not_found');
        $id=(int)$ids[0];
        return self::save($path,$id,$expectedHash);
    }
    private static function literal(string $source): bool
    {
        $returns=0;
        foreach(token_get_all($source)as $token){
            if(is_string($token)){if(!str_contains('[](),;=+-',$token))return false;continue;}
            [$kind,$text]=$token;
            if($kind===T_RETURN){++$returns;continue;}
            if($kind===T_STRING){if(!in_array(strtolower($text),['true','false','null','strict_types'],true))return false;continue;}
            if($kind===T_INLINE_HTML){if(trim($text)!=='')return false;continue;}
            if(!in_array($kind,[T_OPEN_TAG,T_CLOSE_TAG,T_WHITESPACE,T_COMMENT,T_DOC_COMMENT,T_ARRAY,T_CONSTANT_ENCAPSED_STRING,T_LNUMBER,T_DNUMBER,T_DOUBLE_ARROW,T_DECLARE],true))return false;
        }
        return $returns===1;
    }
    private static function serializable(mixed $value,int $depth=0): bool
    {
        if($depth>10)return false;
        if(is_array($value)){foreach($value as $item)if(!self::serializable($item,$depth+1))return false;return true;}
        return $value===null||is_string($value)||is_int($value)||is_bool($value)||(is_float($value)&&is_finite($value));
    }
    private static function write($handle,string $contents): void
    {
        if(!rewind($handle))throw new \RuntimeException('config_write_failed');
        $offset=0;$length=strlen($contents);
        while($offset<$length){$written=fwrite($handle,substr($contents,$offset));if(!$written)throw new \RuntimeException('config_write_failed');$offset+=$written;}
        if(!ftruncate($handle,$length)||!fflush($handle)||(function_exists('fsync')&&!fsync($handle)))throw new \RuntimeException('config_write_failed');
    }
    public static function save(string $path,int $accountId,string $expectedHash): array
    {
        if($accountId<=0||$accountId>4294967295)throw new \DomainException('invalid_admin_id');
        $real=realpath($path);$webroot=realpath(dirname(__DIR__,2));
        if(!$real||!is_file($real)||($webroot&&($real===$webroot||str_starts_with($real,$webroot.'/'))))throw new \DomainException('payment_config_invalid');
        clearstatcache(true,$real);
        if((fileperms($real)&0007)!==0)throw new \DomainException('private_config_required');
        if(function_exists('posix_geteuid')&&posix_geteuid()!==0&&fileowner($real)!==posix_geteuid())throw new \DomainException('config_owner_required');
        $handle=fopen($real,'r+');if(!$handle)throw new \RuntimeException('config_unwritable');
        try{
            if(!flock($handle,LOCK_EX))throw new \RuntimeException('config_lock_failed');
            $source=stream_get_contents($handle);
            if(!is_string($source)||!hash_equals($expectedHash,hash('sha256',$source)))throw new \DomainException('configuration_changed');
            if(!self::literal($source))throw new \DomainException('configuration_requires_manual_edit');
            if(function_exists('opcache_invalidate'))opcache_invalidate($real,true);
            $config=require $real;
            if(!is_array($config)||!self::serializable($config))throw new \DomainException('configuration_requires_manual_edit');
            if(($config['campaign_admin_account_id']??null)===$accountId)return ['account_id'=>$accountId,'changed'=>false,'backup'=>null];
            $backup=$real.'.campaign-admin-backup-'.gmdate('YmdHis').'-'.bin2hex(random_bytes(4));
            $old=umask(0077);
            try{$copy=fopen($backup,'xb');}finally{umask($old);}
            if(!$copy)throw new \RuntimeException('config_backup_failed');
            try{if(!chmod($backup,0600))throw new \RuntimeException('config_backup_failed');self::write($copy,$source);}finally{fclose($copy);}
            $config['campaign_admin_account_id']=$accountId;
            $updated="<?php\n// Private payment configuration. Do not publish or commit.\nreturn ".var_export($config,true).";\n";
            // Keep the original inode/mode/ACL so the PHP service retains access.
            // Runtime::config holds a shared lock while loading this same file.
            try{self::write($handle,$updated);}catch(\Throwable $error){self::write($handle,$source);throw $error;}
            if(function_exists('opcache_invalidate'))opcache_invalidate($real,true);
            return ['account_id'=>$accountId,'changed'=>true,'backup'=>$backup];
        }finally{flock($handle,LOCK_UN);fclose($handle);}
    }

    /** Only publishes campaigns_enabled=true; callback owns DB preparation and locking. */
    public static function enableCampaigns(string $path,int $accountId,string $expectedHash,callable $work): array
    {
        $real=realpath($path);$webroot=realpath(dirname(__DIR__,2));
        if(!$real||!is_file($real)||($webroot&&($real===$webroot||str_starts_with($real,$webroot.'/'))))throw new \DomainException('payment_config_invalid');
        clearstatcache(true,$real);
        if((fileperms($real)&0007)!==0)throw new \DomainException('private_config_required');
        if(function_exists('posix_geteuid')&&posix_geteuid()!==0&&fileowner($real)!==posix_geteuid())throw new \DomainException('config_owner_required');
        $handle=fopen($real,'r+');if(!$handle)throw new \RuntimeException('config_unwritable');
        $published=false;$changed=false;$backup=null;$source='';
        try{
            if(!flock($handle,LOCK_EX))throw new \RuntimeException('config_lock_failed');
            $stat=fstat($handle);$current=stat($real);
            if(!$stat||!$current||$stat['ino']!==$current['ino']||$stat['dev']!==$current['dev'])throw new \DomainException('configuration_changed');
            $source=stream_get_contents($handle);
            if(!is_string($source)||!hash_equals($expectedHash,hash('sha256',$source)))throw new \DomainException('configuration_changed');
            if(!self::literal($source))throw new \DomainException('configuration_requires_manual_edit');
            if(function_exists('opcache_invalidate'))opcache_invalidate($real,true);
            $config=require $real;
            if(!is_array($config)||!self::serializable($config))throw new \DomainException('configuration_requires_manual_edit');
            if($accountId<=0||($config['campaign_admin_account_id']??null)!==$accountId)throw new \DomainException('campaign_admin_forbidden');
            if(!is_bool($config['campaigns_enabled']??false))throw new \DomainException('invalid_configuration');
            $changed=($config['campaigns_enabled']??false)!==true;
            if($changed){
                $backup=$real.'.campaign-activation-backup-'.gmdate('YmdHis').'-'.bin2hex(random_bytes(4));
                $old=umask(0077);try{$copy=fopen($backup,'xb');}finally{umask($old);}
                if(!$copy)throw new \RuntimeException('config_backup_failed');
                try{if(!chmod($backup,0600))throw new \RuntimeException('config_backup_failed');self::write($copy,$source);}finally{fclose($copy);}
            }
            $updated=$config;$updated['campaigns_enabled']=true;
            $contents="<?php\n// Private payment configuration. Do not publish or commit.\nreturn ".var_export($updated,true).";\n";
            $publish=static function() use($handle,$real,$stat,$contents,$changed,&$published):void{
                if($published)throw new \LogicException('configuration_already_published');
                clearstatcache(true,$real);$current=stat($real);
                if(!$current||$current['ino']!==$stat['ino']||$current['dev']!==$stat['dev'])throw new \DomainException('configuration_changed');
                // Mark before writing so even a partial write is restored by the catch below.
                $published=true;
                if($changed)self::write($handle,$contents);
                if(function_exists('opcache_invalidate'))opcache_invalidate($real,true);
            };
            $result=$work($config,$publish);
            if(!$published)throw new \LogicException('configuration_not_published');
            return ['changed'=>$changed,'backup'=>$backup,'configuration_sha256'=>hash('sha256',$changed?$contents:$source),'result'=>$result];
        }catch(\Throwable $error){
            if($published&&$changed){
                self::write($handle,$source);
                if(function_exists('opcache_invalidate'))opcache_invalidate($real,true);
            }
            throw $error;
        }finally{flock($handle,LOCK_UN);fclose($handle);}
    }
}
