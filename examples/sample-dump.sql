-- Invented dump used by the demo and the tests. No real site, no real client.
SET NAMES utf8mb4;
CREATE TABLE `options` (
  `option_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `option_name` varchar(191) NOT NULL DEFAULT '',
  `option_value` longtext NOT NULL,
  PRIMARY KEY (`option_id`),
  UNIQUE KEY `option_name` (`option_name`)
);
INSERT INTO `options` VALUES (1,'siteurl','https://old.example.com'),(2,'home','https://old.example.com'),(3,'blogname','Old Example Co.');
INSERT INTO `options` VALUES (4,'theme_mods','a:2:{s:6:"custom";a:1:{s:4:"logo";s:32:"https://old.example.com/logo.png";}s:17:"header_background";s:11:"#ffffff; --";}');
INSERT INTO `posts` VALUES (1,'Hello','Welcome to old.example.com; we are open 9-5.','2026-01-04 09:00:00');
INSERT INTO `posts` VALUES (2,'Contact','Write to hello@old.example.com or visit https://old.example.com/contact','2026-01-05 10:00:00');
UPDATE `options` SET `option_value` = 'https://old.example.com/feed' WHERE `option_name` = 'rss_feed';
-- A comment that mentions old.example.com stays as it is.
INSERT INTO `meta` VALUES (1,1,'_links','{"site":"https://old.example.com"}');
