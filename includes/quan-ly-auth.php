
<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];

/* Kiểm tra tài khoản có quyền quản lý CLB nào không */
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM tham_gia_clb
    WHERE nguoi_dung_id = :user_id
      AND vai_tro IN (
          'quan_tri',
          'chu_nhiem',
          'pho_chu_nhiem'
      )
      AND trang_thai = 'hoat_dong'
");

$stmt->execute([
    'user_id' => $userId
]);

$soClbQuanLy = (int) $stmt->fetchColumn();

/* Tài khoản không có vai trò quản lý */
if ($soClbQuanLy <= 0) {

    http_response_code(403);

    $pageTitle = '403 - Không có quyền truy cập';
    require_once __DIR__ . '/header.php';
    ?>

    <main style="
        min-height: 75vh;
        display: flex;
        justify-content: center;
        align-items: center;
        padding: 24px;
    ">

        <div style="
            width: 100%;
            max-width: 540px;
            padding: 40px 30px;
            background: #ffffff;
            border: 1px solid #dcebe6;
            border-radius: 16px;
            text-align: center;
        ">

            <h1 style="
                font-size: 64px;
                color: #dc3545;
                margin-bottom: 12px;
            ">
                403
            </h1>

            <h2>Không có quyền truy cập</h2>

            <p style="
                color: #64748b;
                line-height: 1.7;
                margin: 20px 0;
            ">
                Trang này chỉ dành cho quản trị,
                chủ nhiệm và phó chủ nhiệm
                câu lạc bộ.
                Tài khoản của bạn không có quyền
                truy cập chức năng này.
            </p>

            <a
                href="index.php"
                class="btn btn-primary"
            >
                Quay về trang chủ
            </a>

        </div>

    </main>

    <?php
    require_once __DIR__ . '/footer.php';
    exit;
}
