-- Chạy một lần trên database cũ. Nếu có tên trùng, ALTER sẽ thất bại
-- và giữ nguyên dữ liệu. Kiểm tra các ID bên dưới rồi xử lý trước khi chạy lại.
USE final_course;

SELECT name, building, GROUP_CONCAT(id ORDER BY id) AS classroom_ids
FROM classrooms
GROUP BY name, building
HAVING COUNT(*) > 1;

ALTER TABLE classrooms
    ADD UNIQUE KEY uq_classrooms_name_building (name, building);
