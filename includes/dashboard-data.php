
<?php
/*
 * CLUBMANAGER - DỮ LIỆU DASHBOARD
 *
 * - Thống kê câu lạc bộ.
 * - Thống kê thành viên.
 * - Thống kê trạng thái sự kiện.
 * - Thống kê điểm danh cá nhân.
 * - Thống kê điểm danh CLB quản lý.
 * - Thống kê thu chi theo tháng.
 * - Danh sách sự kiện sắp diễn ra.
 * - Bảo đảm phân quyền theo từng CLB.
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/trang-thai-su-kien.php';


/* =====================================================
   1. HÀM LẤY DỮ LIỆU DASHBOARD
   ===================================================== */

function layDuLieuDashboard(PDO $pdo, int $userId): array
{
    if (
        $userId <= 0 ||
        $userId !== (int) ($_SESSION['user_id'] ?? 0)
    ) {
        throw new RuntimeException(
            'Không có quyền truy cập Dashboard.'
        );
    }


    /* =================================================
       2. DANH SÁCH CÂU LẠC BỘ CỦA NGƯỜI DÙNG
       ================================================= */

    $stmt = $pdo->prepare("
        SELECT
            clb.id,
            clb.ten_clb,
            tg.vai_tro,
            tg.ngay_tham_gia

        FROM tham_gia_clb tg

        INNER JOIN cau_lac_bo clb
            ON clb.id = tg.cau_lac_bo_id

        WHERE tg.nguoi_dung_id = :user_id
          AND tg.trang_thai = 'hoat_dong'

        ORDER BY clb.ten_clb ASC
    ");

    $stmt->execute([
        'user_id' => $userId
    ]);

    $danhSachClb = $stmt->fetchAll();

    $tongClb = count($danhSachClb);

    $tongClbQuanLy = 0;

    $tongClbThanhVien = 0;

    $vaiTroQuanLy = [
        'quan_tri',
        'chu_nhiem',
        'pho_chu_nhiem'
    ];

    foreach ($danhSachClb as $clb) {

        if (in_array(
            $clb['vai_tro'],
            $vaiTroQuanLy,
            true
        )) {

            $tongClbQuanLy++;

        } else {

            $tongClbThanhVien++;
        }

        /* Đồng bộ trạng thái sự kiện */

        capNhatTrangThaiSuKien(
            $pdo,
            (int) $clb['id']
        );
    }


    /* =================================================
       3. THỐNG KÊ VAI TRÒ TRONG CÁC CLB
       ================================================= */

    $thongKeVaiTro = [
        'quan_tri' => 0,
        'chu_nhiem' => 0,
        'pho_chu_nhiem' => 0,
        'thanh_vien' => 0
    ];

    foreach ($danhSachClb as $clb) {

        $vaiTro = $clb['vai_tro'];

        if (isset($thongKeVaiTro[$vaiTro])) {

            $thongKeVaiTro[$vaiTro]++;
        }
    }


    /* =================================================
       4. THỐNG KÊ THÀNH VIÊN CLB QUẢN LÝ
       ================================================= */

    $stmt = $pdo->prepare("
        SELECT
            clb.id,
            clb.ten_clb,
            COUNT(tv.id) AS so_thanh_vien

        FROM tham_gia_clb ql

        INNER JOIN cau_lac_bo clb
            ON clb.id = ql.cau_lac_bo_id

        LEFT JOIN tham_gia_clb tv
            ON tv.cau_lac_bo_id = clb.id
           AND tv.trang_thai = 'hoat_dong'

        WHERE ql.nguoi_dung_id = :user_id
          AND ql.trang_thai = 'hoat_dong'
          AND ql.vai_tro IN (
              'quan_tri',
              'chu_nhiem',
              'pho_chu_nhiem'
          )

        GROUP BY
            clb.id,
            clb.ten_clb

        ORDER BY
            so_thanh_vien DESC,
            clb.ten_clb ASC
    ");

    $stmt->execute([
        'user_id' => $userId
    ]);

    $thongKeThanhVien = $stmt->fetchAll();

    $tongLuotThanhVien = 0;

    foreach ($thongKeThanhVien as &$item) {

        $item['so_thanh_vien'] =
            (int) $item['so_thanh_vien'];

        $tongLuotThanhVien +=
            $item['so_thanh_vien'];
    }

    unset($item);


    /* =================================================
       5. THỐNG KÊ TRẠNG THÁI SỰ KIỆN
       ================================================= */

    $stmt = $pdo->prepare("
        SELECT
            sk.trang_thai,
            COUNT(*) AS so_luong

        FROM su_kien sk

        INNER JOIN tham_gia_clb tg
            ON tg.cau_lac_bo_id = sk.cau_lac_bo_id

        WHERE tg.nguoi_dung_id = :user_id
          AND tg.trang_thai = 'hoat_dong'
          AND (
              tg.vai_tro IN (
                  'quan_tri',
                  'chu_nhiem',
                  'pho_chu_nhiem'
              )
              OR sk.ngay_to_chuc >= tg.ngay_tham_gia
          )

        GROUP BY sk.trang_thai
    ");

    $stmt->execute([
        'user_id' => $userId
    ]);

    $thongKeSuKien = [
        'sap_dien_ra' => 0,
        'dang_dien_ra' => 0,
        'da_ket_thuc' => 0,
        'da_huy' => 0
    ];

    foreach ($stmt->fetchAll() as $item) {

        $trangThai = $item['trang_thai'];

        if (isset($thongKeSuKien[$trangThai])) {

            $thongKeSuKien[$trangThai] =
                (int) $item['so_luong'];
        }
    }

    $tongSuKien = array_sum($thongKeSuKien);


    /* =================================================
       6. THỐNG KÊ ĐIỂM DANH CÁ NHÂN
       ================================================= */

    $stmt = $pdo->prepare("
        SELECT
            COUNT(sk.id) AS tong_su_kien,

            COALESCE(
                SUM(
                    CASE
                        WHEN dd.trang_thai = 'co_mat'
                        THEN 1 ELSE 0
                    END
                ), 0
            ) AS co_mat,

            COALESCE(
                SUM(
                    CASE
                        WHEN dd.trang_thai = 'vang'
                        THEN 1 ELSE 0
                    END
                ), 0
            ) AS vang,

            COALESCE(
                SUM(
                    CASE
                        WHEN dd.id IS NULL
                        THEN 1 ELSE 0
                    END
                ), 0
            ) AS chua_diem_danh

        FROM tham_gia_clb tg

        INNER JOIN su_kien sk
            ON sk.cau_lac_bo_id = tg.cau_lac_bo_id
           AND sk.ngay_to_chuc >= tg.ngay_tham_gia

        LEFT JOIN diem_danh dd
            ON dd.su_kien_id = sk.id
           AND dd.nguoi_dung_id = tg.nguoi_dung_id

        WHERE tg.nguoi_dung_id = :user_id
          AND tg.trang_thai = 'hoat_dong'
          AND sk.trang_thai IN (
              'dang_dien_ra',
              'da_ket_thuc'
          )
    ");

    $stmt->execute([
        'user_id' => $userId
    ]);

    $diemDanhCaNhan = $stmt->fetch();

    $caNhanCoMat =
        (int) ($diemDanhCaNhan['co_mat'] ?? 0);

    $caNhanVang =
        (int) ($diemDanhCaNhan['vang'] ?? 0);

    $caNhanChuaDiemDanh =
        (int) ($diemDanhCaNhan['chua_diem_danh'] ?? 0);

    $caNhanDaDiemDanh =
        $caNhanCoMat + $caNhanVang;

    $tyLeDiemDanhCaNhan =
        $caNhanDaDiemDanh > 0
            ? round(
                $caNhanCoMat
                / $caNhanDaDiemDanh
                * 100,
                1
            )
            : null;


    /* =================================================
       7. THỐNG KÊ ĐIỂM DANH CLB QUẢN LÝ
       ================================================= */

    $stmt = $pdo->prepare("
        SELECT

            COALESCE(
                SUM(
                    CASE
                        WHEN dd.trang_thai = 'co_mat'
                        THEN 1 ELSE 0
                    END
                ), 0
            ) AS co_mat,

            COALESCE(
                SUM(
                    CASE
                        WHEN dd.trang_thai = 'vang'
                        THEN 1 ELSE 0
                    END
                ), 0
            ) AS vang,

            COALESCE(
                SUM(
                    CASE
                        WHEN dd.id IS NULL
                        THEN 1 ELSE 0
                    END
                ), 0
            ) AS chua_diem_danh

        FROM tham_gia_clb ql

        INNER JOIN su_kien sk
            ON sk.cau_lac_bo_id = ql.cau_lac_bo_id

        INNER JOIN tham_gia_clb tv
            ON tv.cau_lac_bo_id = sk.cau_lac_bo_id
           AND tv.trang_thai = 'hoat_dong'
           AND tv.ngay_tham_gia <= sk.ngay_to_chuc

        LEFT JOIN diem_danh dd
            ON dd.su_kien_id = sk.id
           AND dd.nguoi_dung_id = tv.nguoi_dung_id

        WHERE ql.nguoi_dung_id = :user_id
          AND ql.trang_thai = 'hoat_dong'
          AND ql.vai_tro IN (
              'quan_tri',
              'chu_nhiem',
              'pho_chu_nhiem'
          )
          AND sk.trang_thai IN (
              'dang_dien_ra',
              'da_ket_thuc'
          )
    ");

    $stmt->execute([
        'user_id' => $userId
    ]);

    $diemDanhQuanLy = $stmt->fetch();

    $quanLyCoMat =
        (int) ($diemDanhQuanLy['co_mat'] ?? 0);

    $quanLyVang =
        (int) ($diemDanhQuanLy['vang'] ?? 0);

    $quanLyChuaDiemDanh =
        (int) ($diemDanhQuanLy['chua_diem_danh'] ?? 0);

    $quanLyDaDiemDanh =
        $quanLyCoMat + $quanLyVang;

    $tyLeDiemDanhQuanLy =
        $quanLyDaDiemDanh > 0
            ? round(
                $quanLyCoMat
                / $quanLyDaDiemDanh
                * 100,
                1
            )
            : null;


    /* =================================================
       8. THỐNG KÊ TỔNG THU - CHI
       Chỉ dành cho CLB có quyền quản lý.
       ================================================= */

    $stmt = $pdo->prepare("
        SELECT

            COALESCE(
                SUM(
                    CASE
                        WHEN tc.loai = 'thu'
                        THEN tc.so_tien
                        ELSE 0
                    END
                ), 0
            ) AS tong_thu,

            COALESCE(
                SUM(
                    CASE
                        WHEN tc.loai = 'chi'
                        THEN tc.so_tien
                        ELSE 0
                    END
                ), 0
            ) AS tong_chi

        FROM thu_chi tc

        INNER JOIN tham_gia_clb tg
            ON tg.cau_lac_bo_id = tc.cau_lac_bo_id

        WHERE tg.nguoi_dung_id = :user_id
          AND tg.trang_thai = 'hoat_dong'
          AND tg.vai_tro IN (
              'quan_tri',
              'chu_nhiem',
              'pho_chu_nhiem'
          )
    ");

    $stmt->execute([
        'user_id' => $userId
    ]);

    $taiChinh = $stmt->fetch();

    $tongThu =
        (float) ($taiChinh['tong_thu'] ?? 0);

    $tongChi =
        (float) ($taiChinh['tong_chi'] ?? 0);

    $soDu = round($tongThu - $tongChi, 2);


    /* =================================================
       9. THỐNG KÊ THU CHI 6 THÁNG GẦN NHẤT
       ================================================= */

    $thangHienTai = new DateTimeImmutable(
        'first day of this month'
    );

    $thangBatDau = $thangHienTai->modify(
        '-5 months'
    );

    $thangKetThuc = $thangHienTai->modify(
        '+1 month'
    );

    $stmt = $pdo->prepare("
        SELECT

            DATE_FORMAT(
                tc.ngay_giao_dich,
                '%Y-%m'
            ) AS thang,

            COALESCE(
                SUM(
                    CASE
                        WHEN tc.loai = 'thu'
                        THEN tc.so_tien
                        ELSE 0
                    END
                ), 0
            ) AS tong_thu,

            COALESCE(
                SUM(
                    CASE
                        WHEN tc.loai = 'chi'
                        THEN tc.so_tien
                        ELSE 0
                    END
                ), 0
            ) AS tong_chi

        FROM thu_chi tc

        INNER JOIN tham_gia_clb tg
            ON tg.cau_lac_bo_id = tc.cau_lac_bo_id

        WHERE tg.nguoi_dung_id = :user_id
          AND tg.trang_thai = 'hoat_dong'
          AND tg.vai_tro IN (
              'quan_tri',
              'chu_nhiem',
              'pho_chu_nhiem'
          )
          AND tc.ngay_giao_dich >= :ngay_bat_dau
          AND tc.ngay_giao_dich < :ngay_ket_thuc

        GROUP BY
            DATE_FORMAT(
                tc.ngay_giao_dich,
                '%Y-%m'
            )

        ORDER BY thang ASC
    ");

    $stmt->execute([
        'user_id' => $userId,

        'ngay_bat_dau' =>
            $thangBatDau->format('Y-m-d'),

        'ngay_ket_thuc' =>
            $thangKetThuc->format('Y-m-d')
    ]);

    $duLieuThuChi = [];

    foreach ($stmt->fetchAll() as $item) {

        $duLieuThuChi[$item['thang']] = [
            'thu' => (float) $item['tong_thu'],
            'chi' => (float) $item['tong_chi']
        ];
    }

    /* Bổ sung các tháng không có giao dịch */

    $thongKeThuChi = [];

    for ($i = 0; $i < 6; $i++) {

        $thang = $thangBatDau->modify(
            '+' . $i . ' months'
        );

        $key = $thang->format('Y-m');

        $thongKeThuChi[] = [

            'thang' => $thang->format('m/Y'),

            'thu' =>
                $duLieuThuChi[$key]['thu'] ?? 0,

            'chi' =>
                $duLieuThuChi[$key]['chi'] ?? 0
        ];
    }


    /* =================================================
       10. DANH SÁCH SỰ KIỆN SẮP DIỄN RA
       ================================================= */

    $stmt = $pdo->prepare("
        SELECT
            sk.id,
            sk.cau_lac_bo_id,
            sk.ten_su_kien,
            sk.ngay_to_chuc,
            sk.gio_bat_dau,
            sk.gio_ket_thuc,
            sk.dia_diem,
            sk.trang_thai,
            clb.ten_clb

        FROM su_kien sk

        INNER JOIN cau_lac_bo clb
            ON clb.id = sk.cau_lac_bo_id

        INNER JOIN tham_gia_clb tg
            ON tg.cau_lac_bo_id = clb.id

        WHERE tg.nguoi_dung_id = :user_id
          AND tg.trang_thai = 'hoat_dong'
          AND sk.trang_thai = 'sap_dien_ra'
          AND sk.ngay_to_chuc >= CURDATE()
          AND sk.ngay_to_chuc >= tg.ngay_tham_gia

        ORDER BY
            sk.ngay_to_chuc ASC,
            sk.gio_bat_dau ASC,
            sk.id ASC

        LIMIT 5
    ");

    $stmt->execute([
        'user_id' => $userId
    ]);

    $suKienSapDienRa = $stmt->fetchAll();


    /* =================================================
       11. TRẢ VỀ TOÀN BỘ DỮ LIỆU DASHBOARD
       ================================================= */

    return [

        'tong_clb' => $tongClb,

        'tong_clb_quan_ly' => $tongClbQuanLy,

        'tong_clb_thanh_vien' =>
            $tongClbThanhVien,

        'co_quyen_quan_ly' =>
            $tongClbQuanLy > 0,

        'tong_luot_thanh_vien' =>
            $tongLuotThanhVien,

        'tong_su_kien' => $tongSuKien,

        'tong_su_kien_sap_dien_ra' =>
            $thongKeSuKien['sap_dien_ra'],

        'thong_ke_vai_tro' =>
            $thongKeVaiTro,

        'thong_ke_thanh_vien' =>
            $thongKeThanhVien,

        'thong_ke_su_kien' =>
            $thongKeSuKien,

        'diem_danh_ca_nhan' => [

            'co_mat' => $caNhanCoMat,

            'vang' => $caNhanVang,

            'chua_diem_danh' =>
                $caNhanChuaDiemDanh,

            'ty_le' =>
                $tyLeDiemDanhCaNhan
        ],

        'diem_danh_quan_ly' => [

            'co_mat' => $quanLyCoMat,

            'vang' => $quanLyVang,

            'chua_diem_danh' =>
                $quanLyChuaDiemDanh,

            'ty_le' =>
                $tyLeDiemDanhQuanLy
        ],

        'tai_chinh' => [

            'tong_thu' => $tongThu,

            'tong_chi' => $tongChi,

            'so_du' => $soDu
        ],

        'thong_ke_thu_chi' =>
            $thongKeThuChi,

        'su_kien_sap_dien_ra' =>
            $suKienSapDienRa
    ];
}
