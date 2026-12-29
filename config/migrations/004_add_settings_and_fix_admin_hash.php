<?php
// config/migrations/004_add_settings_and_fix_admin_hash.php

// Valid bcrypt hash untuk password default 'admin123'
$validAdminHash = password_hash('admin123', PASSWORD_BCRYPT);

return [
    'up' => "
        CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(64) PRIMARY KEY,
            setting_value TEXT NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB;

        INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
            ('lab_start_time', '08:00'),
            ('cooldown_seconds', '60');

        INSERT INTO admins (username, password) VALUES ('admin', '{$validAdminHash}')
        ON DUPLICATE KEY UPDATE password = VALUES(password);
    ",
    'up_pgsql' => "
        CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(64) PRIMARY KEY,
            setting_value TEXT NOT NULL,
            updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP
        );

        INSERT INTO settings (setting_key, setting_value) VALUES
            ('lab_start_time', '08:00'),
            ('cooldown_seconds', '60')
        ON CONFLICT (setting_key) DO NOTHING;

        INSERT INTO admins (username, password) VALUES ('admin', '{$validAdminHash}')
        ON CONFLICT (username) DO UPDATE SET password = EXCLUDED.password;
    ",
    'down' => "DROP TABLE IF EXISTS settings;"
];
?>
