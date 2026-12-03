
-- =====================================================
-- CLUBMANAGER - DATABASE SCHEMA
-- PHIÊN BẢN HOÀN THIỆN ĐẾN GIAI ĐOẠN 3
-- =====================================================

CREATE DATABASE IF NOT EXISTS clubmanager
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE clubmanager;

SET NAMES utf8mb4;

SET time_zone = '+07:00';


-- =====================================================
-- 1. BẢNG NGƯỜI DÙNG
-- Quản lý tài khoản và hồ sơ cá nhân
-- =====================================================

CREATE TABLE IF NOT EXISTS nguoi_dung (

    id INT AUTO_INCREMENT PRIMARY KEY,

    ho_ten VARCHAR(100) NOT NULL,

    ten_dang_nhap VARCHAR(50) NOT NULL UNIQUE,

    mat_khau VARCHAR(255) NOT NULL,

    email VARCHAR(100) NULL UNIQUE,

    so_dien_thoai VARCHAR(20) NULL,

    ma_sinh_vien VARCHAR(30) NULL,

    gioi_tinh ENUM(
        'nam',
        'nu',
        'khac',
        'khong_tiet_lo'
    ) NULL,

    ngay_sinh DATE NULL,

    khoa VARCHAR(150) NULL,

    nganh_hoc VARCHAR(150) NULL,

    lop VARCHAR(50) NULL,

    nam_hoc TINYINT UNSIGNED NULL,

    trang_thai ENUM(
        'hoat_dong',
        'tam_khoa'
    ) NOT NULL DEFAULT 'hoat_dong',

    ngay_tao DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 2. BẢNG CÂU LẠC BỘ
-- Quản lý thông tin câu lạc bộ
-- =====================================================

CREATE TABLE IF NOT EXISTS cau_lac_bo (

    id INT AUTO_INCREMENT PRIMARY KEY,

    ten_clb VARCHAR(150) NOT NULL,

    mo_ta TEXT NULL,

    linh_vuc VARCHAR(100) NULL,

    ngay_thanh_lap DATE NULL,

    trang_thai ENUM(
        'hoat_dong',
        'tam_dung'
    ) NOT NULL DEFAULT 'hoat_dong',

    nguoi_tao_id INT NOT NULL,

    ngay_tao DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_clb_nguoi_tao
        FOREIGN KEY (nguoi_tao_id)
        REFERENCES nguoi_dung(id)
        ON UPDATE CASCADE,

    INDEX idx_clb_nguoi_tao (
        nguoi_tao_id
    ),

    INDEX idx_clb_trang_thai (
        trang_thai
    ),

    INDEX idx_clb_linh_vuc (
        linh_vuc
    )

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 3. BẢNG THAM GIA CÂU LẠC BỘ
-- Quản lý thành viên và phân quyền
-- =====================================================

CREATE TABLE IF NOT EXISTS tham_gia_clb (

    id INT AUTO_INCREMENT PRIMARY KEY,

    nguoi_dung_id INT NOT NULL,

    cau_lac_bo_id INT NOT NULL,

    vai_tro ENUM(
        'quan_tri',
        'chu_nhiem',
        'pho_chu_nhiem',
        'thanh_vien'
    ) NOT NULL DEFAULT 'thanh_vien',

    ngay_tham_gia DATE NOT NULL,

    trang_thai ENUM(
        'hoat_dong',
        'tam_dung',
        'da_roi'
    ) NOT NULL DEFAULT 'hoat_dong',

    CONSTRAINT uq_tham_gia_clb
        UNIQUE (
            nguoi_dung_id,
            cau_lac_bo_id
        ),

    CONSTRAINT fk_tg_nguoi_dung
        FOREIGN KEY (nguoi_dung_id)
        REFERENCES nguoi_dung(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_tg_cau_lac_bo
        FOREIGN KEY (cau_lac_bo_id)
        REFERENCES cau_lac_bo(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    INDEX idx_tg_user_trang_thai (
        nguoi_dung_id,
        trang_thai
    ),

    INDEX idx_tg_clb_trang_thai (
        cau_lac_bo_id,
        trang_thai
    ),

    INDEX idx_tg_clb_vai_tro (
        cau_lac_bo_id,
        vai_tro,
        trang_thai
    )

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 4. BẢNG SỰ KIỆN
-- Quản lý hoạt động của câu lạc bộ
-- =====================================================

CREATE TABLE IF NOT EXISTS su_kien (

    id INT AUTO_INCREMENT PRIMARY KEY,

    cau_lac_bo_id INT NOT NULL,

    ten_su_kien VARCHAR(150) NOT NULL,

    mo_ta TEXT NULL,

    ngay_to_chuc DATE NOT NULL,

    gio_bat_dau TIME NULL,

    gio_ket_thuc TIME NULL,

    dia_diem VARCHAR(200) NULL,

    trang_thai ENUM(
        'sap_dien_ra',
        'dang_dien_ra',
        'da_ket_thuc',
        'da_huy'
    ) NOT NULL DEFAULT 'sap_dien_ra',

    nguoi_tao_id INT NOT NULL,

    ngay_tao DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_sk_cau_lac_bo
        FOREIGN KEY (cau_lac_bo_id)
        REFERENCES cau_lac_bo(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_sk_nguoi_tao
        FOREIGN KEY (nguoi_tao_id)
        REFERENCES nguoi_dung(id)
        ON UPDATE CASCADE,

    INDEX idx_sk_clb_ngay (
        cau_lac_bo_id,
        ngay_to_chuc
    ),

    INDEX idx_sk_clb_trang_thai (
        cau_lac_bo_id,
        trang_thai
    ),

    INDEX idx_sk_nguoi_tao (
        nguoi_tao_id
    )

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 5. BẢNG ĐIỂM DANH
-- Quản lý kết quả tham gia sự kiện
-- =====================================================

CREATE TABLE IF NOT EXISTS diem_danh (

    id INT AUTO_INCREMENT PRIMARY KEY,

    su_kien_id INT NOT NULL,

    nguoi_dung_id INT NOT NULL,

    trang_thai ENUM(
        'co_mat',
        'vang'
    ) NOT NULL,

    ghi_chu VARCHAR(255) NULL,

    thoi_gian_cap_nhat DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT uq_diem_danh
        UNIQUE (
            su_kien_id,
            nguoi_dung_id
        ),

    CONSTRAINT fk_dd_su_kien
        FOREIGN KEY (su_kien_id)
        REFERENCES su_kien(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_dd_nguoi_dung
        FOREIGN KEY (nguoi_dung_id)
        REFERENCES nguoi_dung(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    INDEX idx_dd_nguoi_dung (
        nguoi_dung_id
    ),

    INDEX idx_dd_su_kien_trang_thai (
        su_kien_id,
        trang_thai
    )

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 6. BẢNG THU CHI
-- Quản lý tài chính câu lạc bộ
-- =====================================================

CREATE TABLE IF NOT EXISTS thu_chi (

    id INT AUTO_INCREMENT PRIMARY KEY,

    cau_lac_bo_id INT NOT NULL,

    loai ENUM(
        'thu',
        'chi'
    ) NOT NULL,

    noi_dung VARCHAR(255) NOT NULL,

    so_tien DECIMAL(15, 2) NOT NULL,

    ngay_giao_dich DATE NOT NULL,

    nguoi_thuc_hien_id INT NOT NULL,

    ghi_chu TEXT NULL,

    ngay_tao DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_tc_cau_lac_bo
        FOREIGN KEY (cau_lac_bo_id)
        REFERENCES cau_lac_bo(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_tc_nguoi_thuc_hien
        FOREIGN KEY (nguoi_thuc_hien_id)
        REFERENCES nguoi_dung(id)
        ON UPDATE CASCADE,

    INDEX idx_tc_clb_ngay (
        cau_lac_bo_id,
        ngay_giao_dich
    ),

    INDEX idx_tc_clb_loai (
        cau_lac_bo_id,
        loai
    ),

    INDEX idx_tc_nguoi_thuc_hien (
        nguoi_thuc_hien_id
    )

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 7. BẢNG GIỚI HẠN ĐĂNG NHẬP
-- Hạn chế thử mật khẩu liên tục
-- =====================================================

CREATE TABLE IF NOT EXISTS gioi_han_dang_nhap (

    khoa VARCHAR(64) NOT NULL PRIMARY KEY,

    so_lan_sai INT UNSIGNED NOT NULL
        DEFAULT 0,

    lan_sai_dau DATETIME NULL,

    khoa_den DATETIME NULL,

    cap_nhat_luc DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_cap_nhat_luc (
        cap_nhat_luc
    )

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 8. BẢNG YÊU CẦU THAM GIA CÂU LẠC BỘ
-- Quản lý đăng ký và xét duyệt thành viên
--
-- Giai đoạn 3:
-- - Gửi yêu cầu tham gia
-- - Hủy yêu cầu
-- - Gửi lại yêu cầu
-- - Chấp nhận hoặc từ chối
-- - Lưu thông tin người xét duyệt
-- - Kiểm soát phiên bản yêu cầu
-- =====================================================

CREATE TABLE IF NOT EXISTS yeu_cau_tham_gia_clb (

    id INT AUTO_INCREMENT PRIMARY KEY,

    nguoi_dung_id INT NOT NULL,

    cau_lac_bo_id INT NOT NULL,

    ly_do TEXT NULL,

    trang_thai ENUM(
        'cho_duyet',
        'da_duyet',
        'tu_choi',
        'da_huy'
    ) NOT NULL DEFAULT 'cho_duyet',

    phien_ban INT UNSIGNED NOT NULL
        DEFAULT 1,

    ngay_gui DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    nguoi_duyet_id INT NULL,

    ngay_duyet DATETIME NULL,

    ghi_chu_duyet VARCHAR(500) NULL,

    cap_nhat_luc DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT uq_yeu_cau_tham_gia
        UNIQUE (
            nguoi_dung_id,
            cau_lac_bo_id
        ),

    CONSTRAINT fk_yc_nguoi_dung
        FOREIGN KEY (nguoi_dung_id)
        REFERENCES nguoi_dung(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_yc_cau_lac_bo
        FOREIGN KEY (cau_lac_bo_id)
        REFERENCES cau_lac_bo(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_yc_nguoi_duyet
        FOREIGN KEY (nguoi_duyet_id)
        REFERENCES nguoi_dung(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    INDEX idx_yc_clb_trang_thai (
        cau_lac_bo_id,
        trang_thai
    ),

    INDEX idx_yc_user_trang_thai (
        nguoi_dung_id,
        trang_thai
    )

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- KẾT THÚC DATABASE SCHEMA CLUBMANAGER
--
-- Tổng số bảng: 8
--
-- 1. nguoi_dung
-- 2. cau_lac_bo
-- 3. tham_gia_clb
-- 4. su_kien
-- 5. diem_danh
-- 6. thu_chi
-- 7. gioi_han_dang_nhap
-- 8. yeu_cau_tham_gia_clb
-- =====================================================
