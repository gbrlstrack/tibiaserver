<?php
declare(strict_types=1);
namespace Crystal\Payments;

use PDO;

/** Private local artifacts only. A dump/hash is not proof of a successful restore. */
final class CampaignArchive
{
    public const DEFAULT_ROOT = '/home/tibiaserver/payment-campaign-artifacts';
    private string $root;
    private string $environment;
    public function __construct(private PDO $db, private array $options)
    {
        $this->environment = $options['environment'] ?? '';
        if (!in_array($this->environment, ['test','production'], true)) throw new \DomainException('invalid_configuration');
        $root = $options['archive_root'] ?? self::DEFAULT_ROOT;
        if (!is_string($root) || !str_starts_with($root,'/') || str_contains($root,"\0") || preg_match('~(?:^|/)\.\.?(/|$)~',$root)) throw new \DomainException('archive_path_unsafe');
        $root = rtrim($root,'/');
        if (substr_count($root,'/') < 2) throw new \DomainException('archive_path_unsafe');
        $webroot = realpath(dirname(__DIR__,2));
        $current = '';
        foreach (explode('/',ltrim($root,'/')) as $part) {
            if ($part==='') throw new \DomainException('archive_path_unsafe');
            $current .= '/'.$part;
            if (is_link($current)) throw new \DomainException('archive_path_unsafe');
        }
        if ($webroot && ($root === $webroot || str_starts_with($root,$webroot.'/'))) throw new \DomainException('archive_inside_webroot');
        $this->root=$root;
    }

    private function privateDirectory(string $path): void
    {
        if (is_link($path)) throw new \DomainException('archive_path_unsafe');
        if (!file_exists($path)) {
            $parent=dirname($path);
            if (!is_dir($parent)) $this->privateDirectory($parent);
            $old=umask(0077);
            try { if (!mkdir($path,0700) && !is_dir($path)) throw new \RuntimeException('archive_directory_failed'); }
            finally { umask($old); }
        }
        clearstatcache(true,$path);
        if (!is_dir($path) || (fileperms($path)&0777)!==0700 || (function_exists('posix_geteuid') && fileowner($path)!==posix_geteuid())) throw new \DomainException('archive_permissions_unsafe');
    }

    private function locked(callable $work): mixed
    {
        $this->privateDirectory($this->root);
        $lockPath=$this->root.'/.archive.lock';
        if (is_link($lockPath)) throw new \DomainException('archive_path_unsafe');
        $old=umask(0077);
        try { $handle=fopen($lockPath,'c'); } finally { umask($old); }
        if (!$handle || !flock($handle,LOCK_EX)) throw new \RuntimeException('archive_lock_failed');
        try { return $work(); }
        finally { flock($handle,LOCK_UN); fclose($handle); }
    }

    private function stage(string $collection): array
    {
        $path=$this->root.'/'.$collection;
        $this->privateDirectory($path);
        $id=gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(8));
        $stage=$path.'/.partial-'.$id;
        $this->privateDirectory($stage);
        return [$stage,$path.'/'.$id,$id];
    }

    private function write(string $path,string $contents): void
    {
        $old=umask(0077);
        try { $handle=fopen($path,'xb'); } finally { umask($old); }
        if (!$handle) throw new \RuntimeException('archive_write_failed');
        try {
            $offset=0;$size=strlen($contents);
            while ($offset<$size) {
                $written=fwrite($handle,substr($contents,$offset));
                if (!$written) throw new \RuntimeException('archive_write_failed');
                $offset+=$written;
            }
            if (!fflush($handle) || (function_exists('fsync') && !fsync($handle))) throw new \RuntimeException('archive_write_failed');
        } finally { fclose($handle); }
    }

    private function removeStage(string $path): void
    {
        // Only our fresh flat staging directory; never recursively follow paths.
        foreach (glob($path.'/*') ?: [] as $file) if (is_file($file) && !is_link($file)) unlink($file);
        if (is_dir($path)) rmdir($path);
    }

    private function publish(string $stage,string $final,string $id,string $kind,string $file,array $extra=[]): array
    {
        $artifact=$stage.'/'.$file;
        clearstatcache(true,$artifact);
        $size=filesize($artifact);$hash=hash_file('sha256',$artifact);
        if ($size===false || $hash===false) throw new \RuntimeException('archive_verify_failed');
        $manifest=['format'=>1,'id'=>$id,'kind'=>$kind,'environment'=>$this->environment,'created_at'=>gmdate('c'),'created_at_unix'=>time(),
            'files'=>[['path'=>$file,'bytes'=>$size,'sha256'=>$hash]],'restore_status'=>'not_verified']+$extra;
        $this->write($stage.'/manifest.json',json_encode($manifest,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n");
        if (file_exists($final) || !rename($stage,$final)) throw new \RuntimeException('archive_publish_failed');
        return $manifest+['path'=>$final];
    }

    /** No user-controlled executable or shell. Credentials live only in a private defaults file. */
    private function databaseConfig(): array
    {
        $dsn=$this->options['db_dsn']??'';
        if (!is_string($dsn) || !str_starts_with($dsn,'mysql:')) throw new \DomainException('archive_database_invalid');
        $parts=[];
        foreach (explode(';',substr($dsn,6)) as $segment) {
            if ($segment==='') continue;
            $pair=explode('=',$segment,2);
            if (count($pair)!==2 || isset($parts[$pair[0]]) || !in_array($pair[0],['host','port','unix_socket','dbname','charset'],true) || preg_match('/[\r\n\x00]/',$pair[1])) throw new \DomainException('archive_database_invalid');
            $parts[$pair[0]]=$pair[1];
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/D',$parts['dbname']??'') || (!isset($parts['host']) && !isset($parts['unix_socket'])) || (isset($parts['host'],$parts['unix_socket'])) || (isset($parts['port']) && (!preg_match('/^[0-9]{1,5}$/D',$parts['port']) || (int)$parts['port']<1 || (int)$parts['port']>65535))) throw new \DomainException('archive_database_invalid');
        if (($parts['host']??null)==='localhost') {
            // PDO uses a Unix socket for localhost; pin the same server's socket instead of switching to TCP.
            $socket=$this->db->query('SELECT @@socket')->fetchColumn();
            if (!is_string($socket) || !str_starts_with($socket,'/') || preg_match('/[\r\n\x00]/',$socket)) throw new \DomainException('archive_database_invalid');
            unset($parts['host'],$parts['port']);$parts['unix_socket']=$socket;
        }
        if (isset($parts['host']) && (!isset($parts['port']) || $parts['host']==='')) throw new \DomainException('archive_database_invalid');
        if (isset($parts['unix_socket']) && !str_starts_with($parts['unix_socket'],'/')) throw new \DomainException('archive_database_invalid');
        if (($this->db->query('SELECT DATABASE()')->fetchColumn())!==$parts['dbname']) throw new \DomainException('archive_database_mismatch');
        foreach (['db_user','db_password'] as $key) if (!is_string($this->options[$key]??null) || preg_match('/[\r\n\x00]/',$this->options[$key])) throw new \DomainException('archive_database_invalid');
        $quote=static fn(string $value): string => '"'.str_replace(['\\','"'],['\\\\','\\"'],$value).'"';
        $lines=['[client]','user='.$quote($this->options['db_user']),'password='.$quote($this->options['db_password'])];
        foreach (['host'=>'host','port'=>'port','unix_socket'=>'socket','charset'=>'default-character-set'] as $key=>$name) if (isset($parts[$key])) $lines[]=$name.'='.$quote($parts[$key]);
        if (isset($parts['unix_socket'])) $lines[]='protocol=socket';
        elseif (isset($parts['host'])) $lines[]='protocol=tcp';
        return [$parts['dbname'],implode("\n",$lines)."\n"];
    }

    private function record(string $event,array $artifact): bool
    {
        if ($event==='archive_backup_created' && ($this->options['archive_bootstrap_without_audit']??false)===true) {
            try {
                // A permission error is not evidence that the table is absent.
                $this->db->query('SELECT 1 FROM myaac_payment_audit LIMIT 0');
            } catch (\PDOException $error) {
                if (($error->errorInfo[0]??null)==='42S02' && (int)($error->errorInfo[1]??0)===1146) return false;
                throw $error;
            }
        }
        // Files are already published. A logging failure must never delete a valid artifact.
        AccountWriter::transaction($this->db,function() use($event,$artifact):void {
            (new CampaignAudit($this->db,$this->environment))->event($event,[],[],[
                'path'=>$artifact['path'],'sha256'=>$artifact['files'][0]['sha256'],'bytes'=>$artifact['files'][0]['bytes'],
                'artifact_id'=>$artifact['id'],'restore_status'=>'not_verified'], 'Local artifact published; restore not verified');
        });
        return true;
    }

    public function backup(): array
    {
        if ($this->db->inTransaction()) throw new \LogicException('archive_transaction_active');
        return $this->locked(function(): array {
            [$database,$credentials]=$this->databaseConfig();
            [$stage,$final,$id]=$this->stage('backups/daily');
            try {
                $defaults=$stage.'/client.cnf';$this->write($defaults,$credentials);unset($credentials);
                $partial=$stage.'/database.sql';$stderr=$stage.'/dump.stderr';
                $old=umask(0077);
                try {
                    $process=proc_open(['/usr/bin/mariadb-dump','--defaults-file='.$defaults,'--single-transaction','--quick','--routines','--triggers','--events','--hex-blob','--skip-lock-tables','--',$database],
                        [0=>['pipe','r'],1=>['file',$partial,'xb'],2=>['file',$stderr,'xb']],$pipes,null,['PATH'=>'/usr/bin:/bin','LANG'=>'C']);
                } finally { umask($old); }
                if (!is_resource($process)) throw new \RuntimeException('archive_dump_failed');
                fclose($pipes[0]);$exit=proc_close($process);
                unlink($defaults);
                if ($exit!==0 || !is_file($partial) || filesize($partial)===0) throw new \RuntimeException('archive_dump_failed');
                unlink($stderr);
                $tables=$this->db->query('SELECT TABLE_NAME AS table_name,ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\' ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_ASSOC);
                $nontransactional=array_values(array_filter($tables,static fn(array $table):bool=>$table['engine']!=='InnoDB'));
                $daily=$this->publish($stage,$final,$id,'database_backup','database.sql',['database'=>$database,'snapshot'=>'single_transaction','tables'=>$tables,
                    'nontransactional_tables'=>$nontransactional,'limitations'=>['DDL must be frozen during backup.','Nontransactional tables and external files require a maintenance snapshot.','Restore has not been tested by creating this backup.']]);
            } catch (\Throwable $error) { $this->removeStage($stage);throw $error; }
            $monthly=null;$hasMonth=false;
            foreach ($this->bundles('backups/monthly',true) as $bundle) if (($bundle['database']??null)===$database && gmdate('Y-m',(int)$bundle['created_at_unix'])===gmdate('Y-m')) $hasMonth=true;
            if (!$hasMonth) {
                [$monthStage,$monthFinal,$monthId]=$this->stage('backups/monthly');
                try {
                    if (!copy($daily['path'].'/database.sql',$monthStage.'/database.sql') || !chmod($monthStage.'/database.sql',0600)) throw new \RuntimeException('archive_monthly_failed');
                    $monthly=$this->publish($monthStage,$monthFinal,$monthId,'database_backup','database.sql',array_intersect_key($daily,array_flip(['database','snapshot','tables','nontransactional_tables','limitations']))+['source_daily_id'=>$daily['id']]);
                } catch (\Throwable $error) { $this->removeStage($monthStage);throw $error; }
            }
            $recorded=$this->record('archive_backup_created',$daily);
            return ['daily'=>$daily,'monthly'=>$monthly,'restore_status'=>'not_verified','audit_pending'=>!$recorded];
        });
    }

    private function sanitized(mixed $value): mixed
    {
        $value=CampaignAudit::filtered($value);
        $secrets=[];
        foreach ($this->options as $key=>$secret) if (preg_match('/token|password|secret|signature|authorization/i',(string)$key) && is_string($secret) && $secret!=='') $secrets[]=$secret;
        $scrub=function(mixed $entry) use (&$scrub,$secrets): mixed {
            if (is_array($entry)) return array_map($scrub,$entry);
            return is_string($entry) && $secrets ? str_replace($secrets,'[redacted]',$entry) : $entry;
        };
        return $scrub($value);
    }

    public function exportAudit(): array
    {
        if ($this->db->inTransaction()) throw new \LogicException('archive_transaction_active');
        return $this->locked(function(): array {
            [$stage,$final,$id]=$this->stage('audit');
            $stream=null;
            try {
                $old=umask(0077);
                try { $stream=fopen($stage.'/audit.jsonl','xb'); } finally { umask($old); }
                if (!$stream) throw new \RuntimeException('archive_write_failed');
                $this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$this->db->beginTransaction();
                $tables=['myaac_payment_audit','myaac_payment_attempts','myaac_payment_observations'];$summary=[];
                foreach ($tables as $table) {
                    $exists=$this->db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$exists->execute([$table]);
                    if (!(int)$exists->fetchColumn()) {
                        if ($table==='myaac_payment_audit') throw new \DomainException('archive_audit_missing');
                        $summary[$table]=['available'=>false,'count'=>0,'last_id'=>0];continue;
                    }
                    $last=0;$count=0;
                    do {
                        // Fixed whitelist of tables; data is filtered recursively before writing.
                        $q=$this->db->prepare('SELECT * FROM `'.$table.'` WHERE environment=? AND id>? ORDER BY id LIMIT 500');$q->execute([$this->environment,$last]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($rows as $row) {
                            $last=(int)$row['id'];
                            foreach ($row as $key=>&$value) if (str_ends_with($key,'_json') && is_string($value)) {
                                try { $value=json_decode($value,true,32,JSON_THROW_ON_ERROR); } catch (\Throwable $e) { $value=['invalid_json'=>true]; }
                            }
                            unset($value);
                            $line=json_encode(['table'=>$table,'record'=>$this->sanitized($row)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";
                            if (fwrite($stream,$line)!==strlen($line)) throw new \RuntimeException('archive_write_failed');
                            ++$count;
                        }
                    } while (count($rows)===500);
                    $summary[$table]=['available'=>true,'count'=>$count,'last_id'=>$last];
                }
                if (!fflush($stream) || (function_exists('fsync') && !fsync($stream))) throw new \RuntimeException('archive_write_failed');
                fclose($stream);$stream=null;$this->db->commit();
                $artifact=$this->publish($stage,$final,$id,'audit_export','audit.jsonl',['snapshot'=>'repeatable_read','tables'=>$summary,'retention'=>'no_automatic_deletion']);
                $this->record('archive_audit_created',$artifact);
                return $artifact;
            } catch (\Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                if (is_resource($stream)) fclose($stream);
                $this->removeStage($stage);throw $error;
            }
        });
    }

    private function bundles(string $collection,bool $hashes): array
    {
        $path=$this->root.'/'.$collection;
        if (!is_dir($path)) return [];
        $this->privateDirectory($path);$result=[];
        foreach (scandir($path) ?: [] as $name) {
            if (!preg_match('/^[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}$/D',$name)) continue;
            $dir=$path.'/'.$name;
            if (is_link($dir) || !is_dir($dir) || (fileperms($dir)&0777)!==0700) continue;
            $manifestPath=$dir.'/manifest.json';
            if (!is_file($manifestPath) || is_link($manifestPath) || filesize($manifestPath)>1048576 || (fileperms($manifestPath)&0777)!==0600) continue;
            try { $m=json_decode(file_get_contents($manifestPath),true,32,JSON_THROW_ON_ERROR); } catch (\Throwable $e) { continue; }
            $expected=str_starts_with($collection,'backups/')?'database_backup':'audit_export';$file=$expected==='database_backup'?'database.sql':'audit.jsonl';
            if (!is_array($m) || ($m['format']??null)!==1 || ($m['id']??null)!==$name || ($m['kind']??null)!==$expected || ($m['environment']??null)!==$this->environment || !is_int($m['created_at_unix']??null) || !is_array($m['files']??null) || count($m['files'])!==1 || !isset($m['files'][0]) || !is_array($m['files'][0])) continue;
            $f=$m['files'][0];$artifact=$dir.'/'.$file;
            if (($f['path']??null)!==$file || !is_int($f['bytes']??null) || !is_string($f['sha256']??null) || !preg_match('/^[a-f0-9]{64}$/D',$f['sha256']) || !is_file($artifact) || is_link($artifact) || (fileperms($artifact)&0777)!==0600 || filesize($artifact)!==$f['bytes']) continue;
            $entries=array_values(array_diff(scandir($dir) ?: [],['.','..']));sort($entries);$allowed=[$file,'manifest.json'];sort($allowed);
            if ($entries!==$allowed || ($hashes && !hash_equals($f['sha256'],hash_file('sha256',$artifact)))) continue;
            $result[]=$m+['path'=>$dir,'integrity'=>$hashes?'sha256_verified':'not_checked'];
        }
        usort($result,static fn(array $a,array $b):int=>[$b['created_at_unix'],$b['id']]<=>[$a['created_at_unix'],$a['id']]);
        return $result;
    }

    public function status(): array
    {
        if (!file_exists($this->root)) return ['root'=>$this->root,'available'=>false,'daily'=>[],'monthly'=>[],'audit'=>[],'restore_status'=>'not_verified'];
        $this->privateDirectory($this->root);
        return ['root'=>$this->root,'available'=>true,'daily'=>$this->bundles('backups/daily',false),'monthly'=>$this->bundles('backups/monthly',false),'audit'=>$this->bundles('audit',false),
            'restore_status'=>'not_verified','retention'=>['daily_days'=>30,'monthly_months'=>12,'audit'=>'no_automatic_deletion']];
    }

    public function prune(): array
    {
        return $this->locked(function(): array {
            $removed=[];
            foreach (['backups/daily'=>time()-30*86400,'backups/monthly'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->modify('-12 months')->getTimestamp()] as $collection=>$cutoff) {
                $bundles=$this->bundles($collection,true);
                $latestByDatabase=[];
                foreach ($bundles as $bundle) {
                    $database=is_string($bundle['database']??null)?$bundle['database']:'legacy';
                    if (!isset($latestByDatabase[$database])) { $latestByDatabase[$database]=true;continue; }
                    if ($bundle['created_at_unix'] >= $cutoff) continue;
                    $dir=$bundle['path'];
                    // bundles() accepts only our exact two-file format and verifies SHA256.
                    if (!unlink($dir.'/database.sql') || !unlink($dir.'/manifest.json') || !rmdir($dir)) throw new \RuntimeException('archive_prune_failed');
                    $removed[]=$bundle['id'];
                }
            }
            return ['removed'=>$removed,'audit_deleted'=>false,'latest_backup_preserved'=>true];
        });
    }
}
