<?php
/*
 * CLUBMANAGER - SIDEBAR
 *
 * - Hiển thị menu theo quyền người dùng.
 * - Phân quyền dựa trên vai trò tại từng CLB.
 * - Khám phá câu lạc bộ.
 * - Theo dõi yêu cầu cá nhân.
 * - Xét duyệt yêu cầu tham gia.
 * - Hiển thị số lượng yêu cầu chờ duyệt.
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/database.php';

$activePage = $activePage ?? '';

$userId = (int) ($_SESSION['user_id'] ?? 0);

$coQuyenQuanLy = false;

$coQuyenDuyetYeuCau = false;

$soYeuCauChoDuyet = 0;


/* =====================================================
   1. KIỂM TRA QUYỀN NGƯỜI DÙNG
   ===================================================== */

if ($userId > 0) {

    $stmtSidebar = $pdo->prepare("
        SELECT DISTINCT vai_tro

        FROM tham_gia_clb

        WHERE nguoi_dung_id = :user_id

          AND trang_thai = 'hoat_dong'
    ");

    $stmtSidebar->execute([
        'user_id' => $userId
    ]);

    $danhSachVaiTroSidebar =
        $stmtSidebar->fetchAll(PDO::FETCH_COLUMN);


    /* KIỂM TRA QUYỀN QUẢN LÝ */

    $coQuyenQuanLy = !empty(
        array_intersect(
            $danhSachVaiTroSidebar,
            [
                'quan_tri',
                'chu_nhiem',
                'pho_chu_nhiem'
            ]
        )
    );


    /* KIỂM TRA QUYỀN XÉT DUYỆT */

    $coQuyenDuyetYeuCau = !empty(
        array_intersect(
            $danhSachVaiTroSidebar,
            [
                'quan_tri',
                'chu_nhiem'
            ]
        )
    );


    /* =============================================
       2. ĐẾM YÊU CẦU ĐANG CHỜ DUYỆT
       ============================================= */

    if ($coQuyenDuyetYeuCau) {

        $stmtDemYeuCau = $pdo->prepare("
            SELECT COUNT(*)

            FROM yeu_cau_tham_gia_clb yc

            INNER JOIN tham_gia_clb tg

                ON tg.cau_lac_bo_id =
                   yc.cau_lac_bo_id

            WHERE tg.nguoi_dung_id = :user_id

              AND tg.trang_thai = 'hoat_dong'

              AND tg.vai_tro IN (
                  'quan_tri',
                  'chu_nhiem'
              )

              AND yc.trang_thai = 'cho_duyet'
        ");

        $stmtDemYeuCau->execute([
            'user_id' => $userId
        ]);

        $soYeuCauChoDuyet =
            (int) $stmtDemYeuCau->fetchColumn();
    }
}

?>

<aside class="sidebar">

    <div class="sidebar-logo">

        <h2>ClubManager</h2>

    </div>

    <nav
        class="sidebar-menu"
        aria-label="Menu điều hướng chính"
    >


        <!-- =============================================
             TRANG CHỦ
             ============================================= -->

        <a
            href="index.php"
            class="<?= $activePage === 'index'
                ? 'active'
                : '' ?>"
            <?= $activePage === 'index'
                ? 'aria-current="page"'
                : '' ?>
        >
            Trang chủ
        </a>


        <!-- =============================================
             CÂU LẠC BỘ QUẢN LÝ
             ============================================= -->

        <?php if ($coQuyenQuanLy): ?>

            <a
                href="clb-quan-tri.php"
                class="<?= $activePage === 'clb-quan-tri'
                    ? 'active'
                    : '' ?>"
                <?= $activePage === 'clb-quan-tri'
                    ? 'aria-current="page"'
                    : '' ?>
            >
                Câu lạc bộ quản lý
            </a>

        <?php endif; ?>


        <!-- =============================================
             CÂU LẠC BỘ CỦA TÔI
             ============================================= -->

        <a
            href="clb-cua-toi.php"
            class="<?= $activePage === 'clb-cua-toi'
                ? 'active'
                : '' ?>"
            <?= $activePage === 'clb-cua-toi'
                ? 'aria-current="page"'
                : '' ?>
        >
            Câu lạc bộ của tôi
        </a>


        <!-- =============================================
             KHÁM PHÁ CÂU LẠC BỘ
             ============================================= -->

        <a
            href="kham-pha-clb.php"
            class="<?= $activePage === 'kham-pha-clb'
                ? 'active'
                : '' ?>"
            <?= $activePage === 'kham-pha-clb'
                ? 'aria-current="page"'
                : '' ?>
        >
            Khám phá câu lạc bộ
        </a>


        <!-- =============================================
             YÊU CẦU CỦA TÔI
             ============================================= -->

        <a
            href="yeu-cau-cua-toi.php"
            class="<?= $activePage === 'yeu-cau-cua-toi'
                ? 'active'
                : '' ?>"
            <?= $activePage === 'yeu-cau-cua-toi'
                ? 'aria-current="page"'
                : '' ?>
        >
            Yêu cầu của tôi
        </a>


        <!-- =============================================
             XÉT DUYỆT YÊU CẦU
             CHỈ QUẢN TRỊ VÀ CHỦ NHIỆM
             ============================================= -->

        <?php if ($coQuyenDuyetYeuCau): ?>

            <a
                href="duyet-yeu-cau.php"
                class="sidebar-request-link <?= $activePage === 'duyet-yeu-cau'
                    ? 'active'
                    : '' ?>"
                <?= $activePage === 'duyet-yeu-cau'
                    ? 'aria-current="page"'
                    : '' ?>
            >

                <span>Xét duyệt yêu cầu</span>

                <?php if ($soYeuCauChoDuyet > 0): ?>

                    <span
                        class="sidebar-request-count"
                        aria-label="<?= $soYeuCauChoDuyet ?> yêu cầu chờ duyệt"
                    >

                        <?= $soYeuCauChoDuyet > 99
                            ? '99+'
                            : $soYeuCauChoDuyet ?>

                    </span>

                <?php endif; ?>

            </a>

        <?php endif; ?>


        <!-- =============================================
             QUẢN LÝ THÀNH VIÊN
             ============================================= -->

        <?php if ($coQuyenQuanLy): ?>

            <a
                href="thanh-vien.php"
                class="<?= $activePage === 'thanh-vien'
                    ? 'active'
                    : '' ?>"
                <?= $activePage === 'thanh-vien'
                    ? 'aria-current="page"'
                    : '' ?>
            >
                Thành viên
            </a>

        <?php endif; ?>


        <!-- =============================================
             SỰ KIỆN
             ============================================= -->

        <a
            href="su-kien.php"
            class="<?= $activePage === 'su-kien'
                ? 'active'
                : '' ?>"
            <?= $activePage === 'su-kien'
                ? 'aria-current="page"'
                : '' ?>
        >
            Sự kiện
        </a>


        <!-- =============================================
             CHỨC NĂNG QUẢN LÝ
             ============================================= -->

        <?php if ($coQuyenQuanLy): ?>


            <!-- QUẢN LÝ ĐIỂM DANH -->

            <a
                href="diem-danh.php"
                class="<?= $activePage === 'diem-danh'
                    ? 'active'
                    : '' ?>"
                <?= $activePage === 'diem-danh'
                    ? 'aria-current="page"'
                    : '' ?>
            >
                Quản lý điểm danh
            </a>


            <!-- THU - CHI -->

            <a
                href="thu-chi.php"
                class="<?= $activePage === 'thu-chi'
                    ? 'active'
                    : '' ?>"
                <?= $activePage === 'thu-chi'
                    ? 'aria-current="page"'
                    : '' ?>
            >
                Thu - Chi
            </a>


            <!-- THỐNG KÊ -->

            <a
                href="thong-ke.php"
                class="<?= $activePage === 'thong-ke'
                    ? 'active'
                    : '' ?>"
                <?= $activePage === 'thong-ke'
                    ? 'aria-current="page"'
                    : '' ?>
            >
                Thống kê
            </a>

        <?php endif; ?>


        <!-- =============================================
             ĐIỂM DANH CỦA TÔI
             ============================================= -->

        <a
            href="diem-danh-cua-toi.php"
            class="<?= $activePage === 'diem-danh-cua-toi'
                ? 'active'
                : '' ?>"
            <?= $activePage === 'diem-danh-cua-toi'
                ? 'aria-current="page"'
                : '' ?>
        >
            Điểm danh của tôi
        </a>


        <!-- =============================================
             TÀI KHOẢN CÁ NHÂN
             ============================================= -->

        <?php if ($userId > 0): ?>

            <div
                class="sidebar-divider"
                aria-hidden="true"
            ></div>

            <a
                href="tai-khoan.php"
                class="<?= $activePage === 'tai-khoan'
                    ? 'active'
                    : '' ?>"
                <?= $activePage === 'tai-khoan'
                    ? 'aria-current="page"'
                    : '' ?>
            >
                Tài khoản của tôi
            </a>


            <!-- ĐĂNG XUẤT -->

            <form method="post" action="dang-xuat.php" class="sidebar-logout-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="sidebar-logout-button">Đăng xuất</button>
            </form>

        <?php endif; ?>

    </nav>

</aside>
