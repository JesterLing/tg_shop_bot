SET time_zone = '+00:00';
SET NAMES utf8mb4;

CREATE TABLE `admins` (
  `id` int NOT NULL,
  `user_id` bigint NOT NULL,
  `photo_file_id` int DEFAULT NULL COMMENT 'User''s profile last photo',
  `secret` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL COMMENT 'Generated one time for login',
  `secret_expired` timestamp NULL DEFAULT NULL COMMENT 'Expiry date',
  `refresh_token` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL COMMENT 'JWT refresh token',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `cart` (
  `id` int NOT NULL,
  `user_id` bigint NOT NULL,
  `product_id` int NOT NULL,
  `quantity` int UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `categories` (
  `id` int NOT NULL,
  `cname` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `hide` tinyint(1) NOT NULL DEFAULT '0',
  `order` int NOT NULL,
  `parent_id` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE `config` (
  `id` int NOT NULL,
  `bot_username` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci DEFAULT NULL COMMENT 'Telegram bot name',
  `api_key` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci DEFAULT NULL COMMENT 'Telegram bot token',
  `type` tinyint NOT NULL DEFAULT '1' COMMENT 'Bot type digital or real',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `greetings` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci NOT NULL COMMENT 'Text after command /start',
  `success_order` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci NOT NULL COMMENT 'Text after purchase',
  `service` tinyint NOT NULL DEFAULT '0' COMMENT 'Bot under service',
  `first_start` tinyint NOT NULL DEFAULT '1' COMMENT 'Bot launched for the first time',
  `terms` text DEFAULT NULL,
  `low_stock_threshold` int UNSIGNED NOT NULL DEFAULT 3,
  `pay_delivery` tinyint(1) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

INSERT INTO `config` (`id`, `greetings`, `success_order`) VALUES
(0, 'Вітаємо в магазині! Оберіть товар у каталозі.', 'Дякуємо за покупку!');

CREATE TABLE `files` (
  `id` int NOT NULL,
  `file_id` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL COMMENT 'Telegram document id',
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL COMMENT 'Original name of uploaded file',
  `size` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL COMMENT 'Size in bytes',
  `path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL COMMENT 'File storage path',
  `created_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `orders` (
  `id` int NOT NULL,
  `user_id` bigint NOT NULL,
  `address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `number` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `sum` int UNSIGNED NOT NULL,
  `status` enum('pending','paid','delivered','expired','refunded','refund_failed') NOT NULL DEFAULT 'pending',
  `payload` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reserved_until` datetime DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `next_attempt_at` datetime DEFAULT NULL,
  `delivery_attempts` tinyint UNSIGNED NOT NULL DEFAULT 0,
  `last_error` varchar(255) DEFAULT NULL,
  `delivery` tinyint(1) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE `payments` (
  `id` int NOT NULL,
  `user_id` bigint NOT NULL,
  `order_id` int DEFAULT NULL,
  `amount` int UNSIGNED NOT NULL,
  `telegram_payment_charge_id` varchar(255) COLLATE utf8mb4_bin DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `refunded_at` datetime DEFAULT NULL,
  `service` int NOT NULL DEFAULT 1,
  `status` int NOT NULL DEFAULT 1,
  `last_check` timestamp NULL DEFAULT NULL,
  `additionally` json DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE `products` (
  `id` int NOT NULL,
  `cat_id` int NOT NULL,
  `pname` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `price` int UNSIGNED NOT NULL,
  `version` int UNSIGNED NOT NULL DEFAULT 1,
  `image` int DEFAULT NULL,
  `discount` int DEFAULT NULL,
  `dis_percent` int DEFAULT NULL,
  `hide` tinyint(1) NOT NULL DEFAULT '0',
  `quantity` int UNSIGNED DEFAULT NULL,
  `content_type` enum('FILE','TEXT','TEXT_SEPARATED','TEXT_LINES') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `divider` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE `purchases` (
  `id` int NOT NULL,
  `order_id` int NOT NULL,
  `product_id` int DEFAULT NULL,
  `category` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `product` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `quantity` int UNSIGNED NOT NULL,
  `discount` int DEFAULT NULL,
  `dis_percent` int DEFAULT NULL,
  `price` int UNSIGNED NOT NULL,
  `content_type` enum('FILE','TEXT') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE `user_settings` (
  `user_id` bigint NOT NULL PRIMARY KEY,
  `language` char(2) NOT NULL DEFAULT 'uk',
  FOREIGN KEY (`user_id`) REFERENCES `user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE `mailings` (
  `id` int NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `text` text NOT NULL,
  `status` enum('queued','running','done','cancelled') NOT NULL DEFAULT 'queued',
  `total` int UNSIGNED NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  KEY `queue` (`status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE `mailing_recipients` (
  `mailing_id` int NOT NULL,
  `user_id` bigint NOT NULL,
  `status` enum('pending','sent','failed','blocked') NOT NULL DEFAULT 'pending',
  `attempts` tinyint UNSIGNED NOT NULL DEFAULT 0,
  `next_attempt_at` datetime DEFAULT NULL,
  `error` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`mailing_id`, `user_id`),
  KEY `ready` (`mailing_id`, `status`, `next_attempt_at`),
  FOREIGN KEY (`mailing_id`) REFERENCES `mailings` (`id`),
  FOREIGN KEY (`user_id`) REFERENCES `user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE `support_messages` (
  `id` int NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` bigint NOT NULL,
  `admin_chat_id` bigint NOT NULL,
  `admin_message_id` bigint NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `admin_message` (`admin_chat_id`, `admin_message_id`),
  KEY `user_created` (`user_id`, `created_at`),
  FOREIGN KEY (`user_id`) REFERENCES `user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD KEY `photo_file_id` (`photo_file_id`),
  ADD KEY `user_id` (`user_id`) USING BTREE;

ALTER TABLE `cart`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `product_id` (`product_id`);

ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `config`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `bot_username` (`bot_username`);

ALTER TABLE `files`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `tg_file_id` (`file_id`);

ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `payload` (`payload`),
  ADD KEY `user_created` (`user_id`, `created_at`),
  ADD KEY `reservation` (`status`, `reserved_until`),
  ADD KEY `delivery_retry` (`status`, `next_attempt_at`),
  ADD KEY `paid_at` (`paid_at`);

ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `charge` (`telegram_payment_charge_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `order_id` (`order_id`);

ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cat_id` (`cat_id`),
  ADD KEY `image` (`image`);

ALTER TABLE `purchases`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`);

ALTER TABLE `admins`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `cart`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `categories`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `files`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `orders`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `payments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `products`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `purchases`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `admins`
  ADD CONSTRAINT `admins_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`),
  ADD CONSTRAINT `admins_ibfk_2` FOREIGN KEY (`photo_file_id`) REFERENCES `files` (`id`);

ALTER TABLE `cart`
  ADD CONSTRAINT `cart_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`),
  ADD CONSTRAINT `cart_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);

ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`);

ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`),
  ADD CONSTRAINT `payments_ibfk_2` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`);

ALTER TABLE `products`
  ADD CONSTRAINT `products_ibfk_1` FOREIGN KEY (`cat_id`) REFERENCES `categories` (`id`),
  ADD CONSTRAINT `products_ibfk_2` FOREIGN KEY (`image`) REFERENCES `files` (`id`);

ALTER TABLE `purchases`
  ADD CONSTRAINT `purchases_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`);
