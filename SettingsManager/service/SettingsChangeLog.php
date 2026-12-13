<?php

namespace SettingsManager\service;

use admin\Admin;
use dbms\facade\DataBase;
use dbms\query\Filter;
use setting\model\SettingModel;

final class SettingsChangeLog
{
    public function __construct(private readonly DataBase $database = new DataBase()) {}

    /** @param array<int, array{SettingModel, string}> $updates */
    public function save(array $updates, Admin $account): void
    {
        $accountId = $account->id;
        if (!$account->checkAuthentication() || !$accountId) {
            throw new \LogicException('An authenticated account is required to change settings.');
        }

        $this->database->transaction(function (DataBase $database) use ($updates, $account, $accountId): void {
            $createdAt = gmdate('Y-m-d H:i:s');
            foreach ($updates as [$setting, $value]) {
                if (!$account->checkPermission($setting->required_permission_level)) {
                    throw new \LogicException('You do not have permission to change this setting.');
                }
                $current = $database->source('awt_setting')->select(['value'])->whereEquals('id', $setting->id)->get();
                if (!$current) {
                    throw new \RuntimeException('This setting no longer exists.');
                }
                if ((string)$current[0]['value'] === $value) {
                    continue;
                }
                // Only changes that actually update a stored value get a log entry.
                $query = $database->source('awt_setting')->whereEquals('id', $setting->id);
                $changed = $database->updateMatching($query, ['value' => $value]);
                if (!$changed) {
                    continue;
                }

                $id = $database->source('settingsmanager_loger')->insert([
                    'account_id' => $accountId,
                    'account_name' => $account->username ?? 'Account #' . $accountId,
                    'setting_id' => $setting->id,
                    'setting_name' => $setting->getName(),
                    'category' => $setting->category,
                    'required_permission_level' => $setting->required_permission_level,
                    'created_at' => $createdAt,
                ]);
                if (!$id) {
                    throw new \RuntimeException('Could not record the settings change.');
                }
            }
        });
    }

    /** @return list<array<string, mixed>> */
    public function latest(int $permissionLevel): array
    {
        return $this->entries($permissionLevel, 5, 0);
    }

    /** Return 25 entries plus one to detect whether another page exists.
     * @return list<array<string, mixed>>
     */
    public function history(int $permissionLevel, int $page = 1): array
    {
        if ($page < 1 || $page > 1000000) {
            throw new \InvalidArgumentException('Invalid log page.');
        }
        return $this->entries($permissionLevel, 26, ($page - 1) * 25);
    }

    /** @return list<array<string, mixed>> */
    private function entries(int $permissionLevel, int $limit, int $offset): array
    {
        $log = 'settingsmanager_loger';
        $settings = 'awt_setting';
        return $this->database->source($log)
            ->with($settings, "id", "$log.setting_id", left: true)
            ->select(['account_name' => "$log.account_name", 'setting_name' => "$log.setting_name",
                'category' => "$log.category", 'created_at' => "$log.created_at"])
            ->where(Filter::allOf(
                Filter::between("$log.required_permission_level", $permissionLevel, PHP_INT_MAX),
                Filter::anyOf(Filter::isNull("$settings.id"),
                    Filter::between("$settings.required_permission_level", $permissionLevel, PHP_INT_MAX)),
            ))
            ->orderByDescending("$log.created_at")->orderByDescending("$log.id")->limit($limit, $offset)->get();
    }
}
