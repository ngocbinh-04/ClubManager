
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/trang-thai-su-kien.php';

$userId = (int) $_SESSION['user_id'];

$clbId = filter_input(
    INPUT_GET,
    'clb_id',
    FILTER_VALIDATE_INT
);

$suKienId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

/* =====================================================
   1. HÀM HỖ TRỢ
   ===================================================== */

function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function ngayHopLe($value) {

    if (
        !is_string($value) ||
        !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)
    ) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value
    );

    return $date !== false
        && $date->format('Y-m-d') === $value
        && (int)$date->format('Y') >= 1000;
}

function gioHopLe($value) {

    return $value === '' || (
        is_string($value) &&
        preg_match(
            '/^([01][0-9]|2[0-3]):[0-5][0-9]$/D',
            $value
        ) === 1
    );
}

/* =====================================================
   2. BẢO MẬT CSRF VÀ KIỂM TRA ĐẦU VÀO
   ===================================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (
    !$clbId ||
    !$suKienId ||
    $clbId <= 0 ||
    $suKienId <= 0
) {
    http_response_code(400);
    exit('Thông tin sự kiện không hợp lệ.');
}

/* =====================================================
   3. KIỂM TRA QUYỀN SỬA SỰ KIỆN
   ===================================================== */

$stmtClb = $pdo->prepare("
    SELECT
        clb.id,
        clb.ten_clb,
        tg.vai_tro

    FROM cau_lac_bo clb

    INNER JOIN tham_gia_clb tg
        ON clb.id = tg.cau_lac_bo_id

    WHERE clb.id = :clb_id
      AND tg.nguoi_dung_id = :user_id
      AND tg.trang_thai = 'hoat_dong'
      AND tg.vai_tro IN (
          'quan_tri',
          'chu_nhiem',
          'pho_chu_nhiem'
      )

    LIMIT 1
");

$stmtClb->execute([
    'clb_id' => $clbId,
    'user_id' => $userId
]);

$clb = $stmtClb->fetch();

if (!$clb) {
    http_response_code(403);
    exit('Bạn không có quyền sửa sự kiện của CLB này.');
}

$vaiTroClb = $clb['vai_tro'];

$tenVaiTro = [
    'quan_tri' => 'Quản trị',
    'chu_nhiem' => 'Chủ nhiệm',
    'pho_chu_nhiem' => 'Phó chủ nhiệm'
];

/* =====================================================
   4. TỰ ĐỘNG CẬP NHẬT TRẠNG THÁI HIỆN TẠI
   ===================================================== */

try {

    capNhatTrangThaiSuKien(
        $pdo,
        $clbId
    );

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    http_response_code(500);

    exit('Không thể cập nhật trạng thái sự kiện.');
}

/* =====================================================
   5. LẤY THÔNG TIN SỰ KIỆN
   ===================================================== */

$stmtEvent = $pdo->prepare("
    SELECT *

    FROM su_kien

    WHERE id = :id
      AND cau_lac_bo_id = :clb_id

    LIMIT 1
");

$stmtEvent->execute([
    'id' => $suKienId,
    'clb_id' => $clbId
]);

$suKien = $stmtEvent->fetch();

if (!$suKien) {

    http_response_code(404);

    exit('Không tìm thấy sự kiện.');
}

$trangThaiHienTai = $suKien['trang_thai'];

/* =====================================================
   6. KHỞI TẠO DỮ LIỆU
   ===================================================== */

$data = [
    'ten_su_kien' => $suKien['ten_su_kien'],

    'mo_ta' => $suKien['mo_ta'] ?? '',

    'ngay_to_chuc' => $suKien['ngay_to_chuc'],

    'gio_bat_dau' => substr(
        $suKien['gio_bat_dau'] ?? '',
        0,
        5
    ),

    'gio_ket_thuc' => substr(
        $suKien['gio_ket_thuc'] ?? '',
        0,
        5
    ),

    'dia_diem' => $suKien['dia_diem'] ?? ''
];

$cheDoTrangThai = 'giu_nguyen';

$errors = [];

/* =====================================================
   7. XỬ LÝ CẬP NHẬT SỰ KIỆN
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* Kiểm tra CSRF */

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {

        $errors[] = 'Biểu mẫu không hợp lệ. Hãy tải lại trang.';
    }

    /* Nhận dữ liệu từ biểu mẫu */

    foreach ($data as $key => $value) {

        $incoming = $_POST[$key] ?? '';

        if (!is_string($incoming)) {

            $errors[] = 'Dữ liệu gửi lên không hợp lệ.';

            $incoming = '';
        }

        $data[$key] = trim($incoming);
    }

    /* Kiểm tra chế độ trạng thái */

    $cheDoTrangThai = $_POST['che_do_trang_thai'] ?? '';

    if (
        !is_string($cheDoTrangThai) ||
        !in_array(
            $cheDoTrangThai,
            [
                'giu_nguyen',
                'tu_dong',
                'da_huy'
            ],
            true
        )
    ) {

        $errors[] = 'Chế độ trạng thái không hợp lệ.';

        $cheDoTrangThai = 'giu_nguyen';
    }

    /* Kiểm tra tên sự kiện */

    if (
        $data['ten_su_kien'] === '' ||
        mb_strlen($data['ten_su_kien']) > 150
    ) {

        $errors[] = 'Tên sự kiện phải có từ 1 đến 150 ký tự.';
    }

    /* Kiểm tra ngày tổ chức */

    if (!ngayHopLe($data['ngay_to_chuc'])) {

        $errors[] = 'Ngày tổ chức không hợp lệ.';
    }

    /* Kiểm tra giờ bắt đầu và kết thúc */

    if (
        !gioHopLe($data['gio_bat_dau']) ||
        !gioHopLe($data['gio_ket_thuc'])
    ) {

        $errors[] = 'Giờ tổ chức không hợp lệ.';

    } else {

        $gioBatDauKiemTra =
            $data['gio_bat_dau'] !== ''
                ? $data['gio_bat_dau']
                : '00:00';

        $gioKetThucKiemTra =
            $data['gio_ket_thuc'] !== ''
                ? $data['gio_ket_thuc']
                : '24:00';

        if ($gioKetThucKiemTra <= $gioBatDauKiemTra) {

            $errors[] = 'Giờ kết thúc phải sau giờ bắt đầu.';
        }
    }

    /* Kiểm tra địa điểm */

    if (mb_strlen($data['dia_diem']) > 200) {

        $errors[] = 'Địa điểm không được vượt quá 200 ký tự.';
    }

    /* =================================================
       8. LƯU THAY ĐỔI
       ================================================= */

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            /* Kiểm tra lại quyền trước khi cập nhật */

            $stmtQuyen = $pdo->prepare("
                SELECT vai_tro

                FROM tham_gia_clb

                WHERE cau_lac_bo_id = :clb_id
                  AND nguoi_dung_id = :user_id
                  AND trang_thai = 'hoat_dong'
                  AND vai_tro IN (
                      'quan_tri',
                      'chu_nhiem',
                      'pho_chu_nhiem'
                  )

                LIMIT 1
                FOR UPDATE
            ");

            $stmtQuyen->execute([
                'clb_id' => $clbId,
                'user_id' => $userId
            ]);

            $quyenHienTai = $stmtQuyen->fetchColumn();

            if (!$quyenHienTai) {

                $pdo->rollBack();

                http_response_code(403);

                exit('Bạn không còn quyền sửa sự kiện này.');
            }

            /* Khóa bản ghi sự kiện */

            $stmtLock = $pdo->prepare("
                SELECT
                    id,
                    trang_thai

                FROM su_kien

                WHERE id = :id
                  AND cau_lac_bo_id = :clb_id

                LIMIT 1
                FOR UPDATE
            ");

            $stmtLock->execute([
                'id' => $suKienId,
                'clb_id' => $clbId
            ]);

            $suKienKhoa = $stmtLock->fetch();

            if (!$suKienKhoa) {

                $pdo->rollBack();

                http_response_code(404);

                exit('Sự kiện không còn tồn tại.');
            }

            /* =========================================
               9. XÁC ĐỊNH CHẾ ĐỘ TRẠNG THÁI
               ========================================= */

            if ($cheDoTrangThai === 'da_huy') {

                /*
                 * Hủy sự kiện nhưng không xóa dữ liệu.
                 */

                $trangThaiMoi = 'da_huy';

            } elseif ($cheDoTrangThai === 'tu_dong') {

                /*
                 * Khôi phục chế độ tự động.
                 * Trạng thái thực tế được tính lại
                 * sau khi cập nhật ngày giờ.
                 */

                $trangThaiMoi = 'sap_dien_ra';

            } else {

                /*
                 * Giữ nguyên trạng thái đã hủy nếu có.
                 * Các trạng thái khác vẫn được tính tự động.
                 */

                $trangThaiMoi = $suKienKhoa['trang_thai'];
            }

            /* =========================================
               10. CẬP NHẬT THÔNG TIN SỰ KIỆN
               ========================================= */

            $stmtUpdate = $pdo->prepare("
                UPDATE su_kien

                SET
                    ten_su_kien = :ten,
                    mo_ta = :mo_ta,
                    ngay_to_chuc = :ngay,
                    gio_bat_dau = :gio_bat_dau,
                    gio_ket_thuc = :gio_ket_thuc,
                    dia_diem = :dia_diem,
                    trang_thai = :trang_thai

                WHERE id = :id
                  AND cau_lac_bo_id = :clb_id
            ");

            $stmtUpdate->execute([
                'ten' => $data['ten_su_kien'],

                'mo_ta' => $data['mo_ta'],

                'ngay' => $data['ngay_to_chuc'],

                'gio_bat_dau' =>
                    $data['gio_bat_dau'] ?: null,

                'gio_ket_thuc' =>
                    $data['gio_ket_thuc'] ?: null,

                'dia_diem' => $data['dia_diem'],

                'trang_thai' => $trangThaiMoi,

                'id' => $suKienId,

                'clb_id' => $clbId
            ]);

            /*
             * Tính lại trạng thái theo ngày giờ.
             * Hàm này không thay đổi sự kiện đã hủy.
             */

            capNhatTrangThaiSuKien(
                $pdo,
                $clbId
            );

            $pdo->commit();

            header(
                'Location: su-kien.php?clb_id='
                . $clbId
                . '&success=sua'
            );

            exit;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($ex->getMessage());

            $errors[] = 'Không thể cập nhật sự kiện. Vui lòng thử lại.';
        }
    }
}

/* =====================================================
   11. THÔNG TIN TRANG
   ===================================================== */

$pageTitle = 'Sửa sự kiện';
$activePage = 'su-kien';

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <section class="page-header">

            <div>

                <h1>Sửa sự kiện</h1>

                <p>
                    CLB:

                    <strong>
                        <?= e($clb['ten_clb']) ?>
                    </strong>
                </p>

                <p>
                    Đang chỉnh sửa:

                    <strong>
                        <?= e($suKien['ten_su_kien']) ?>
                    </strong>
                </p>

                <p>
                    Vai trò của bạn:

                    <span class="badge">

                        <?= e($tenVaiTro[$vaiTroClb]) ?>

                    </span>
                </p>

                <p>
                    Trạng thái hiện tại:

                    <span class="badge <?= e(
                        lopTrangThaiSuKien($trangThaiHienTai)
                    ) ?>">

                        <?= e(
                            tenTrangThaiSuKien($trangThaiHienTai)
                        ) ?>

                    </span>
                </p>

            </div>

            <a
                href="su-kien.php?clb_id=<?= $clbId ?>"
                class="btn"
            >
                Quay lại
            </a>

        </section>

        <!-- THÔNG BÁO LỖI -->

        <?php foreach ($errors as $error): ?>

            <div class="alert-error" role="alert">

                <?= e($error) ?>

            </div>

        <?php endforeach; ?>

        <!-- THÔNG BÁO SỰ KIỆN ĐÃ HỦY -->

        <?php if ($trangThaiHienTai === 'da_huy'): ?>

            <div class="alert-error">

                Sự kiện này đã bị hủy.
                Dữ liệu sự kiện và điểm danh hiện có
                vẫn được giữ nguyên.

                Bạn có thể khôi phục sự kiện bằng cách
                chọn chế độ Tự động cập nhật trạng thái.

            </div>

        <?php endif; ?>

        <div class="card">

            <form
                method="POST"
                action="sua-su-kien.php?id=<?= $suKienId ?>&amp;clb_id=<?= $clbId ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <!-- TÊN SỰ KIỆN -->

                <div class="form-group">

                    <label for="ten_su_kien">
                        Tên sự kiện *
                    </label>

                    <input
                        id="ten_su_kien"
                        type="text"
                        name="ten_su_kien"
                        maxlength="150"
                        value="<?= e($data['ten_su_kien']) ?>"
                        required
                    >

                </div>

                <!-- NGÀY TỔ CHỨC -->

                <div class="form-group">

                    <label for="ngay_to_chuc">
                        Ngày tổ chức *
                    </label>

                    <input
                        id="ngay_to_chuc"
                        type="date"
                        name="ngay_to_chuc"
                        min="1000-01-01"
                        max="9999-12-31"
                        value="<?= e($data['ngay_to_chuc']) ?>"
                        required
                    >

                </div>

                <!-- GIỜ BẮT ĐẦU -->

                <div class="form-group">

                    <label for="gio_bat_dau">
                        Giờ bắt đầu
                    </label>

                    <input
                        id="gio_bat_dau"
                        type="time"
                        name="gio_bat_dau"
                        value="<?= e($data['gio_bat_dau']) ?>"
                    >

                    <small style="color:#64748b;">

                        Nếu để trống, hệ thống sẽ tính
                        từ 00:00 của ngày tổ chức.

                    </small>

                </div>

                <!-- GIỜ KẾT THÚC -->

                <div class="form-group">

                    <label for="gio_ket_thuc">
                        Giờ kết thúc
                    </label>

                    <input
                        id="gio_ket_thuc"
                        type="time"
                        name="gio_ket_thuc"
                        value="<?= e($data['gio_ket_thuc']) ?>"
                    >

                    <small style="color:#64748b;">

                        Nếu để trống, sự kiện được tính
                        là kết thúc vào cuối ngày tổ chức.

                    </small>

                </div>

                <!-- ĐỊA ĐIỂM -->

                <div class="form-group">

                    <label for="dia_diem">
                        Địa điểm
                    </label>

                    <input
                        id="dia_diem"
                        type="text"
                        name="dia_diem"
                        maxlength="200"
                        value="<?= e($data['dia_diem']) ?>"
                    >

                </div>

                <!-- TRẠNG THÁI SỰ KIỆN -->

                <div class="form-group">

                    <label for="che_do_trang_thai">
                        Chế độ trạng thái
                    </label>

                    <select
                        name="che_do_trang_thai"
                        id="che_do_trang_thai"
                        required
                    >

                        <option
                            value="giu_nguyen"

                            <?= $cheDoTrangThai === 'giu_nguyen'
                                ? 'selected'
                                : '' ?>
                        >
                            Giữ nguyên chế độ hiện tại
                        </option>

                        <option
                            value="tu_dong"

                            <?= $cheDoTrangThai === 'tu_dong'
                                ? 'selected'
                                : '' ?>
                        >
                            Tự động cập nhật trạng thái
                            (Khôi phục nếu đã hủy)
                        </option>

                        <option
                            value="da_huy"

                            <?= $cheDoTrangThai === 'da_huy'
                                ? 'selected'
                                : '' ?>
                        >
                            Hủy sự kiện
                        </option>

                    </select>

                    <div style="
                        padding:15px;
                        margin-top:12px;
                        background:#edf8f4;
                        border:1px solid #cce8df;
                        border-radius:8px;
                    ">

                        <strong style="color:#23836b;">
                            Cơ chế cập nhật tự động
                        </strong>

                        <p style="
                            margin:8px 0;
                            color:#64748b;
                            font-size:14px;
                        ">

                            Trạng thái Sắp diễn ra,
                            Đang diễn ra và Đã kết thúc
                            được xác định theo ngày giờ tổ chức.

                            Sự kiện đã hủy chỉ được khôi phục
                            khi người quản lý chọn chế độ
                            Tự động cập nhật trạng thái.

                        </p>

                        <div style="
                            display:flex;
                            flex-wrap:wrap;
                            gap:8px;
                        ">

                            <span class="badge badge-warning">
                                Sắp diễn ra
                            </span>

                            <span class="badge badge-success">
                                Đang diễn ra
                            </span>

                            <span class="badge">
                                Đã kết thúc
                            </span>

                            <span class="badge badge-danger">
                                Đã hủy
                            </span>

                        </div>

                    </div>

                </div>

                <!-- MÔ TẢ -->

                <div class="form-group">

                    <label for="mo_ta">
                        Mô tả
                    </label>

                    <textarea
                        id="mo_ta"
                        name="mo_ta"
                        rows="5"
                    ><?= e($data['mo_ta']) ?></textarea>

                </div>

                <!-- NÚT THAO TÁC -->

                <button
                    class="btn btn-primary"
                    type="submit"
                    onclick="
                        if (
                            document.getElementById(
                                'che_do_trang_thai'
                            ).value === 'da_huy'
                        ) {
                            return confirm(
                                'Bạn có chắc chắn muốn hủy sự kiện này không?'
                            );
                        }
                    "
                >
                    Lưu thay đổi
                </button>

                <a
                    href="su-kien.php?clb_id=<?= $clbId ?>"
                    class="btn"
                >
                    Hủy
                </a>

            </form>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
