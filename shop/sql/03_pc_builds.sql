-- ระบบจัดสเปคคอม (ระบบสร้างตารางให้เองอัตโนมัติ ไฟล์นี้มีไว้ใส่ในเล่ม หรือรันเองใน phpMyAdmin)
-- ไม่แก้ไขตารางเดิม

CREATE TABLE IF NOT EXISTS pc_builds (
  build_id   INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT          NOT NULL,
  build_name VARCHAR(150) NOT NULL,
  items      TEXT         NOT NULL,           -- {"cpu":[pro_id, จำนวน], ...}
  admin_note TEXT         NULL,               -- คำแนะนำจากร้าน (ลูกค้าเห็น)
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pc_orders (
  order_id    INT          PRIMARY KEY,       -- = orders.order_id
  work_status VARCHAR(20)  NOT NULL DEFAULT 'waiting',
  spec        TEXT         NOT NULL,          -- สเปค ณ วันที่สั่ง
  admin_note  TEXT         NULL,              -- บันทึกภายในร้าน (ลูกค้าไม่เห็น)
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pc_order_files (
  file_id    INT AUTO_INCREMENT PRIMARY KEY,
  order_id   INT          NOT NULL,
  label      VARCHAR(255) NOT NULL,           -- ชื่อสเปค หรือชื่อไฟล์เดิม
  file_path  VARCHAR(255) NULL,               -- กรณีอัปโหลดไฟล์
  spec       TEXT         NULL,               -- กรณีเลือกจากสเปคที่บันทึกไว้ (สำเนา ณ วันที่แนบ)
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
