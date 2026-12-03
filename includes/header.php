<?php
/*
 * CLUBMANAGER - HEADER
 *
 * - Sử dụng cấu hình Session dùng chung.
 * - Hiển thị thông tin người dùng.
 * - Liên kết đến trang hồ sơ cá nhân.
 * - Thống nhất đường dẫn tài nguyên CSS.
 * - Tự động cập nhật phiên bản CSS bằng filemtime().
 */

require_once __DIR__ . '/session.php';

$pageTitle = $pageTitle ?? 'ClubManager';

$userName = $_SESSION['ho_ten'] ?? 'Người dùng';

$userEmail = $_SESSION['email'] ?? '';

$daDangNhap = isset($_SESSION['user_id']);


/* =====================================================
   1. CẤU HÌNH ĐƯỜNG DẪN WEBSITE
   ===================================================== */

$basePath = dirname(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php'));
$baseUrl = rtrim($basePath, '/') . '/';
if ($baseUrl === './' || $baseUrl === '//') {
    $baseUrl = '/';
}
if ($daDangNhap && (!is_string($_SESSION['csrf_token'] ?? null) || $_SESSION['csrf_token'] === '')) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/* =====================================================
   2. TỰ ĐỘNG CẬP NHẬT PHIÊN BẢN CSS
   ===================================================== */

$cssFile = __DIR__ . '/../css/style.css';

$cssVersion = is_file($cssFile)
    ? (string) filemtime($cssFile)
    : '1.0';

$cssUrl = $baseUrl . 'css/style.css?v=' . $cssVersion;


/* =====================================================
   3. TẠO AVATAR BẰNG CHỮ CÁI
   ===================================================== */

$avatar = trim($userName) !== ''
    ? mb_strtoupper(
        mb_substr(
            trim($userName),
            0,
            1,
            'UTF-8'
        ),
        'UTF-8'
    )
    : 'U';

?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        <?= htmlspecialchars(
            $pageTitle,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        ) ?>
    </title>

    <!-- CSS CLUBMANAGER -->

    <link
        rel="stylesheet"
        href="<?= htmlspecialchars(
            $cssUrl,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        ) ?>"
    >

</head>

<body>

<header class="topbar">

    <div class="topbar-left">

        <!-- LOGO CLUBMANAGER -->

        <h2>

            <a
                href="<?= $baseUrl ?>index.php"
                title="Về trang chủ ClubManager"
                style="
                    color: inherit;
                    text-decoration: none;
                    cursor: pointer;
                "
            >

                ClubManager

            </a>

        </h2>

    </div>


    <!-- THÔNG TIN NGƯỜI DÙNG -->

    <div class="topbar-right">

        <?php if ($daDangNhap): ?>

            <!-- LIÊN KẾT HỒ SƠ CÁ NHÂN -->

            <a
                href="<?= $baseUrl ?>tai-khoan.php"
                class="header-profile-link"
                title="Xem tài khoản của tôi"
                aria-label="Xem tài khoản của tôi"
            >

                <!-- AVATAR -->

                <div
                    class="header-profile-avatar"
                    aria-hidden="true"
                >

                    <?= htmlspecialchars(
                        $avatar,
                        ENT_QUOTES | ENT_SUBSTITUTE,
                        'UTF-8'
                    ) ?>

                </div>


                <!-- HỌ TÊN VÀ EMAIL -->

                <div class="user-info">

                    <strong>

                        <?= htmlspecialchars(
                            $userName,
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8'
                        ) ?>

                    </strong>

                    <?php if ($userEmail !== ''): ?>

                        <span>

                            <?= htmlspecialchars(
                                $userEmail,
                                ENT_QUOTES | ENT_SUBSTITUTE,
                                'UTF-8'
                            ) ?>

                        </span>

                    <?php endif; ?>

                </div>


                <!-- MŨI TÊN CHUYỂN ĐẾN HỒ SƠ -->

                <span
                    class="header-profile-arrow"
                    aria-hidden="true"
                >

                    &#8250;

                </span>

            </a>


            <!-- NÚT ĐĂNG XUẤT -->

            <form method="post" action="<?= htmlspecialchars($baseUrl . 'dang-xuat.php', ENT_QUOTES, 'UTF-8') ?>" style="margin:0;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary">Đăng xuất</button>
            </form>

        <?php endif; ?>

    </div>

</header>
