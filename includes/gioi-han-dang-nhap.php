
<?php
/*
 * CLUBMANAGER - GIỚI HẠN ĐĂNG NHẬP
 *
 * - Tối đa 5 lần đăng nhập sai trong 15 phút.
 * - Tạm giới hạn đăng nhập trong 15 phút.
 * - Lưu bộ đếm trong database.
 * - Đặt lại bộ đếm khi đăng nhập thành công.
 */

const SO_LAN_DANG_NHAP_TOI_DA = 5;

const THOI_GIAN_DEM_DANG_NHAP = 900;

const THOI_GIAN_KHOA_DANG_NHAP = 900;


/* =====================================================
   1. TẠO KHÓA NHẬN DIỆN
   ===================================================== */

function taoKhoaDangNhap(string $login): string
{
    $login = mb_strtolower(
        trim($login),
        'UTF-8'
    );

    return hash(
        'sha256',
        'clubmanager-login|' . $login
    );
}


/* =====================================================
   2. KIỂM TRA THỜI GIAN KHÓA CÒN LẠI
   ===================================================== */

function kiemTraGioiHanDangNhap(
    PDO $pdo,
    string $khoa
): int {

    $stmt = $pdo->prepare("
        SELECT
            GREATEST(
                0,
                TIMESTAMPDIFF(
                    SECOND,
                    NOW(),
                    khoa_den
                )
            ) AS thoi_gian_con_lai

        FROM gioi_han_dang_nhap

        WHERE khoa = :khoa

        LIMIT 1
    ");

    $stmt->execute([
        'khoa' => $khoa
    ]);

    return max(
        0,
        (int) $stmt->fetchColumn()
    );
}


/* =====================================================
   3. GHI NHẬN ĐĂNG NHẬP SAI
   ===================================================== */

function ghiNhanDangNhapSai(
    PDO $pdo,
    string $khoa
): int {

    try {

        $pdo->beginTransaction();

        /* Tạo bộ đếm nếu chưa tồn tại */

        $stmt = $pdo->prepare("
            INSERT INTO gioi_han_dang_nhap
            (
                khoa,
                so_lan_sai,
                lan_sai_dau,
                khoa_den
            )
            VALUES
            (
                :khoa,
                0,
                NULL,
                NULL
            )

            ON DUPLICATE KEY UPDATE
                khoa = khoa
        ");

        $stmt->execute([
            'khoa' => $khoa
        ]);

        /* Khóa dòng dữ liệu trong giao dịch */

        $stmt = $pdo->prepare("
            SELECT
                so_lan_sai,
                lan_sai_dau,
                khoa_den,
                NOW() AS thoi_gian_hien_tai

            FROM gioi_han_dang_nhap

            WHERE khoa = :khoa

            FOR UPDATE
        ");

        $stmt->execute([
            'khoa' => $khoa
        ]);

        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        $hienTai = strtotime(
            $data['thoi_gian_hien_tai']
        );

        $khoaDen = !empty($data['khoa_den'])
            ? strtotime($data['khoa_den'])
            : 0;

        /* Nếu vẫn đang bị giới hạn */

        if ($khoaDen > $hienTai) {

            $pdo->commit();

            return $khoaDen - $hienTai;
        }

        $lanSaiDau = !empty($data['lan_sai_dau'])
            ? strtotime($data['lan_sai_dau'])
            : 0;

        $soLanSai = (int) $data['so_lan_sai'];

        /* Đặt lại nếu hết khoảng thời gian đếm */

        if (
            $lanSaiDau === 0 ||
            $khoaDen > 0 ||
            ($hienTai - $lanSaiDau)
                >= THOI_GIAN_DEM_DANG_NHAP
        ) {

            $soLanSai = 0;

            $lanSaiDau = $hienTai;
        }

        /* Tăng số lần đăng nhập sai */

        $soLanSai++;

        $khoaDenMoi = null;

        $thoiGianConLai = 0;

        /* Kiểm tra đã vượt giới hạn chưa */

        if (
            $soLanSai >= SO_LAN_DANG_NHAP_TOI_DA
        ) {

            $khoaDenMoi = date(
                'Y-m-d H:i:s',
                $hienTai + THOI_GIAN_KHOA_DANG_NHAP
            );

            $thoiGianConLai =
                THOI_GIAN_KHOA_DANG_NHAP;
        }

        /* Cập nhật bộ đếm */

        $stmt = $pdo->prepare("
            UPDATE gioi_han_dang_nhap

            SET
                so_lan_sai = :so_lan_sai,
                lan_sai_dau = :lan_sai_dau,
                khoa_den = :khoa_den,
                cap_nhat_luc = NOW()

            WHERE khoa = :khoa
        ");

        $stmt->execute([

            'so_lan_sai' => $soLanSai,

            'lan_sai_dau' => date(
                'Y-m-d H:i:s',
                $lanSaiDau
            ),

            'khoa_den' => $khoaDenMoi,

            'khoa' => $khoa
        ]);

        $pdo->commit();

        return $thoiGianConLai;

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();
        }

        throw $ex;
    }
}


/* =====================================================
   4. ĐẶT LẠI KHI ĐĂNG NHẬP THÀNH CÔNG
   ===================================================== */

function datLaiGioiHanDangNhap(
    PDO $pdo,
    string $khoa
): void {

    $stmt = $pdo->prepare("
        DELETE FROM gioi_han_dang_nhap

        WHERE khoa = :khoa
    ");

    $stmt->execute([
        'khoa' => $khoa
    ]);
}


/* =====================================================
   5. TẠO THÔNG BÁO GIỚI HẠN
   ===================================================== */

function thongBaoGioiHanDangNhap(
    int $soGiay
): string {

    $soPhut = max(
        1,
        (int) ceil($soGiay / 60)
    );

    return
        'Bạn đã đăng nhập sai quá nhiều lần. ' .
        'Vui lòng thử lại sau ' .
        $soPhut .
        ' phút.';
}
