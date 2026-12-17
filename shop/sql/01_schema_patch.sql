-- ============================================================
-- Schema patch for db_shop_it  (MariaDB 10.4 / XAMPP)
-- Run ONCE in phpMyAdmin (SQL tab) after importing db_shop_it.sql
-- Back up the database first (Export -> SQL).
-- ============================================================
USE `db_shop_it`;

-- ---------- 1. product ----------
UPDATE `product` SET `pro_code` = TRIM(`pro_code`);

-- Legacy order #4 points at pro_id 2 which no longer exists.
-- Recreate it as an archived (hidden) product so the foreign key can be added.
INSERT INTO `product`
  (`pro_id`,`pro_code`,`type_id`,`pro_name`,`pro_brand`,`pro_detail`,`pro_price`,`pro_warranty`,`pro_img`,`pro_stock`)
VALUES
  (2,'LEGACY-2',2,'COMPUTER SET (archived product)','-','Archived product kept for old order history.',50000.00,NULL,NULL,0);

ALTER TABLE `product`
  ADD COLUMN `is_active`     TINYINT(1)    NOT NULL DEFAULT 1 COMMENT '0 = hidden from shop',
  ADD COLUMN `pro_price_old` DECIMAL(10,2) DEFAULT NULL COMMENT 'ราคาก่อนลด (ถ้ามี)',
  ADD COLUMN `pro_views`     INT           NOT NULL DEFAULT 0,
  ADD COLUMN `created_at`    DATETIME      NOT NULL DEFAULT current_timestamp(),
  ADD UNIQUE KEY `uq_pro_code` (`pro_code`),
  ADD KEY `idx_product_active` (`is_active`,`created_at`);

UPDATE `product` SET `is_active` = 0 WHERE `pro_id` = 2;

-- ---------- 2. shop_user ----------
ALTER TABLE `shop_user`
  MODIFY `user_name`  VARCHAR(200) NOT NULL,
  MODIFY `user_email` VARCHAR(250) NOT NULL,
  ADD UNIQUE KEY `uq_user_email` (`user_email`);

-- ---------- 3. orders ----------
ALTER TABLE `orders`
  MODIFY `order_status`
    ENUM('pending','slip_uploaded','paid','shipped','cancelled') NOT NULL DEFAULT 'pending'
    COMMENT 'pending=รอชำระ, slip_uploaded=รอตรวจสลิป, paid=ชำระแล้ว, shipped=จัดส่งแล้ว',
  ADD COLUMN `shipping_fee`   DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `order_total`,
  ADD COLUMN `payment_method` VARCHAR(30)   NOT NULL DEFAULT 'bank_transfer',
  ADD COLUMN `ship_name`      VARCHAR(255)  DEFAULT NULL,
  ADD COLUMN `ship_tel`       VARCHAR(20)   DEFAULT NULL,
  ADD COLUMN `ship_address`   TEXT          DEFAULT NULL,
  ADD COLUMN `tracking_no`    VARCHAR(100)  DEFAULT NULL,
  ADD KEY `idx_orders_user` (`user_id`,`order_date`);

-- Old orders: copy the user's current address as a best-effort snapshot.
UPDATE `orders` o
JOIN `shop_user` u ON u.user_id = o.user_id
SET o.ship_name = COALESCE(u.user_fullname,u.user_name),
    o.ship_tel = u.user_tel,
    o.ship_address = u.user_address
WHERE o.ship_name IS NULL;

-- ---------- 4. order_detail ----------
ALTER TABLE `order_detail`
  ADD COLUMN `pro_name` VARCHAR(255) DEFAULT NULL COMMENT 'ชื่อสินค้า ณ วันที่ซื้อ';

UPDATE `order_detail` d JOIN `product` p ON p.pro_id = d.pro_id
SET d.pro_name = p.pro_name WHERE d.pro_name IS NULL;

ALTER TABLE `order_detail`
  ADD KEY `idx_detail_order` (`order_id`),
  ADD KEY `idx_detail_pro` (`pro_id`),
  ADD CONSTRAINT `fk_detail_order`   FOREIGN KEY (`order_id`) REFERENCES `orders`  (`order_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_detail_product` FOREIGN KEY (`pro_id`)   REFERENCES `product` (`pro_id`)  ON DELETE RESTRICT;

ALTER TABLE `orders`
  ADD CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `shop_user` (`user_id`) ON DELETE RESTRICT;

-- ---------- 5. new tables ----------
CREATE TABLE `reviews` (
  `review_id`  INT NOT NULL AUTO_INCREMENT,
  `pro_id`     INT NOT NULL,
  `user_id`    INT(10) NOT NULL,
  `rating`     TINYINT NOT NULL,
  `comment`    TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`review_id`),
  UNIQUE KEY `uq_review_once` (`pro_id`,`user_id`),
  CONSTRAINT `fk_review_product` FOREIGN KEY (`pro_id`)  REFERENCES `product`   (`pro_id`)  ON DELETE CASCADE,
  CONSTRAINT `fk_review_user`    FOREIGN KEY (`user_id`) REFERENCES `shop_user` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_rating` CHECK (`rating` BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `contact_messages` (
  `msg_id`     INT NOT NULL AUTO_INCREMENT,
  `user_id`    INT(10) DEFAULT NULL,
  `name`       VARCHAR(200) NOT NULL,
  `email`      VARCHAR(250) NOT NULL,
  `subject`    VARCHAR(255) DEFAULT NULL,
  `message`    TEXT NOT NULL,
  `is_read`    TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`msg_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
