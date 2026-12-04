ALTER TABLE `{PREFIX}announcements`
  ADD COLUMN `image_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `body`;
