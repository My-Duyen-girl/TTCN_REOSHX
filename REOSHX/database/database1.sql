-- Tạo cơ sở dữ liệu hỗ trợ tiếng Việt có dấu
DROP DATABASE IF EXISTS petcare_spa;
CREATE DATABASE petcare_spa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE petcare_spa;

-- 1. Bảng TaiKhoan (Quản lý đăng nhập và phân quyền 3 vai trò)
CREATE TABLE TaiKhoan (
    MaTaiKhoan INT AUTO_INCREMENT PRIMARY KEY,
    Email VARCHAR(100) NOT NULL UNIQUE,
    SDT VARCHAR(15) NOT NULL UNIQUE,
    MatKhau VARCHAR(255) NOT NULL,
    VaiTro ENUM('Khách hàng', 'Nhân viên', 'Admin') NOT NULL DEFAULT 'Khách hàng',
    NgayTao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Bảng KhachHang (Liên kết 1-1 với TaiKhoan có VaiTro = 'Khách hàng')
CREATE TABLE KhachHang (
    MaKhachHang INT AUTO_INCREMENT PRIMARY KEY,
    MaTaiKhoan INT NOT NULL UNIQUE,
    HoTen VARCHAR(50) NOT NULL,
    DiaChi VARCHAR(150) NULL,
    CONSTRAINT FK_KhachHang_TaiKhoan FOREIGN KEY (MaTaiKhoan)
        REFERENCES TaiKhoan(MaTaiKhoan)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 3. Bảng NhanVien (Liên kết 1-1 với TaiKhoan có VaiTro = 'Nhân viên')
CREATE TABLE NhanVien (
    MaNhanVien INT AUTO_INCREMENT PRIMARY KEY,
    MaTaiKhoan INT NOT NULL UNIQUE,
    HoTen VARCHAR(50) NOT NULL,
    DiaChi VARCHAR(150) NULL,
    CONSTRAINT FK_NhanVien_TaiKhoan FOREIGN KEY (MaTaiKhoan)
        REFERENCES TaiKhoan(MaTaiKhoan)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 4. Bảng ThuCung (Hồ sơ thú cưng thuộc sở hữu của Khách hàng)
CREATE TABLE ThuCung (
    MaThuCung INT AUTO_INCREMENT PRIMARY KEY,
    MaKhachHang INT NOT NULL,
    TenThuCung VARCHAR(50) NOT NULL,
    Loai VARCHAR(30) NOT NULL,
    GioiTinh ENUM('Đực', 'Cái') NOT NULL,
    CanNang DECIMAL(5,2) NOT NULL,
    DiUng TEXT NULL,
    GhiChu TEXT NULL,
    CONSTRAINT CHK_ThuCung_CanNang CHECK (CanNang > 0),
    CONSTRAINT FK_ThuCung_KhachHang FOREIGN KEY (MaKhachHang)
        REFERENCES KhachHang(MaKhachHang)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 5. Bảng DichVu (Danh mục dịch vụ chăm sóc thú cưng)
CREATE TABLE DichVu (
    MaDichVu INT AUTO_INCREMENT PRIMARY KEY,
    TenDichVu VARCHAR(100) NOT NULL,
    GiaTien DECIMAL(12,0) NOT NULL,
    NgayDangKy DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT CHK_DichVu_GiaTien CHECK (GiaTien >= 0)
) ENGINE=InnoDB;

-- 6. Bảng LichHen (Lưu thông tin đặt lịch và trạng thái xử lý của Nhân viên)
CREATE TABLE LichHen (
    MaLichHen INT AUTO_INCREMENT PRIMARY KEY,
    MaThuCung INT NOT NULL,
    MaDichVu INT NOT NULL,
    MaNhanVien INT NULL,
    ThoiGianBD DATETIME NOT NULL,
    ThoiGianKT DATETIME NOT NULL,
    TrangThai ENUM('Chờ xác nhận', 'Đã xác nhận', 'Đang thực hiện', 'Hoàn thành', 'Đã hủy') NOT NULL DEFAULT 'Chờ xác nhận',
    CONSTRAINT CHK_LichHen_ThoiGian CHECK (ThoiGianKT > ThoiGianBD),
    CONSTRAINT FK_LichHen_ThuCung FOREIGN KEY (MaThuCung)
        REFERENCES ThuCung(MaThuCung)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT FK_LichHen_DichVu FOREIGN KEY (MaDichVu)
        REFERENCES DichVu(MaDichVu)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT FK_LichHen_NhanVien FOREIGN KEY (MaNhanVien)
        REFERENCES NhanVien(MaNhanVien)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;


INSERT INTO TaiKhoan (Email, SDT, MatKhau, VaiTro) VALUES
('admin@petcare.vn', '0901000001', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Admin'),
('nv.lan@petcare.vn', '0902000001', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Nhân viên'),
('nv.minh@petcare.vn', '0902000002', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Nhân viên'),
('kh.duyen@gmail.com', '0903000001', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Khách hàng'),
('kh.tuan@gmail.com', '0903000002', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Khách hàng');

INSERT INTO NhanVien (MaTaiKhoan, HoTen, DiaChi) VALUES
(2, 'Lê Thị Ngọc Lan', 'Quận 8, TP. Hồ Chí Minh'),
(3, 'Phạm Hoàng Minh', 'Quận 5, TP. Hồ Chí Minh');

INSERT INTO KhachHang (MaTaiKhoan, HoTen, DiaChi) VALUES
(4, 'Nguyễn Thị Mỹ Duyên', 'Quận 8, TP. Hồ Chí Minh'),
(5, 'Trần Minh Tuấn', 'Quận 7, TP. Hồ Chí Minh');

INSERT INTO ThuCung (MaKhachHang, TenThuCung, Loai, GioiTinh, CanNang, DiUng, GhiChu) VALUES
(1, 'Mochi', 'Mèo Anh lông ngắn', 'Cái', 4.20, 'Dị ứng sữa tắm hương bạc hà', 'Bé hơi nhát người lạ, cần sấy nhẹ'),
(1, 'Lu', 'Chó Poodle', 'Đực', 5.50, NULL, 'Cắt tỉa gọn lông vùng mặt và chân'),
(2, 'Bông', 'Chó Corgi', 'Đực', 11.80, 'Nhạy cảm vùng tai', 'Thích chơi bóng, rất hiền');

INSERT INTO DichVu (TenDichVu, GiaTien) VALUES
('Tắm vệ sinh & Sấy khô cơ bản', 150000),
('Cắt tỉa lông tạo kiểu chuyên nghiệp', 300000),
('Combo Spa toàn diện & Massage thư giãn', 450000),
('Vệ sinh tai, cắt móng & Khử mùi', 100000);

INSERT INTO LichHen (MaThuCung, MaDichVu, MaNhanVien, ThoiGianBD, ThoiGianKT, TrangThai) VALUES
(1, 1, NULL, '2026-11-20 09:00:00', '2026-11-20 10:00:00', 'Chờ xác nhận'),
(2, 2, 1, '2026-11-20 14:00:00', '2026-11-20 15:30:00', 'Đã xác nhận'),
(3, 3, 2, '2026-11-18 10:00:00', '2026-11-18 11:30:00', 'Hoàn thành');