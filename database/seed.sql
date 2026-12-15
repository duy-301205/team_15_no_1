-- T2: nhập một lần sau schema.sql trên database trống, chỉ dùng khi phát triển.
-- Tài khoản demo: admin / Admin123, các giáo viên / User1234 (bcrypt).
SET NAMES utf8mb4;
USE final_course;

START TRANSACTION;

INSERT INTO admins (login_id, password, actived_flag) VALUES
('admin', '$2y$12$F42wfzWFUZ6pfTbHLHXKs.clC0jeFj6IFdCO/59i2YrwkeMRuzGYq', 1);

INSERT INTO users (email, password, name, status, activation_token, token_expired) VALUES
('teacher@example.com', '$2y$12$EmcnXoFjZl3Z6cVtrWuy8O9xi.tbT7oUKoi2vsujpxKv3CPENmV2i', 'Nguyễn Minh Anh', 1, '', NULL),
('pending@example.com', '$2y$12$Kg03IkbLAknhaQkH.gRWSeNPnB28vQG4V1c01xZclOsHKwTTCwmv.', 'Trần Quốc Huy', 0, 'c1f1d7e7edb65b222b1fde7ced9944ef8ea99a67e20f4e16bff86285e02bd01d', DATE_ADD(NOW(), INTERVAL 24 HOUR)),
('locked@example.com', '$2y$12$VrmAsDatjnTuTTJLOCPC6OdWAsmnXpleGENE8iJQqQC4KCPyXfmJS', 'Lê Thu Hà', 2, '', NULL);

-- Tên tệp minh họa cho ảnh đại diện phòng học.
INSERT INTO classrooms (name, building, description, avatar) VALUES
('Phòng thực hành 1', 'A5', 'Phòng 40 chỗ, có máy chiếu.', 'classroom-1.jpg'),
('Phòng học 2', 'T3', 'Phòng 50 chỗ, có máy chiếu.', 'classroom-2.jpg'),
('Phòng học 3', 'T4', 'Phòng 60 chỗ, có máy chiếu.', 'classroom-3.jpg'),
('Phòng thực hành 4', 'T5', 'Phòng 70 chỗ, có máy chiếu.', 'classroom-4.jpg'),
('Phòng học 5', 'A5', 'Phòng 40 chỗ, có máy chiếu.', 'classroom-5.jpg'),
('Phòng học 6', 'T3', 'Phòng 50 chỗ, có bảng tương tác.', 'classroom-6.jpg'),
('Phòng thực hành 7', 'T4', 'Phòng 60 chỗ, có bảng tương tác.', 'classroom-7.jpg'),
('Phòng học 8', 'T5', 'Phòng 70 chỗ, có bảng tương tác.', 'classroom-8.jpg'),
('Phòng học 9', 'A5', 'Phòng 40 chỗ, có bảng tương tác.', 'classroom-9.jpg'),
('Phòng thực hành 10', 'T3', 'Phòng 50 chỗ, có bảng tương tác.', 'classroom-10.jpg'),
('Phòng học 11', 'T4', 'Phòng 60 chỗ, có hệ thống âm thanh.', 'classroom-11.jpg'),
('Phòng học 12', 'T5', 'Phòng 70 chỗ, có hệ thống âm thanh.', 'classroom-12.jpg'),
('Phòng thực hành 13', 'A5', 'Phòng 40 chỗ, có hệ thống âm thanh.', 'classroom-13.jpg'),
('Phòng học 14', 'T3', 'Phòng 50 chỗ, có hệ thống âm thanh.', 'classroom-14.jpg'),
('Phòng học 15', 'T4', 'Phòng 60 chỗ, có hệ thống âm thanh.', 'classroom-15.jpg');

INSERT INTO device_types (code, name, max_hours) VALUES
('MC', 'Máy chiếu', 8),
('LT', 'Laptop', 72),
('LO', 'Loa', 8),
('MI', 'Micro', 8),
('TV', 'Tivi', 8),
('MA', 'Máy ảnh', 24),
('MQ', 'Máy quay', 24),
('BT', 'Bảng tương tác', 8),
('TN', 'Tai nghe', 4),
('WC', 'Webcam', 12);

COMMIT;
