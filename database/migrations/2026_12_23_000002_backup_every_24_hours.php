<?php

use App\Models\AdminDashboardSetting;
use App\Services\Backup\BackupService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic backup every 24 hours, and keep a week of copies (one per day), so the weekly "download a copy"
 * reminder always has a fresh backup to offer and a bad day can be rolled back.
 * The backup time, mode and alert settings the admin chose stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('admin_dashboard_settings')) {
            return;
        }
        $row = AdminDashboardSetting::where('key', BackupService::SETTINGS_KEY)->first();
        $value = $row && is_array($row->value) ? $row->value : [];

        $value['auto_backup_enabled'] = true;
        $value['backup_frequency'] = 'daily';
        $value['retention_days'] = max(7, (int) ($value['retention_days'] ?? 0));

        AdminDashboardSetting::updateOrCreate(['key' => BackupService::SETTINGS_KEY], ['value' => $value]);
        \App\Support\SiteSetting::clearCache();
    }

    public function down(): void
    {
        // settings are not rolled back: the admin can change them on the backup page
    }
};
