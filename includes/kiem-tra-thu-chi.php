
<?php

/* =====================================================
   1. KIỂM TRA DỮ LIỆU GIAO DỊCH THU - CHI
   ===================================================== */

function kiemTraGiaoDich(array $input): array
{
    $errors = [];

    $data = [
        'loai' => '',
        'noi_dung' => '',
        'so_tien' => '',
        'ngay_giao_dich' => '',
        'ghi_chu' => ''
    ];

    foreach ($data as $key => $default) {

        $value = $input[$key] ?? '';

        if (!is_string($value)) {

            $errors[] = 'Dữ liệu gửi lên không hợp lệ.';

            $value = '';
        }

        $data[$key] = trim($value);
    }

    /* Kiểm tra loại giao dịch */

    if (!in_array(
        $data['loai'],
        ['thu', 'chi'],
        true
    )) {
        $errors[] = 'Loại giao dịch không hợp lệ.';
    }

    /* Kiểm tra nội dung */

    if (
        $data['noi_dung'] === '' ||
        mb_strlen($data['noi_dung']) > 255
    ) {
        $errors[] = 'Nội dung phải có từ 1 đến 255 ký tự.';
    }

    /* Số tiền VND nguyên dương, phù hợp DECIMAL(15,2) */

    if (
        !preg_match('/^[0-9]{1,13}$/D', $data['so_tien']) ||
        ltrim($data['so_tien'], '0') === ''
    ) {

        $errors[] = 'Số tiền phải là số nguyên dương, không vượt quá 13 chữ số.';

    } else {

        $data['so_tien'] = ltrim(
            $data['so_tien'],
            '0'
        );
    }

    /* Kiểm tra ngày giao dịch */

    $ngayHopLe = false;

    if (preg_match(
        '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',
        $data['ngay_giao_dich']
    )) {

        $ngay = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $data['ngay_giao_dich']
        );

        $ngayHopLe =
            $ngay !== false
            && $ngay->format('Y-m-d') ===
                $data['ngay_giao_dich']
            && (int)$ngay->format('Y') >= 1000;
    }

    if (!$ngayHopLe) {

        $errors[] = 'Ngày giao dịch không hợp lệ.';
    }

    return [
        'errors' => $errors,
        'data' => $data
    ];
}

/* =====================================================
   2. HIỂN THỊ DỮ LIỆU HTML AN TOÀN
   ===================================================== */

function hienThiHTML($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/* =====================================================
   3. TẠO CSRF TOKEN
   ===================================================== */

function taoCsrfThuChi(): void
{
    if (
        !isset($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        $_SESSION['csrf_token'] === ''
    ) {

        $_SESSION['csrf_token'] = bin2hex(
            random_bytes(32)
        );
    }
}

/* =====================================================
   4. KIỂM TRA CSRF TOKEN
   ===================================================== */

function csrfThuChiHopLe($token): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    return is_string($token)
        && is_string($sessionToken)
        && $token !== ''
        && $sessionToken !== ''
        && hash_equals($sessionToken, $token);
}
