
<?php
/*
 * CLUBMANAGER - TỰ ĐỘNG CẬP NHẬT TRẠNG THÁI SỰ KIỆN
 */

function capNhatTrangThaiSuKien(PDO $pdo, int $clbId): void
{
    if ($clbId <= 0) {
        throw new InvalidArgumentException(
            'Mã câu lạc bộ không hợp lệ.'
        );
    }

    $stmt = $pdo->prepare("
        UPDATE su_kien

        SET trang_thai = CASE

            WHEN NOW() >= TIMESTAMP(
                ngay_to_chuc,
                COALESCE(gio_ket_thuc, '24:00:00')
            )
            THEN 'da_ket_thuc'

            WHEN NOW() >= TIMESTAMP(
                ngay_to_chuc,
                COALESCE(gio_bat_dau, '00:00:00')
            )
            THEN 'dang_dien_ra'

            ELSE 'sap_dien_ra'

        END

        WHERE cau_lac_bo_id = :clb_id
          AND trang_thai <> 'da_huy'
    ");

    $stmt->execute([
        'clb_id' => $clbId
    ]);
}

function tenTrangThaiSuKien(string $trangThai): string
{
    $danhSach = [
        'sap_dien_ra' => 'Sắp diễn ra',
        'dang_dien_ra' => 'Đang diễn ra',
        'da_ket_thuc' => 'Đã kết thúc',
        'da_huy' => 'Đã hủy'
    ];

    return $danhSach[$trangThai] ?? 'Không xác định';
}

function lopTrangThaiSuKien(string $trangThai): string
{
    $danhSach = [
        'sap_dien_ra' => 'badge-warning',
        'dang_dien_ra' => 'badge-success',
        'da_ket_thuc' => '',
        'da_huy' => 'badge-danger'
    ];

    return $danhSach[$trangThai] ?? '';
}
