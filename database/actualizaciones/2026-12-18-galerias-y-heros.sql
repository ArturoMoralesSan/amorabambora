-- Galerías de servicios y productos, y heros por página.
-- Impórtalo UNA sola vez en phpMyAdmin, ANTES de extraer el zip nuevo. No borra datos.
-- Solo si el sitio ya estaba publicado: en una instalación nueva ya viene incluido en amorabambora.sql.

CREATE TABLE `gallery_images` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `imageable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `imageable_id` bigint unsigned NOT NULL,
  `image` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `gallery_images_imageable_type_imageable_id_index` (`imageable_type`, `imageable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `banners`
  ADD COLUMN `page` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'home' AFTER `id`,
  ADD KEY `banners_page_index` (`page`);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_18_100000_add_galleries_and_page_banners', 2);
