-- ============================================================
-- Sample products (run AFTER 01_schema_patch.sql)
-- Sample data for demo only: prices/specs are illustrative.
-- Replace with your own products + photos via the admin panel.
-- ============================================================
USE `db_shop_it`;

INSERT INTO `product`
 (`pro_code`,`type_id`,`pro_name`,`pro_brand`,`pro_detail`,`pro_price`,`pro_price_old`,`pro_warranty`,`pro_stock`,`created_at`)
VALUES
-- Notebook
('NB-0001',1,'NOTEBOOK (โน้ตบุ๊ก) ASUS TUF GAMING A15 FA507NUR-LP040W (GRAY)','ASUS',
 '• AMD Ryzen 7 7435HS\r\n• NVIDIA GeForce RTX 4050 6GB\r\n• RAM 16GB DDR5\r\n• SSD 512GB NVMe\r\n• 15.6" FHD 144Hz\r\n• Windows 11 Home',
 32990.00,35990.00,'2 ปี',8,DATE_SUB(NOW(),INTERVAL 3 DAY)),
('NB-0002',1,'NOTEBOOK (โน้ตบุ๊ก) LENOVO IDEAPAD SLIM 3 15IAH8 (ARCTIC GREY)','LENOVO',
 '• Intel Core i5-12450H\r\n• RAM 16GB\r\n• SSD 512GB\r\n• 15.6" FHD IPS\r\n• Windows 11 Home',
 17990.00,NULL,'2 ปี',12,DATE_SUB(NOW(),INTERVAL 40 DAY)),
-- PC Set
('PC-0001',2,'COMPUTER SET (คอมพิวเตอร์เซ็ต) IT-SET RYZEN 5 5600 / RTX 4060 8GB / 16GB DDR4 / M.2 500GB','IT SHOP',
 '• AMD Ryzen 5 5600\r\n• NVIDIA GeForce RTX 4060 8GB\r\n• RAM 16GB DDR4 3200\r\n• SSD M.2 500GB\r\n• PSU 650W 80+ Bronze\r\n• ประกอบและทดสอบก่อนส่ง',
 28900.00,31500.00,'3 ปี',5,DATE_SUB(NOW(),INTERVAL 5 DAY)),
('PC-0002',2,'COMPUTER SET (คอมพิวเตอร์เซ็ต) IT-SET CORE I5-14400F / RTX 5060 8GB / 32GB DDR5 / M.2 1TB','IT SHOP',
 '• Intel Core i5-14400F\r\n• NVIDIA GeForce RTX 5060 8GB\r\n• RAM 32GB DDR5\r\n• SSD M.2 1TB\r\n• PSU 650W 80+ Gold\r\n• ประกอบและทดสอบก่อนส่ง',
 32500.00,NULL,'3 ปี',4,DATE_SUB(NOW(),INTERVAL 2 DAY)),
-- Mouse
('MS-0001',3,'WIRELESS MOUSE (เมาส์ไร้สาย) LOGITECH M720 TRIATHLON','LOGITECH',
 '• เชื่อมต่อได้พร้อมกัน 3 อุปกรณ์\r\n• Bluetooth / Logitech Unifying\r\n• แบตเตอรี่ใช้งานได้นานถึง 24 เดือน\r\n• ปุ่ม Hyper-fast scrolling',
 1490.00,NULL,'2 ปี',40,DATE_SUB(NOW(),INTERVAL 90 DAY)),
('MS-0002',3,'GAMING MOUSE (เมาส์เกมมิ่ง) RAZER DEATHADDER V3 (BLACK)','RAZER',
 '• Focus Pro 30K Optical Sensor\r\n• น้ำหนักเบา 59 กรัม\r\n• ปุ่ม Optical Switch Gen-3\r\n• สายถัก Speedflex',
 3290.00,3690.00,'2 ปี',15,DATE_SUB(NOW(),INTERVAL 20 DAY)),
-- Keyboard
('KB-0001',4,'WIRELESS KEYBOARD (คีย์บอร์ดไร้สาย) KEYCHRON Q6 MAX (QMK/VIA) (SHELL WHITE) EN/TH','KEYCHRON',
 '• Gateron Jupiter Brown Switch (Tactile)\r\n• QMK / VIA\r\n• RGB\r\n• English / Thai Keycap\r\n• ANSI\r\n• Wired / 2.4GHz / Bluetooth 5.1\r\n• Hot Swappable (3 / 5 pin)\r\n• Windows / macOS / Linux',
 7590.00,NULL,'2 ปี',10,DATE_SUB(NOW(),INTERVAL 7 DAY)),
('KB-0002',4,'MECHANICAL KEYBOARD (คีย์บอร์ดเมคานิคอล) AKKO 3068B PLUS (RED SWITCH) EN/TH','AKKO',
 '• ขนาด 65%\r\n• Bluetooth 5.0 / 2.4GHz / USB-C\r\n• Hot-swappable\r\n• Linear Switch',
 2590.00,2890.00,'1 ปี',22,DATE_SUB(NOW(),INTERVAL 15 DAY)),
-- Monitor
('MN-0001',5,'MONITOR (จอมอนิเตอร์) AOC 27B2AM 27" (VA, VGA, HDMI) 75Hz','AOC',
 '• 27" VA Panel\r\n• 1920 x 1080 75Hz\r\n• VGA, HDMI\r\n• ลำโพงในตัว',
 3990.00,NULL,'3 ปี',18,DATE_SUB(NOW(),INTERVAL 60 DAY)),
('MN-0002',5,'MONITOR (จอมอนิเตอร์) SAMSUNG ODYSSEY G8 LS32DG802SEXXT 32" OLED 4K 240Hz','SAMSUNG',
 '• 32" OLED Glare Free\r\n• 3840 x 2160 240Hz 0.03ms\r\n• 1 พันล้านสี\r\n• 2 x HDMI, 1 x DP\r\n• ปรับความสูง หมุน เอียง ได้',
 37500.00,45900.00,'3 ปี',3,DATE_SUB(NOW(),INTERVAL 10 DAY)),
-- Gaming Gear
('GG-0001',6,'MOUSE PAD (แผ่นรองเมาส์) STEELSERIES QCK HEAVY XL','STEELSERIES',
 '• ขนาด XL 900 x 400 มม.\r\n• พื้นผิวผ้า Micro-woven\r\n• ฐานยางกันลื่น',
 990.00,NULL,'1 ปี',30,DATE_SUB(NOW(),INTERVAL 50 DAY)),
('GG-0002',6,'GAMING HEADSET (หูฟังเกมมิ่ง) RAZER KRAKEN V4 X (BLACK)','RAZER',
 '• 7.1 Surround Sound\r\n• ไมโครโฟนตัดเสียงรบกวน\r\n• RGB Chroma\r\n• เชื่อมต่อ USB',
 1890.00,2290.00,'2 ปี',14,DATE_SUB(NOW(),INTERVAL 25 DAY)),
-- Accessories
('AC-0001',7,'USB HUB (ยูเอสบีฮับ) UGREEN 4 PORT USB 3.0','UGREEN',
 '• 4 พอร์ต USB 3.0\r\n• ความเร็วสูงสุด 5Gbps\r\n• สายยาว 1 เมตร',
 390.00,NULL,'1 ปี',60,DATE_SUB(NOW(),INTERVAL 70 DAY)),
('AC-0002',7,'EXTERNAL SSD (เอสเอสดีพกพา) SAMSUNG T7 1TB (GRAY)','SAMSUNG',
 '• ความจุ 1TB\r\n• ความเร็วอ่านสูงสุด 1,050 MB/s\r\n• USB 3.2 Gen 2\r\n• ตัวถังอะลูมิเนียม',
 3490.00,3990.00,'3 ปี',20,DATE_SUB(NOW(),INTERVAL 30 DAY));
