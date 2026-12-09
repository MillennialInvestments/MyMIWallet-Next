<?php

declare(strict_types=1);

namespace App\Commands\Staging;

use App\Commands\SafeBaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

/**
 * Owner-operated synthetic browser QA fixture. Never grants real memberships.
 * No payment, role, configuration, schema, or production changes.
 */
final class PremiumTrialFixture extends SafeBaseCommand
{
    protected $group = 'Staging';
    protected $name = 'staging:premium:fixture';
    protected $description = 'Preview or create/remove one temporary staging tester subscription.';
    protected $usage = 'staging:premium:fixture grant|revoke [--dry-run|--approve]';
    protected $options = [
        '--dry-run' => 'Preview only (default).',
        '--approve' => 'Owner-approved execution of the selected action.',
    ];
    protected $defaultDryRun = true;
    protected $aiOpsRunnable = false;

    private const EMAIL = 'staging-tester@staging.invalid';
    private const CHANNEL = 'tbi_staging_fixture';
    private const CAMPAIGN = 'tbi-staging-premium-qa-v1';
    private const NAME = 'Synthetic Tier 1 QA trial';
    private const STAGING = '/apps/TBI/www/mymiwallet-staging';
    private const FIELDS = 'id,user_id,email,active,tier,membership_tier,membership_status,subscription_name,source_channel,campaign_code,subscribed_on,updated_on,trial_ends_at,expires_at';

    protected function isDestructive(): bool
    {
        return true;
    }

    public static function fixtureRow(int $userId, int $now): array
    {
        if ($userId <= 0) {
            throw new \InvalidArgumentException('Invalid synthetic user identity.');
        }
        $created = date('Y-m-d H:i:s', $now);
        $expiry = date('Y-m-d H:i:s', $now + 7200);
        return [
            'user_id' => $userId,
            'email' => self::EMAIL,
            'active' => 1,
            'tier' => 'Tier 1',
            'membership_tier' => 'tier1',
            'membership_status' => 'trial',
            'subscription_name' => self::NAME,
            'source_channel' => self::CHANNEL,
            'campaign_code' => self::CAMPAIGN,
            'subscribed_on' => $created,
            'updated_on' => $created,
            'trial_ends_at' => $expiry,
            'expires_at' => $expiry,
        ];
    }

    public static function matchesFixture(array $row, int $userId): bool
    {
        $created = strtotime((string) ($row['subscribed_on'] ?? ''));
        if ($created === false || $userId <= 0 || (int) ($row['id'] ?? 0) <= 0) {
            return false;
        }
        foreach (self::fixtureRow($userId, $created) as $key => $value) {
            if (! array_key_exists($key, $row) || (string) $row[$key] !== (string) $value) {
                return false;
            }
        }
        return true;
    }

    public function run(array $params)
    {
        [$args, $flags] = $this->parseParams($params);
        if (count($args) !== 1 || ! in_array($args[0], ['grant', 'revoke'], true)
            || array_diff(array_keys($flags), ['dry-run', 'approve']) !== []
            || (isset($flags['approve']) && $flags['approve'] !== true)) {
            CLI::error('STOP: use exactly grant or revoke, with --dry-run or --approve.');
            return EXIT_ERROR;
        }
        $action = $args[0];
        $dryRun = $this->resolveDryRun($flags) || ! isset($flags['approve']);
        $root = realpath(ROOTPATH);
        $current = realpath(self::STAGING . '/current');
        if (ENVIRONMENT !== 'staging' || $this->isCiRuntime()
            || $root === false || $current === false || $root !== $current
            || ! str_starts_with($root, self::STAGING . '/releases/')
            || config('App')->baseURL !== 'https://staging.mymiwallet.com/') {
            CLI::error('STOP: fixture requires the active staging release and exact staging URL.');
            return EXIT_ERROR;
        }

        $db = null;
        $started = false;
        try {
            $db = Database::connect();
            if ($db->DBDriver !== 'MySQLi' || $db->getPrefix() !== '') {
                throw new \RuntimeException('Unexpected staging database driver or prefix.');
            }
            $identity = $db->query('SELECT DATABASE() AS db_name, CURRENT_USER() AS principal')->getRowArray();
            if (($identity['db_name'] ?? '') !== 'mymiwallet_staging'
                || ! str_starts_with((string) ($identity['principal'] ?? ''), 'mymi_staging@')) {
                throw new \RuntimeException('Unexpected staging database identity.');
            }
            $engines = $db->query("SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('bf_users','bf_users_subscriptions')")->getResultArray();
            if (count($engines) !== 2 || array_filter($engines, static fn (array $r): bool => ($r['engine'] ?? '') !== 'InnoDB') !== []) {
                throw new \RuntimeException('Transactional fixture tables unavailable.');
            }
            $fields = $db->getFieldNames('bf_users_subscriptions');
            if (array_diff(explode(',', self::FIELDS), $fields) !== []) {
                throw new \RuntimeException('Canonical subscription schema incomplete; no migration authorized.');
            }
            if (! $db->transBegin()) {
                throw new \RuntimeException('Cannot begin fixture transaction.');
            }
            $started = true;
            $users = $db->query('SELECT id,email FROM bf_users WHERE email = ? FOR UPDATE', [self::EMAIL])->getResultArray();
            if (count($users) !== 1 || ($users[0]['email'] ?? '') !== self::EMAIL || (int) $users[0]['id'] <= 0) {
                throw new \RuntimeException('Synthetic tester identity is missing or ambiguous.');
            }
            $userId = (int) $users[0]['id'];
            $visible = $db->query('SELECT id,email FROM users WHERE id = ?', [$userId])->getResultArray();
            if (count($visible) !== 1 || ($visible[0]['email'] ?? '') !== self::EMAIL) {
                throw new \RuntimeException('Entitlement user view does not match synthetic identity.');
            }
            $select = 'SELECT ' . self::FIELDS . ' FROM bf_users_subscriptions WHERE user_id = ? OR email = ? FOR UPDATE';
            $rows = $db->query($select, [$userId, self::EMAIL])->getResultArray();
            $fixtureId = 0;
            if ($action === 'grant') {
                // Never replace, renew, downgrade, or change an existing subscription.
                if ($rows !== []) {
                    throw new \RuntimeException('Existing subscription record found; no overwrite permitted.');
                }
                $row = self::fixtureRow($userId, time());
                CLI::write('PREVIEW: create one synthetic Tier 1 trial; expires ' . $row['trial_ends_at']);
                if (! $dryRun) {
                    if (! $db->table('bf_users_subscriptions')->insert($row) || $db->affectedRows() !== 1) {
                        throw new \RuntimeException('Fixture insert failed.');
                    }
                    $fixtureId = (int) $db->insertID();
                    $after = $db->query($select, [$userId, self::EMAIL])->getResultArray();
                    if (count($after) !== 1 || (int) $after[0]['id'] !== $fixtureId
                        || ! self::matchesFixture($after[0], $userId)) {
                        throw new \RuntimeException('Inserted fixture does not match its exact expected shape.');
                    }
                }
            } else {
                if (count($rows) !== 1 || ! self::matchesFixture($rows[0], $userId)) {
                    throw new \RuntimeException('No uniquely matching synthetic fixture; nothing may be removed.');
                }
                $fixtureId = (int) $rows[0]['id'];
                CLI::write('PREVIEW: remove only synthetic subscription id ' . $fixtureId);
                if (! $dryRun) {
                    if (! $db->table('bf_users_subscriptions')->where('id', $fixtureId)
                        ->where('user_id', $userId)->where('email', self::EMAIL)
                        ->where('source_channel', self::CHANNEL)->where('campaign_code', self::CAMPAIGN)
                        ->delete() || $db->affectedRows() !== 1
                        || $db->query($select, [$userId, self::EMAIL])->getResultArray() !== []) {
                        throw new \RuntimeException('Fixture removal did not match expected result.');
                    }
                }
            }

            if (! $db->transStatus()) {
                throw new \RuntimeException('Fixture transaction failed.');
            }
            if ($dryRun) {
                if (! $db->transRollback()) {
                    throw new \RuntimeException('Preview transaction rollback failed.');
                }
                $started = false;
                CLI::write('PASS: preview only; mutations_applied=0.');
            } else {
                if (! $db->transCommit()) {
                    throw new \RuntimeException('Fixture commit failed; reconcile before retry.');
                }
                $started = false;
                CLI::write('PASS: ' . $action . '; synthetic subscription id=' . $fixtureId);
                CLI::write('Verify real entitlement through staging browser. Do not infer browser PASS.');
            }
            return EXIT_SUCCESS;
        } catch (\Throwable $e) {
            if ($started && $db !== null) {
                $db->transRollback();
            }
            // Do not expose database errors, credentials, or copied customer records.
            CLI::error('STOP: staging fixture refused or failed; no further automatic action.');
            return EXIT_ERROR;
        }
    }
}
