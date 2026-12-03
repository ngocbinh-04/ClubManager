
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Quản lý câu lạc bộ';
$activePage = 'clb-quan-tri';

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function tenVaiTro($vaiTro) {
    $labels = [
        'quan_tri' => 'Quản trị',
        'chu_nhiem' => 'Chủ nhiệm',
        'pho_chu_nhiem' => 'Phó chủ nhiệm',
        'thanh_vien' => 'Thành viên'
    ];

    return $labels[$vaiTro] ?? 'Thành viên';
}

/* Danh sách CLB mà người đăng nhập có quyền quản lý */
$stmt = $pdo->prepare("
    SELECT
        clb.id,
        clb.ten_clb,
        clb.linh_vuc,
        clb.ngay_thanh_lap,
        clb.trang_thai,
        tg.vai_tro
    FROM cau_lac_bo clb
    INNER JOIN tham_gia_clb tg
        ON clb.id = tg.cau_lac_bo_id
    WHERE tg.nguoi_dung_id = :user_id
      AND tg.trang_thai = 'hoat_dong'
      AND tg.vai_tro IN (
          'quan_tri',
          'chu_nhiem',
          'pho_chu_nhiem'
      )
    ORDER BY clb.id DESC
");

$stmt->execute([
    'user_id' => $userId
]);

$danhSachClb = $stmt->fetchAll();

$successMessages = [
    'them' => 'Thêm câu lạc bộ thành công.',
    'sua' => 'Cập nhật câu lạc bộ thành công.',
    'xoa' => 'Xóa câu lạc bộ thành công.'
];

$success = $_GET['success'] ?? '';

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <section class="page-header">
            <div>
                <h1>Quản lý câu lạc bộ</h1>
                <p>
                    Danh sách các câu lạc bộ bạn có quyền quản lý.
                </p>
            </div>

            <a href="them-clb.php" class="btn btn-primary">
                + Thêm câu lạc bộ
            </a>
        </section>

        <?php if (is_string($success) && isset($successMessages[$success])): ?>

            <div class="alert-success">
                <?= e($successMessages[$success]) ?>
            </div>

        <?php endif; ?>

        <?php if ($danhSachClb): ?>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Tên câu lạc bộ</th>
                            <th>Lĩnh vực</th>
                            <th>Ngày thành lập</th>
                            <th>Vai trò của bạn</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($danhSachClb as $clb): ?>

                            <?php
                            $clbId = (int) $clb['id'];
                            $vaiTroClb = $clb['vai_tro'];

                            /* Quản trị và chủ nhiệm được sửa CLB */
                            $coQuyenSua = in_array(
                                $vaiTroClb,
                                ['quan_tri', 'chu_nhiem'],
                                true
                            );

                            /* Chỉ quản trị được xóa CLB */
                            $coQuyenXoa =
                                $vaiTroClb === 'quan_tri';
                            ?>

                            <tr>

                                <td>
                                    <?= $clbId ?>
                                </td>

                                <td>
                                    <?= e($clb['ten_clb']) ?>
                                </td>

                                <td>
                                    <?= e($clb['linh_vuc']) ?>
                                </td>

                                <td>
                                    <?= $clb['ngay_thanh_lap']
                                        ? e($clb['ngay_thanh_lap'])
                                        : 'Chưa cập nhật' ?>
                                </td>

                                <td>

                                    <span class="badge">
                                        <?= e(tenVaiTro($vaiTroClb)) ?>
                                    </span>

                                </td>

                                <td>

                                    <?php if ($clb['trang_thai'] === 'hoat_dong'): ?>

                                        <span class="badge badge-success">
                                            Hoạt động
                                        </span>

                                    <?php else: ?>

                                        <span class="badge badge-warning">
                                            Tạm dừng
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div
                                        style="
                                            display:flex;
                                            align-items:center;
                                            gap:8px;
                                            flex-wrap:wrap;
                                        "
                                    >

                                        <a
                                            href="chi-tiet-clb.php?id=<?= $clbId ?>"
                                            class="btn"
                                        >
                                            Xem
                                        </a>

                                        <?php if ($coQuyenSua): ?>

                                            <a
                                                href="sua-clb.php?id=<?= $clbId ?>"
                                                class="btn"
                                            >
                                                Sửa
                                            </a>

                                        <?php endif; ?>

                                        <?php if ($coQuyenXoa): ?>

                                            <a
                                                href="xoa-clb.php?id=<?= $clbId ?>"
                                                class="btn"
                                            >
                                                Xóa
                                            </a>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="empty-state">

                <p>
                    Bạn chưa có quyền quản lý câu lạc bộ nào.
                </p>

                <a
                    href="them-clb.php"
                    class="btn btn-primary"
                >
                    + Tạo câu lạc bộ
                </a>

            </div>

        <?php endif; ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
