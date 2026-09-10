<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('shift.auto_move_enabled', true);
        $this->migrator->add('shift.movable_status_ids', [2, 3, 4]); // آیدی‌های پیش‌فرض وضعیت‌های جمعی و پخشی
        $this->migrator->add('shift.days_forward', 1);
        $this->migrator->add('shift.send_sms_on_move', false);
        $this->migrator->add('shift.sms_pattern_code', '');
        $this->migrator->add('shift.move_log_comment', 'انتقال خودکار به شیفت بعدی به دلیل پایان زمان شیفت قبلی');
    }

    public function down(): void
    {
        $this->migrator->delete('shift.auto_move_enabled');
        $this->migrator->delete('shift.movable_status_ids');
        $this->migrator->delete('shift.days_forward');
        $this->migrator->delete('shift.send_sms_on_move');
        $this->migrator->delete('shift.sms_pattern_code');
        $this->migrator->delete('shift.move_log_comment');
    }
};
