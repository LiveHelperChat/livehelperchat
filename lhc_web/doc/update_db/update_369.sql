-- Failed login and password reset throttling by IP looks up recent events by ip, type and ctime.
-- Running the UPGRADE page also adds this index (structure.json tables_indexes).
ALTER TABLE `lh_users_login` ADD INDEX `ip_type_ctime` (`ip`, `type`, `ctime`);
