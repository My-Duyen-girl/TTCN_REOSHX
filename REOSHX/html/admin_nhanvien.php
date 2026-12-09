<?php
session_start();
require_once '../db.php';

// Kiểm tra quyền truy cập Admin
if (!isset($_SESSION['VaiTro']) || $_SESSION['VaiTro'] !== 'Admin') {
    header('Location: dangNhap.php');
    exit;
}

$hoTenAdmin  = $_SESSION['HoTen'] ?? 'Quản trị viên';
$error       = '';
$success     = '';
$openAddForm = false;
$detailStaff = null;

// 1. XỬ LÝ THÊM NHÂN VIÊN MỚI (Chỉ dùng đúng cột hiện có của taikhoan & nhanvien)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_staff') {
    $openAddForm = true;
    $hoTen       = trim($_POST['ho_ten'] ?? '');
    $email       = trim($_POST['email'] ?? '');
    $sdt         = trim($_POST['sdt'] ?? '');
    $matKhau     = $_POST['mat_khau'] ?? '';
    $diaChi      = trim($_POST['dia_chi'] ?? '');

    if ($hoTen === '' || $email === '' || $sdt === '' || $matKhau === '') {
        $error = 'Vui lòng nhập đầy đủ Họ tên, Email, Số điện thoại và Mật khẩu!';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Định dạng Email không hợp lệ!';
    } elseif (!preg_match('/^[0-9]{9,11}$/', $sdt)) {
        $error = 'Số điện thoại phải gồm 9 đến 11 chữ số!';
    } elseif (strlen($matKhau) < 6) {
        $error = 'Mật khẩu khởi tạo phải có ít nhất 6 ký tự!';
    } else {
        $stmtDup = $conn->prepare("SELECT MaTaiKhoan FROM taikhoan WHERE Email = ? OR SDT = ?");
        $stmtDup->execute([$email, $sdt]);

        if ($stmtDup->rowCount() > 0) {
            $error = 'Email hoặc Số điện thoại này đã tồn tại trong hệ thống!';
        } else {
            $hash = password_hash($matKhau, PASSWORD_DEFAULT);
            $stmtTK = $conn->prepare("INSERT INTO taikhoan (Email, SDT, MatKhau, VaiTro) VALUES (?, ?, ?, 'Nhân viên')");
            $stmtTK->execute([$email, $sdt, $hash]);
            $newMaTK = (int)$conn->lastInsertId();

            $diaChiVal = ($diaChi !== '') ? $diaChi : null;
            $stmtNV = $conn->prepare("INSERT INTO nhanvien (MaTaiKhoan, HoTen, DiaChi) VALUES (?, ?, ?)");
            $stmtNV->execute([$newMaTK, $hoTen, $diaChiVal]);

            $success     = 'Đã thêm nhân viên ' . htmlspecialchars($hoTen) . ' thành công!';
            $openAddForm = false;
        }
    }
}

// 2. XỬ LÝ CẬP NHẬT THÔNG TIN NHÂN VIÊN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_staff') {
    $maNV   = (int)($_POST['ma_nhan_vien'] ?? 0);
    $maTK   = (int)($_POST['ma_tai_khoan'] ?? 0);
    $hoTen  = trim($_POST['ho_ten'] ?? '');
    $sdt    = trim($_POST['sdt'] ?? '');
    $diaChi = trim($_POST['dia_chi'] ?? '');

    if ($hoTen === '' || $sdt === '') {
        $error = 'Họ tên và Số điện thoại không được để trống!';
    } elseif (!preg_match('/^[0-9]{9,11}$/', $sdt)) {
        $error = 'Số điện thoại phải gồm 9 đến 11 chữ số!';
    } else {
        $stmtDup = $conn->prepare("SELECT MaTaiKhoan FROM taikhoan WHERE SDT = ? AND MaTaiKhoan != ?");
        $stmtDup->execute([$sdt, $maTK]);
        if ($stmtDup->rowCount() > 0) {
            $error = 'Số điện thoại này đã được tài khoản khác sử dụng!';
        } else {
            $conn->prepare("UPDATE taikhoan SET SDT = ? WHERE MaTaiKhoan = ?")->execute([$sdt, $maTK]);

            $diaChiVal = ($diaChi !== '') ? $diaChi : null;
            if ($maNV > 0) {
                $stmtUpd = $conn->prepare("UPDATE nhanvien SET HoTen = ?, DiaChi = ? WHERE MaNhanVien = ?");
                $stmtUpd->execute([$hoTen, $diaChiVal, $maNV]);
            } else {
                // Nếu tài khoản nhân viên tạo từ trang Quản lý tài khoản chưa có dòng bên bảng nhanvien thì tự tạo mới
                $stmtIns = $conn->prepare("INSERT INTO nhanvien (MaTaiKhoan, HoTen, DiaChi) VALUES (?, ?, ?)");
                $stmtIns->execute([$maTK, $hoTen, $diaChiVal]);
            }

            $success = 'Đã cập nhật thông tin nhân viên thành công!';
        }
    }
}

// 3. LẤY TOÀN BỘ TÀI KHOẢN CÓ VAI TRÒ NHÂN VIÊN (Dùng LEFT JOIN để hiện cả tài khoản mới tạo)
$stmtStaff = $conn->query("
    SELECT tk.MaTaiKhoan, tk.Email, tk.SDT,
           nv.MaNhanVien, nv.HoTen, nv.DiaChi,
           COUNT(CASE WHEN lh.TrangThai != 'Đã hủy' THEN lh.MaLichHen END) AS SoLichNhan
    FROM taikhoan tk
    LEFT JOIN nhanvien nv ON tk.MaTaiKhoan = nv.MaTaiKhoan
    LEFT JOIN lichhen lh ON nv.MaNhanVien = lh.MaNhanVien
    WHERE tk.VaiTro = 'Nhân viên'
    GROUP BY tk.MaTaiKhoan, tk.Email, tk.SDT, nv.MaNhanVien, nv.HoTen, nv.DiaChi
    ORDER BY tk.MaTaiKhoan ASC
");
$dsNhanVien = $stmtStaff->fetchAll(PDO::FETCH_ASSOC);

// 4. NẾU BẤM "CHI TIẾT / SỬA" -> TẢI THÔNG TIN NHÂN VIÊN ĐÓ
if (isset($_GET['chitiet_tk'])) {
    $maTKDetail = (int)$_GET['chitiet_tk'];
    foreach ($dsNhanVien as $item) {
        if ((int)$item['MaTaiKhoan'] === $maTKDetail) {
            $detailStaff = $item;
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý nhân viên</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #faf7f2;
            color: #243429;
            min-height: 100vh;
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* ================= SIDEBAR TRÁI ================= */
        .sidebar {
            width: 250px;
            background-color: #283b2e;
            color: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 28px 18px;
            flex-shrink: 0;
        }

        .sidebar-brand {
            padding: 0 10px 22px 10px;
        }

        .sidebar-brand .brand-title {
            font-size: 24px;
            font-weight: 800;
            color: #ffffff;
            line-height: 1.1;
        }

        .sidebar-brand .brand-sub {
            font-size: 9.5px;
            letter-spacing: 1px;
            color: #b7c4ba;
            font-weight: 600;
            margin-top: 3px;
        }

        .role-label {
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1.2px;
            color: #dbe4dc;
            margin: 4px 0 16px 0;
        }

        .sidebar-menu {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .sidebar-menu a {
            display: block;
            text-decoration: none;
            color: #d5dfd7;
            font-size: 14px;
            font-weight: 500;
            padding: 10px 16px;
            border-radius: 8px;
            transition: background-color 0.2s, color 0.2s;
        }

        .sidebar-menu a:hover {
            background-color: rgba(255, 255, 255, 0.08);
            color: #ffffff;
        }

        .sidebar-menu a.active {
            background-color: #4c6451;
            color: #ffffff;
            font-weight: 600;
        }

        .sidebar-bottom {
            border-top: 1px solid rgba(255, 255, 255, 0.12);
            padding-top: 16px;
            margin-top: 20px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .sidebar-bottom a {
            text-decoration: none;
            color: #c5d1c8;
            font-size: 13.5px;
            padding: 9px 16px;
            border-radius: 8px;
            transition: background-color 0.2s;
        }

        .sidebar-bottom a:hover {
            background-color: rgba(255, 255, 255, 0.08);
            color: #ffffff;
        }

        .sidebar-bottom a.logout-link {
            color: #f5a3a3;
        }

        /* ================= NỘI DUNG CHÍNH ================= */
        .main-content {
            flex: 1;
            padding: 36px 44px;
            max-width: 1260px;
        }

        .top-bar {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            padding-bottom: 20px;
            margin-bottom: 24px;
            border-bottom: 1px solid #eceae4;
            flex-wrap: wrap;
        }

        .top-bar h1 {
            font-size: 28px;
            font-weight: 800;
            color: #243429;
            margin-bottom: 4px;
        }

        .top-bar p {
            font-size: 14px;
            color: #77857a;
        }

        .user-pill {
            background-color: #ffffff;
            border: 1px solid #eceae4;
            border-radius: 10px;
            padding: 10px 18px;
            display: inline-flex;
            align-items: center;
            gap: 9px;
            font-size: 13.5px;
            font-weight: 600;
            color: #36473b;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
        }

        .status-dot {
            width: 8px;
            height: 8px;
            background-color: #556e57;
            border-radius: 50%;
            display: inline-block;
        }

        /* THÔNG BÁO */
        .alert-error {
            background-color: #fde8e8;
            color: #c81e1e;
            border: 1px solid #f8b4b4;
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 18px;
        }

        .alert-success {
            background-color: #def7ec;
            color: #03543f;
            border: 1px solid #84e1bc;
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 18px;
        }

        /* ================= THẺ TIÊU ĐỀ DANH SÁCH NHÂN VIÊN ================= */
        .header-banner-card {
            background-color: #ffffff;
            border: 1px solid #eceae4;
            border-radius: 14px;
            padding: 22px 26px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.015);
        }

        .header-banner-card h2 {
            font-size: 17px;
            font-weight: 800;
            color: #243429;
            margin-bottom: 4px;
        }

        .header-banner-card p {
            font-size: 13px;
            color: #77857a;
        }

        .btn-primary {
            background-color: #556e57;
            color: #ffffff;
            border: none;
            padding: 11px 22px;
            border-radius: 9px;
            font-size: 13.5px;
            font-weight: 700;
            cursor: pointer;
            transition: background-color 0.2s;
        }

        .btn-primary:hover {
            background-color: #445946;
        }

        .btn-secondary {
            background-color: #ffffff;
            color: #243429;
            border: 1px solid #d5ddd2;
            text-decoration: none;
            padding: 10px 18px;
            border-radius: 8px;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
            display: inline-block;
        }

        .btn-secondary:hover {
            background-color: #f3f6f1;
        }

        /* ================= FORM THÊM / CHI TIẾT CẬP NHẬT NHÂN VIÊN ================= */
        .panel-form-card {
            background-color: #ffffff;
            border: 1.5px solid #c7d4c3;
            border-radius: 14px;
            padding: 24px 28px;
            margin-bottom: 20px;
            box-shadow: 0 4px 16px rgba(36, 52, 41, 0.05);
            display: none;
        }

        .panel-form-card.open {
            display: block;
        }

        .panel-form-title {
            font-size: 17px;
            font-weight: 800;
            color: #243429;
            margin-bottom: 4px;
        }

        .panel-form-sub {
            font-size: 13px;
            color: #77857a;
            margin-bottom: 18px;
        }

        .form-grid-3 {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px 18px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .form-group label {
            font-size: 12.5px;
            font-weight: 700;
            color: #36473b;
        }

        .form-group label span {
            color: #c81e1e;
        }

        .form-group input {
            width: 100%;
            padding: 10px 13px;
            border: 1.5px solid #dce3d9;
            border-radius: 8px;
            font-size: 13.5px;
            color: #243429;
            background-color: #fcfcfa;
            outline: none;
        }

        .form-group input:focus {
            border-color: #556e57;
            background-color: #ffffff;
        }

        .form-group input[readonly] {
            background-color: #f2f4f0;
            color: #6b786e;
            cursor: not-allowed;
        }

        .form-actions {
            margin-top: 18px;
            padding-top: 15px;
            border-top: 1px solid #f0ede6;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* ================= BẢNG DANH SÁCH NHÂN VIÊN ================= */
        .staff-table {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-bottom: 26px;
        }

        .staff-header,
        .staff-row {
            display: grid;
            grid-template-columns: 95px 1.2fr 1.4fr 1fr 1.3fr 110px 95px;
            align-items: center;
            gap: 12px;
            padding: 14px 22px;
            border-radius: 10px;
        }

        .staff-header {
            background-color: #e9eee4;
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.5px;
            color: #6b786e;
            text-transform: uppercase;
        }

        .staff-row {
            background-color: #ffffff;
            border: 1px solid #f0ede6;
            font-size: 13.5px;
            color: #2c3e32;
            transition: box-shadow 0.2s;
        }

        .staff-row:hover {
            box-shadow: 0 4px 14px rgba(36, 52, 41, 0.05);
        }

        .col-code {
            font-weight: 800;
            color: #243429;
        }

        .badge-count {
            background-color: #eef3ec;
            color: #2f5738;
            font-weight: 700;
            font-size: 12px;
            padding: 4px 10px;
            border-radius: 20px;
            display: inline-block;
        }

        .link-detail {
            text-decoration: none;
            font-weight: 700;
            color: #364f3c;
        }

        .link-detail:hover {
            text-decoration: underline;
        }

        .empty-box {
            background-color: #ffffff;
            border: 1px solid #eceae4;
            border-radius: 12px;
            padding: 32px;
            text-align: center;
            color: #77857a;
            font-size: 14px;
        }

        @media (max-width: 1120px) {
            .form-grid-3 {
                grid-template-columns: 1fr 1fr;
            }
            .staff-header {
                display: none;
            }
            .staff-row {
                grid-template-columns: 1fr 1fr;
                gap: 8px;
            }
        }

        @media (max-width: 780px) {
            .layout {
                flex-direction: column;
            }
            .sidebar {
                width: 100%;
            }
            .form-grid-3 {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<div class="layout">
    <!-- SIDEBAR TRÁI -->
    <aside class="sidebar">
        <div>
            <div class="sidebar-brand">
                <div class="brand-title">Pet care</div>
                <div class="brand-sub">CHĂM SÓC BÉ CƯNG</div>
            </div>

            <div class="role-label">ADMIN</div>

            <ul class="sidebar-menu">
                <li><a href="admin_tongquan.php">Tổng quan</a></li>
                <li><a href="admin_taikhoan.php">Quản lý tài khoản</a></li>
                <li><a href="admin_khachhang_thucung.php">Khách hàng & thú cưng</a></li>
                <li><a href="admin_dichvu.php">Dịch vụ & bảng giá</a></li>
                <li><a href="admin_lichhen.php">Lịch hẹn</a></li>
                <li><a href="admin_nhanvien.php" class="active">Nhân viên</a></li>
                <li><a href="admin_baocao.php">Báo cáo thống kê</a></li>
            </ul>
        </div>

        <div class="sidebar-bottom">
            <a href="trangChu.php">Trang chủ</a>
            <a href="dangXuat.php" class="logout-link">Đăng xuất</a>
        </div>
    </aside>

    <!-- NỘI DUNG CHÍNH -->
    <main class="main-content">
        <div class="top-bar">
            <div>
                <h1>Quản lý nhân viên</h1>
                <p>Xin chào! Đây là khu vực admin của bạn.</p>
            </div>

            <div class="user-pill">
                <span class="status-dot"></span>
                <span>Xin chào, <?= htmlspecialchars($hoTenAdmin) ?></span>
            </div>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <!-- THẺ TIÊU ĐỀ DANH SÁCH NHÂN VIÊN -->
        <div class="header-banner-card">
            <div>
                <h2>Danh sách nhân viên (<?= count($dsNhanVien) ?>)</h2>
                <p>Quản lý tài khoản và thông tin liên hệ của nhân viên chăm sóc.</p>
            </div>

            <button type="button" class="btn-primary" id="btn-toggle-add">+ Thêm nhân viên</button>
        </div>

        <!-- FORM THÊM NHÂN VIÊN MỚI -->
        <div class="panel-form-card <?= $openAddForm ? 'open' : '' ?>" id="add-staff-card">
            <div class="panel-form-title">Thêm nhân viên mới</div>
            <div class="panel-form-sub">Tạo đồng thời tài khoản đăng nhập và hồ sơ nhân viên trong hệ thống.</div>

            <form method="POST" action="admin_nhanvien.php">
                <input type="hidden" name="action" value="add_staff">

                <div class="form-grid-3">
                    <div class="form-group">
                        <label>Họ và tên <span>*</span></label>
                        <input type="text" name="ho_ten" required placeholder="Ví dụ: Nguyễn Văn An"
                               value="<?= htmlspecialchars($_POST['ho_ten'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label>Email đăng nhập <span>*</span></label>
                        <input type="email" name="email" required placeholder="Ví dụ: nv.an@petcare.vn"
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label>Số điện thoại <span>*</span></label>
                        <input type="text" name="sdt" required placeholder="Ví dụ: 0901234567"
                               value="<?= htmlspecialchars($_POST['sdt'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label>Mật khẩu khởi tạo <span>*</span></label>
                        <input type="password" name="mat_khau" required placeholder="Tối thiểu 6 ký tự">
                    </div>

                    <div class="form-group" style="grid-column: span 2;">
                        <label>Địa chỉ</label>
                        <input type="text" name="dia_chi" placeholder="Ví dụ: Quận 8, TP.HCM"
                               value="<?= htmlspecialchars($_POST['dia_chi'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary">Lưu nhân viên</button>
                    <button type="button" class="btn-secondary" id="btn-cancel-add">Hủy</button>
                </div>
            </form>
        </div>

        <!-- FORM CHỈNH SỬA HỒ SƠ NHÂN VIÊN KHI BẤM "SỬA" -->
        <?php if ($detailStaff): ?>
        <div class="panel-form-card open">
            <div class="panel-form-title">Cập nhật thông tin nhân viên</div>
            <div class="panel-form-sub">Chỉnh sửa họ tên, số điện thoại và địa chỉ liên hệ.</div>

            <form method="POST" action="admin_nhanvien.php">
                <input type="hidden" name="action" value="update_staff">
                <input type="hidden" name="ma_tai_khoan" value="<?= (int)$detailStaff['MaTaiKhoan'] ?>">
                <input type="hidden" name="ma_nhan_vien" value="<?= (int)($detailStaff['MaNhanVien'] ?? 0) ?>">

                <div class="form-grid-3">
                    <div class="form-group">
                        <label>Họ và tên <span>*</span></label>
                        <input type="text" name="ho_ten" required
                               value="<?= htmlspecialchars($detailStaff['HoTen'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label>Email đăng nhập</label>
                        <input type="email" readonly
                               value="<?= htmlspecialchars($detailStaff['Email']) ?>">
                    </div>

                    <div class="form-group">
                        <label>Số điện thoại <span>*</span></label>
                        <input type="text" name="sdt" required
                               value="<?= htmlspecialchars($detailStaff['SDT']) ?>">
                    </div>

                    <div class="form-group" style="grid-column: span 3;">
                        <label>Địa chỉ</label>
                        <input type="text" name="dia_chi"
                               value="<?= htmlspecialchars($detailStaff['DiaChi'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary">Lưu thay đổi</button>
                    <a href="admin_nhanvien.php" class="btn-secondary">Đóng</a>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <!-- BẢNG DANH SÁCH NHÂN VIÊN -->
        <?php if (empty($dsNhanVien)): ?>
            <div class="empty-box">Chưa có tài khoản nhân viên nào trong hệ thống. Nhấn <strong>+ Thêm nhân viên</strong> để tạo mới.</div>
        <?php else: ?>
            <div class="staff-table">
                <div class="staff-header">
                    <div>Mã NV</div>
                    <div>Họ và tên</div>
                    <div>Email</div>
                    <div>Số điện thoại</div>
                    <div>Địa chỉ</div>
                    <div>Lịch đã nhận</div>
                    <div>Thao tác</div>
                </div>

                <?php foreach ($dsNhanVien as $nv): ?>
                    <?php
                        $maNVText = !empty($nv['MaNhanVien'])
                            ? 'NV' . str_pad($nv['MaNhanVien'], 3, '0', STR_PAD_LEFT)
                            : 'TK' . str_pad($nv['MaTaiKhoan'], 3, '0', STR_PAD_LEFT);
                        $hoTenHienThi = !empty($nv['HoTen']) ? $nv['HoTen'] : '(Chưa cập nhật tên)';
                        $diaChiHienThi = !empty($nv['DiaChi']) ? $nv['DiaChi'] : 'Chưa cập nhật';
                    ?>
                    <div class="staff-row">
                        <div class="col-code"><?= $maNVText ?></div>
                        <div><strong><?= htmlspecialchars($hoTenHienThi) ?></strong></div>
                        <div><?= htmlspecialchars($nv['Email']) ?></div>
                        <div><?= htmlspecialchars($nv['SDT']) ?></div>
                        <div><?= htmlspecialchars($diaChiHienThi) ?></div>
                        <div><span class="badge-count"><?= (int)$nv['SoLichNhan'] ?> lịch</span></div>
                        <div>
                            <a class="link-detail" href="admin_nhanvien.php?chitiet_tk=<?= (int)$nv['MaTaiKhoan'] ?>">Cập nhật</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</div>

<script>
    const btnToggleAdd = document.getElementById('btn-toggle-add');
    const btnCancelAdd = document.getElementById('btn-cancel-add');
    const addStaffCard = document.getElementById('add-staff-card');

    if (btnToggleAdd && addStaffCard) {
        btnToggleAdd.addEventListener('click', function () {
            addStaffCard.classList.toggle('open');
        });
    }

    if (btnCancelAdd && addStaffCard) {
        btnCancelAdd.addEventListener('click', function () {
            addStaffCard.classList.remove('open');
        });
    }
</script>

</body>
</html>