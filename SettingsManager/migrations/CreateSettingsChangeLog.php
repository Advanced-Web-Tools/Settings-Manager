<?php

namespace SettingsManager\migrations;

use dbms\DBMS;
use dbms\facade\Field;
use dbms\interfaces\ISourceManager;

final class CreateSettingsChangeLog
{
    public static function up(int $packageId, ?ISourceManager $schema = null): void
    {
        $schema ??= DBMS::configure()->open()->schema();
        if ($schema->sourceExists('settingsmanager_loger')) {
            return;
        }

        $schema->define('settingsmanager_loger')->ownedBy($packageId)
            ->field(Field::INT('id')->primary()->generated())
            ->field(Field::INT('account_id')->nullable()->index())
            ->field(Field::VARCHAR('account_name', 255))
            ->field(Field::INT('setting_id')->nullable()->index())
            ->field(Field::VARCHAR('setting_name', 255))
            ->field(Field::VARCHAR('category', 255))
            ->field(Field::INT('required_permission_level'))
            ->field(Field::DATETIME('created_at')->index())
            ->foreignKey('fk_settingsmanager_log_account', ['account_id'], 'awt_admin', ['id'], 'SET NULL')
            ->foreignKey('fk_settingsmanager_log_setting', ['setting_id'], 'awt_setting', ['id'], 'SET NULL')
            ->create();
    }
}
