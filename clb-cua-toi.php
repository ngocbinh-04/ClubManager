
<?php
/*
 * CLUBMANAGER - CÂU LẠC BỘ CỦA TÔI
 *
 * - Hiển thị các CLB người dùng đang tham gia.
 * - Hiển thị vai trò tại từng CLB.
 * - Hiển thị ngày tham gia và trạng thái CLB.
 * - Chỉ lấy dữ liệu của tài khoản đang đăng nhập.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Câu lạc bộ của tôi - ClubManager';
$activePage = 'clb-cua-toi';


/* =====================================================
   1. LẤY DANH SÁCH CÂU LẠC BỘ
   ===================================================== */

$stmt = $pdo->prepare("
    SELECT
        clb.id,
        clb.ten_clb,
        clb.mo_ta,
        clb.linh_vuc,
        clb.trang_thai,
        tg.vai_tro,
        tg.ngay_tham_gia

    FROM tham_gia_clb tg

    INNER JOIN cau_lac_bo clb
        ON clb.id = tg.cau_lac_bo_id

    WHERE tg.nguoi_dung_id = :user_id
      AND tg.trang_thai = 'hoat_dong'

    ORDER BY clb.id DESC
");

$stmt->execute([
    'user_id' => $userId
]);

$danhSachClb = $stmt->fetchAll();


/* =====================================================
   2. THỐNG KÊ CÂU LẠC BỘ
   ===================================================== */

$tongClb = count($danhSachClb);

$tongQuanLy = 0;

$tongThanhVien = 0;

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

        $tongQuanLy++;

    } else {

        $tongThanhVien++;
    }
}


/* =====================================================
   3. HÀM HỖ TRỢ
   ===================================================== */

function e($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function tenVaiTro($vaiTro)
{
    $labels = [

        'quan_tri' => 'Quản trị',

        'chu_nhiem' => 'Chủ nhiệm',

        'pho_chu_nhiem' => 'Phó chủ nhiệm',

        'thanh_vien' => 'Thành viên'

    ];

    return $labels[$vaiTro] ?? 'Thành viên';
}

function lopVaiTro($vaiTro)
{
    $classes = [

        'quan_tri' => 'profile-role-admin',

        'chu_nhiem' => 'profile-role-leader',

        'pho_chu_nhiem' => 'profile-role-deputy',

        'thanh_vien' => 'profile-role-member'

    ];

    return $classes[$vaiTro]
        ?? 'profile-role-member';
}

function dinhDangNgay($value)
{
    if (empty($value)) {
        return 'Chưa cập nhật';
    }

    $timestamp = strtotime($value);

    return $timestamp !== false
        ? date('d/m/Y', $timestamp)
        : 'Chưa cập nhật';
}


/* =====================================================
   4. HEADER
   ===================================================== */

require_once __DIR__ . '/includes/header.php';

?>

<div class="app-layout">

    <?php
    require_once __DIR__ . '/includes/sidebar.php';
    ?>

    <main class="main-content">


        <!-- TIÊU ĐỀ TRANG -->

        <section class="page-header">

            <div>

                <h1>Câu lạc bộ của tôi</h1>

                <p>
                    Theo dõi các câu lạc bộ bạn đang
                    tham gia và vai trò của mình.
                </p>

            </div>

            <a
                href="index.php"
                class="btn btn-secondary"
            >

                Về trang chủ

            </a>

        </section>


        <!-- THỐNG KÊ TỔNG QUAN -->

        <section class="dashboard-overview">

            <div class="dashboard-stat dashboard-stat-green">

                <span class="dashboard-stat-label">

                    Tổng câu lạc bộ

                </span>

                <strong class="dashboard-stat-value">

                    <?= $tongClb ?>

                </strong>

                <span class="dashboard-stat-note">

                    Các CLB đang tham gia

                </span>

            </div>


            <div class="dashboard-stat dashboard-stat-blue">

                <span class="dashboard-stat-label">

                    CLB tôi quản lý

                </span>

                <strong class="dashboard-stat-value">

                    <?= $tongQuanLy ?>

                </strong>

                <span class="dashboard-stat-note">

                    Quản trị và ban chủ nhiệm

                </span>

            </div>


            <div class="dashboard-stat dashboard-stat-orange">

                <span class="dashboard-stat-label">

                    CLB với vai trò thành viên

                </span>

                <strong class="dashboard-stat-value">

                    <?= $tongThanhVien ?>

                </strong>

                <span class="dashboard-stat-note">

                    Thành viên thông thường

                </span>

            </div>

        </section>


        <!-- DANH SÁCH CÂU LẠC BỘ -->

        <section class="content-section">

            <div class="section-header">

                <div>

                    <h2>Danh sách câu lạc bộ</h2>

                    <p>

                        Bạn đang tham gia
                        <?= $tongClb ?>
                        câu lạc bộ.

                    </p>

                </div>

            </div>


            <?php if (!empty($danhSachClb)): ?>

                <div class="card-grid">

                    <?php foreach ($danhSachClb as $clb): ?>

                        <article class="card club-card">


                            <!-- TÊN VÀ TRẠNG THÁI -->

                            <div class="club-card-header">

                                <h3>

                                    <?= e($clb['ten_clb']) ?>

                                </h3>

                                <span class="badge <?= $clb['trang_thai'] === 'hoat_dong'
                                    ? 'badge-success'
                                    : 'badge-warning' ?>">

                                    <?= $clb['trang_thai'] === 'hoat_dong'
                                        ? 'Hoạt động'
                                        : 'Tạm dừng' ?>

                                </span>

                            </div>


                            <!-- VAI TRÒ -->

                            <p>

                                <strong>Vai trò:</strong>

                                <span class="profile-role <?= e(
                                    lopVaiTro($clb['vai_tro'])
                                ) ?>">

                                    <?= e(
                                        tenVaiTro($clb['vai_tro'])
                                    ) ?>

                                </span>

                            </p>


                            <!-- LĨNH VỰC -->

                            <p>

                                <strong>Lĩnh vực:</strong>

                                <?= e(
                                    $clb['linh_vuc']
                                    ?: 'Chưa cập nhật'
                                ) ?>

                            </p>


                            <!-- NGÀY THAM GIA -->

                            <p>

                                <strong>Ngày tham gia:</strong>

                                <?= e(dinhDangNgay(
                                    $clb['ngay_tham_gia']
                                )) ?>

                            </p>


                            <!-- MÔ TẢ -->

                            <p>

                                <?= e(
                                    $clb['mo_ta']
                                    ?: 'Chưa có mô tả.'
                                ) ?>

                            </p>


                            <!-- CÁC NÚT THAO TÁC -->

                            <div class="card-actions">

                                <a
                                    href="chi-tiet-clb.php?id=<?= (int) $clb['id'] ?>"
                                    class="btn btn-primary"
                                >

                                    Xem câu lạc bộ

                                </a>

                                <?php if (in_array(
                                    $clb['vai_tro'],
                                    $vaiTroQuanLy,
                                    true
                                )): ?>

                                    <a
                                        href="clb-quan-tri.php"
                                        class="btn btn-secondary"
                                    >

                                        Quản lý

                                    </a>

                                <?php endif; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty-state">

                    <p>

                        Bạn chưa tham gia
                        câu lạc bộ nào.

                    </p>

                    <a
                        href="them-clb.php"
                        class="btn btn-primary"
                    >

                        + Tạo câu lạc bộ

                    </a>

                </div>

            <?php endif; ?>

        </section>

    </main>

</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
