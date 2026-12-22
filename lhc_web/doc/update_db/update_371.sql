-- Visitors statistic counts per period by first_visit/last_visit ranges. Covering indexes avoid full index scans.
-- Running the UPGRADE page also applies these changes (structure.json tables_indexes).
ALTER TABLE `lh_chat_online_user` DROP INDEX `first_visit`, ADD INDEX `first_visit_last_visit` (`first_visit`,`last_visit`), ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE `lh_chat_online_user` DROP INDEX `last_visit_dep_id`, ADD INDEX `last_visit_dep_id_first_visit` (`last_visit`,`dep_id`,`first_visit`), ALGORITHM=INPLACE, LOCK=NONE;
