<?php
declare(strict_types=1);
namespace Crystal\Payments;
use PDO;

/** Explicit CLI migration support; never called during an ordinary request. */
final class CampaignSchema
{
    public static function apply(PDO $db): void
    {
        // Advisory migration lock survives DDL auto-commit and prevents two
        // operators from racing information_schema checks and ALTER statements.
        $lock = 'payments-schema-' . substr(hash('sha256', (string)$db->query('SELECT DATABASE()')->fetchColumn()), 0, 32);
        $q = $db->prepare('SELECT GET_LOCK(?,10)');
        $q->execute([$lock]);
        if ((int)$q->fetchColumn() !== 1) throw new \RuntimeException('migration_busy');
        try {
            $q = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='myaac_provider_payments' AND COLUMN_NAME='provider_approved_at'");
            $q->execute();
            if ((int)$q->fetchColumn() === 0) {
                $db->exec('ALTER TABLE myaac_provider_payments ADD COLUMN provider_approved_at BIGINT UNSIGNED NULL');
            }
            foreach (['003','004'] as $version) {
                $sql = preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__) . '/schema/' . $version . '.sql'));
                foreach (explode(';', $sql) as $statement) {
                    if (trim($statement) !== '') $db->exec($statement);
                }
            }
        } finally {
            $q = $db->prepare('SELECT RELEASE_LOCK(?)');
            $q->execute([$lock]);
        }
    }
}
