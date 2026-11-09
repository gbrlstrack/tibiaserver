<?php
// News can contain four-byte Unicode characters, including emoji.
global $db;

$db->exec('ALTER TABLE `' . TABLE_PREFIX . 'news` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
