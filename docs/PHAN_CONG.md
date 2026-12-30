# Phân công đồ án No1 — Quản lý mượn và trả thiết bị

**Điểm bắt đầu** · Nhóm đã tạo cơ sở dữ liệu, nạp dữ liệu mẫu và kết nối PHP với DB. Việc tiếp theo là tích hợp đăng nhập, phòng học và loại thiết bị tại T2.

| Vai trò | Họ tên / GitHub | MSSV | Phạm vi | BB | NC | Người kiểm tra chính |
|---|---|---|---:|---:|---:|---|
| A | Hoàng Mạnh Duy (@duy-301205) | 23001852 | Tài khoản, phân quyền, khung trang chủ, email | 10 | 1 | B |
| B | Nguyễn Thị Lan Anh (@nguyenlananh290605-sudo) | 23001826 | Phòng học, thiết bị và lịch sử mượn của Admin | 8 | 3 | C |
| C | Hồng Ngọc | | Loại thiết bị, mượn trả của giáo viên và tổng quan Admin | 9 | 4 | A |
| **Tổng** | | | **35 điểm khối lượng** | **27** | **8** | |

**Tra cứu nhanh** · [T2](#t2) · [T4](#t4) · [T5](#t5) · [Phần nâng cao](#nc) · [Nghiệm thu](#test)

## Căn cứ và cách theo dõi

- **assigne_list.md** (dòng 3–92) quy định người phụ trách, hạn, điểm và hồ sơ. **No1_muon_tra_thiet_bi.md** (mục DB, No1–No18 và hai batch) quy định dữ liệu, thao tác, kiểm tra đầu vào và thông báo lỗi. Số dòng dưới đây theo hai bản nhóm cung cấp.
- **BB** là bắt buộc. **NC** là nâng cao tùy chọn tại T5, chỉ làm khi phần BB của người phụ trách đã ổn định và ghép vào nhánh chung. Giao diện BB được dùng trang Vue riêng, một ảnh và ảnh thường. Popup, xem ảnh lớn, nhiều ảnh, CSV và cron thuộc NC.
- Hạn cộng dồn. Tỷ lệ 20% / 55% / 25% là khối lượng dự kiến theo giai đoạn. No1 có 3 điểm BB tính chung T2 và T4.
- Mỗi người làm trọn phần truy vấn DB, PHP và Vue. Mỗi ô trống là việc **chưa xác nhận nghiệm thu**, có thể đã có mã nguồn. Khi hoàn thành, gắn PR và kết quả kiểm thử vào mục tương ứng. Nghiệm thu hồ sơ riêng với chức năng.

## Phối hợp trước khi lập trình

- [x] Tạo database, seed và kết nối DB theo xác nhận của nhóm. Dùng lại SQL hiện có.
- [x] Điền họ tên, GitHub và chốt một người quản lý mỗi tệp dùng chung.
- [x] Kiểm tra khung chạy với PHP 8.6.x, Vue 3.5.x, Node.js 26.x LTS theo đề. Giữ bộ khung Model–Controller, kết nối PDO, JSON/CORS, hàm kiểm tra dữ liệu, phân trang và API mẫu announcement.
- [ ] C chỉ cho B vị trí mã loại và `device_types.max_hours` trong SQL mẫu. B và C thống nhất cách đọc giao dịch mở trước khi viết bộ lọc.

| Thành phần | Phụ trách | Bàn giao |
|---|---|---|
| Đăng nhập và `auth.php` | A | T2, B/C dùng chung hàm kiểm tra quyền |
| `app/common/mail.php` | A | T4, dùng cho đăng ký, reset và batch nhắc trả của C |
| Router, trạng thái phiên, header Vue, `src/services/api.js` | A (đề xuất theo kế hoạch frontend) | T2, hướng dẫn B/C thêm route, menu, gửi cookie và xử lý lỗi |
| Hàm tải ảnh dùng chung | B (đề xuất) | T2 cho phòng học, tái sử dụng theo giới hạn từng màn hình |
| Khối tổng quan trên Home Admin | C | A dành vị trí trong khung Home, C tích hợp dữ liệu tại T5 |

### Quy ước tích hợp

- Dùng `final-frontend` gọi `final-api` và truy vấn DB thật. Vue có thể đổi phong cách thiết kế, giữ đủ thành phần, luồng, quyền và lỗi theo đặc tả. Chức năng chưa đến hạn không dẫn đến trang lỗi.
- Theo mô tả API hiện tại của nhóm, A nối `/app/controller/auth.php` với `POST ?action=login`, `GET ?action=me`, `POST ?action=logout`. Dùng `credentials: 'include'`, cấu hình `VITE_API_BASE_URL` và thống nhất hostname. Phân biệt 401 đăng nhập sai với hết phiên, 403 sai quyền, 422 lỗi trường và lỗi mạng. Kiểm tra lại hợp đồng khi tích hợp.
- PHP kiểm tra quyền và dữ liệu ở từng yêu cầu. ID người đăng nhập lấy từ session. Dùng PDO có tham số. Các biểu mẫu nhiều bước giữ dữ liệu khi quay lại từ bước xác nhận và chỉ ghi sau khi xác nhận.
- Kiểm tra đuôi tệp, MIME thực và dung lượng tại PHP. Đặt tên tệp mới, DB chỉ lưu tên. Ảnh đại diện và ảnh danh mục thiết bị dùng JPG/JPEG/PNG/GIF tối đa 2 MB mỗi tệp. Ảnh giao dịch dùng JPG/JPEG/PNG tối đa 5 MB mỗi tệp.
- Các danh sách No2, No5, No8, No11, No16 hiển thị tổng kết quả, ID giảm dần, phân trang 10 hoặc 20 dòng. No12 sắp theo ngày tạo giảm dần.

## Bảng điểm theo chức năng

| Người | Màn hình | Bắt buộc | Nâng cao | Mốc nộp |
|---|---|---|---|---|
| **A — Tài khoản & phân quyền** | No1 Login + Home (đăng nhập gộp, 2 trang chủ, khối quên mật khẩu) | 3 |  | T2: đăng nhập/đăng xuất, quyền, khung trang chủ; T4: quên mật khẩu |
|  | No12 [Admin] Quản lý user (khóa / mở khóa / xóa / reset mật khẩu + email) | 2 |  | T4 |
|  | No13 [User] Đăng ký + email kích hoạt | 2 |  | T4 |
|  | No14 [User] Kích hoạt email | 1 |  | T4 |
|  | No15 [User] Hồ sơ (tên, avatar, tự giới thiệu, đổi mật khẩu) | 2 |  | T5 |
|  | *BATCH Xóa user chưa kích hoạt (cron)* |  | 1 | NC: T5 (tùy chọn) |
| | **Cộng A** (tổng 11) | **10** | **1** | — |
| **B — Phòng học, thiết bị & lịch sử (admin)** | No2 [Admin] Phòng học > tìm kiếm | 1 |  | T2 |
|  | No3 [Admin] Phòng học > Đăng ký | 1 |  | T2 |
|  | No4 [Admin] Phòng học > Sửa | 1 |  | T4 |
|  | No8 [Admin] Thiết bị > tìm kiếm (lọc loại, khả dụng, tình trạng mượn) | 2 |  | T4 |
|  | No9 [Admin] Thiết bị > Đăng ký (mã theo loại, 1 ảnh) — **NC:** nhiều ảnh | 1 | 1 | BB: T4; NC: T5 (tùy chọn) |
|  | No10 [Admin] Thiết bị > Sửa (đổi ảnh) — **NC:** xóa / thêm từng ảnh trong nhiều ảnh | 1 | 1 | BB: T4; NC: T5 (tùy chọn) |
|  | No11 [Admin] Thiết bị > Lịch sử mượn (lọc, phân trang) — **NC:** Export CSV | 1 | 1 | BB: T4; NC: T5 (tùy chọn) |
| | **Cộng B** (tổng 11) | **8** | **3** | — |
| **C — Loại thiết bị & mượn / trả** | No5 [Admin] Loại thiết bị > tìm kiếm | 1 |  | T2 |
|  | No6 [Admin] Loại thiết bị > Đăng ký (mã 2 chữ, giờ mượn tối đa) | 1 |  | T2 |
|  | No7 [Admin] Loại thiết bị > Sửa | 1 |  | T4 |
|  | No16 [User] Thiết bị > tìm kiếm (checkbox "tôi đang mượn") | 2 |  | T4 |
|  | No17 [User] Thiết bị > mượn (giờ mượn tối đa theo loại, chống mượn trùng, 1 ảnh) — **NC:** popup, nhiều ảnh | 2 | 1 | BB: T4; NC: T5 (tùy chọn) |
|  | No18 [User] Thiết bị > trả — **NC:** popup | 1 | 1 | BB: T4; NC: T5 (tùy chọn) |
|  | Tổng quan hôm nay trên TRANG CHỦ (ADMIN) (đang mượn, quá hạn trả) | 1 |  | T5 |
|  | *BATCH Nhắc trả thiết bị quá hạn (cron, email, chống gửi lặp)* |  | 2 | NC: T5 (tùy chọn) |
| | **Cộng C** (tổng 13) | **9** | **4** | — |

<a id="t2"></a>
## T2 — Cuối tuần 2 · 20%

**Mục tiêu demo** · Dùng hai tài khoản mẫu vào đúng trang chủ. Admin tạo và tìm lại phòng học, loại thiết bị. Giáo viên không vào được các chức năng quản trị.

### A · No1 — Đăng nhập, phiên và hai trang chủ

Dữ liệu `users`, `admins` · Đặc tả dòng 173–273.

- [x] Một form dùng chung. Login tối thiểu 4 ký tự, mật khẩu tối thiểu 6. Hiện lỗi trên trường tương ứng, giữ dữ liệu nhập và ngăn gửi lặp.
- [x] Tìm email trong `users` trước. Nếu có, dùng `password_verify` rồi kiểm tra trạng thái 0 chưa kích hoạt, 1 hoạt động, 2 bị khóa. Chỉ khi không tìm thấy email mới xét `admins.login_id` với `actived_flag=1`. Đối chiếu cách kiểm tra mật khẩu Admin với seed. Sai thông tin trả lỗi chung.
- [x] Đổi ID phiên sau đăng nhập, cập nhật `users.last_login`, tách session Admin/User. Kiểm tra lại trạng thái User mỗi request, hủy phiên khi mất quyền. Khôi phục phiên qua `me` khi tải lại, đăng xuất xóa phiên và quay về đăng nhập.
- [x] Header góc phải có avatar tròn 32 px, tên hiển thị, thời gian đăng nhập và menu đóng khi bấm ngoài. Admin dùng biểu tượng mặc định, login ID và Logout. User dùng tên, ảnh hoặc biểu tượng dự phòng, My Profile và Logout.
- [x] Home Admin có quản lý user, phòng, loại, thiết bị và lịch sử. Home User có mượn/trả và tài khoản. T2 chỉ dựng khung. Quên mật khẩu, đăng ký và email làm ở T4. Hồ sơ và số liệu tổng quan làm ở T5.
- [x] **Kiểm tra** đăng nhập cả hai vai trò, sai mật khẩu, User chưa kích hoạt/bị khóa, tải lại, nhập URL sai quyền, gọi API sai quyền và quay lại sau logout.

### B · No2–No3 — Phòng học của Admin

Dữ liệu `classrooms`, `transactions` · Dòng 306–455.

- [x] **No2** Lọc chính xác tòa A5/T3/T4/T5 và tìm gần đúng theo tên hoặc mô tả. Hiện STT, tên, tòa, mô tả và thao tác. Xác nhận trước khi xóa. Chặn nếu đã có giao dịch gắn với phòng, kể cả đã trả.
- [x] **No3** Nhập → xác nhận → hoàn tất. Bắt buộc có tên tối đa 100 ký tự, tòa hợp lệ, mô tả tối đa 1.000 ký tự và ảnh đại diện. Cho sửa lại trước khi lưu.
- [x] **Kiểm tra** thêm một phòng, tìm thấy ở No2 sau khi tải lại, thử thiếu ảnh, hủy xóa, xóa phòng chưa dùng và từ chối xóa phòng có lịch sử.

### C · No5–No6 — Loại thiết bị của Admin

Dữ liệu `device_types`, `devices` · Dòng 534–679.

- [ ] **No5** Tìm theo mã hoặc tên, hiển thị giờ tối đa và mô tả. Xác nhận xóa và từ chối khi loại còn thiết bị.
- [ ] **No6** Mã duy nhất gồm đúng hai chữ A–Z viết hoa, tên bắt buộc và duy nhất tối đa 50 ký tự. Giờ mượn là số nguyên 1–168, mặc định 8. Mô tả tùy chọn tối đa 500 ký tự. Xác nhận trước khi lưu.
- [ ] **Kiểm tra** thử mã và tên trùng, giờ 0/1/168/169. Tìm lại loại vừa lưu và bàn giao cho B cách lấy mã loại để dùng tại No9.

### Chốt T2

- [ ] Nộp mã nguồn, SQL mẫu hiện có, bảng phân công đã điền tên và demo No1 phần T2, No2, No3, No5, No6.

<a id="t4"></a>
## T4 — Cuối tuần 4 · Thêm 55%

**Mục tiêu demo** · Giáo viên đăng ký, nhận email thật, kích hoạt, đăng nhập, mượn và trả thiết bị do Admin quản lý. Admin xem được lịch sử và xử lý yêu cầu cấp lại mật khẩu.

### A · No1, No12–No14 — Tài khoản và email

Dữ liệu `users`, `transactions` · Dòng 274–303 và 1085–1313.

- [ ] **No1 · Quên mật khẩu** Kiểm tra email. Chỉ tài khoản hoạt động mới bật `reset_requested` và cập nhật `reset_requested_at`. Cùng một yêu cầu chỉ có một cờ. Phản hồi chung cho email hợp lệ, giới hạn 5 lần/10 phút mỗi phiên. Bước này chưa gửi email.
- [ ] **No12 · Quản lý** Admin lọc trạng thái, email/tên và yêu cầu reset. Xác nhận khóa 1→2, mở 2→1. Chặn xóa khi đang mượn hoặc đã có lịch sử. Kiểm tra phiên bị khóa mất quyền ở request tiếp theo.
- [ ] **No12 · Cấp lại mật khẩu** Chỉ hiện nút khi có cờ. Sau xác nhận, dùng `random_int` sinh 10 ký tự có hoa, thường và số. Trong transaction, lưu hash và tắt cờ với điều kiện cờ vẫn bằng 1. Kiểm tra số dòng cập nhật trước khi gửi. Thành công mới commit, gửi lỗi rollback giữ mật khẩu và cờ cũ.
- [ ] **No13 · Đăng ký** Email đúng định dạng, duy nhất, tối đa 100 ký tự. Mật khẩu 8–32 ký tự có chữ và số, nhập lại khớp. Tên bắt buộc tối đa 50, giới thiệu tùy chọn tối đa 1.000, avatar tùy chọn. Che mật khẩu khi xác nhận. Cho đăng ký lại nếu tài khoản cũ chưa kích hoạt quá một ngày theo đặc tả.
- [ ] **No13 · Gửi thư** Lưu hash, trạng thái 0, token ngẫu nhiên 32 byte dạng hex, hạn 24 giờ. Gửi link qua hàm mail chung. Gửi lỗi thì xóa bản ghi vừa thêm, ghi nhật ký và báo lỗi phù hợp.
- [ ] **No14 · Kích hoạt** Không yêu cầu đăng nhập. Token đúng, còn hạn và trạng thái 0 thì chuyển thành 1, đặt token về chuỗi rỗng và hạn về NULL. Phân biệt hết hạn với sai/đã dùng. Hết hạn hướng dẫn đăng ký lại.
- [ ] **Kiểm tra** nhận thư thật ở hộp thư thử nghiệm cho cả kích hoạt và reset. Thử mở link hai lần, token hết hạn, hai lần reset cùng yêu cầu và lỗi gửi thư. Ghi riêng kết quả thử giả lập và nhận thư thật.

### B · No4, No8–No11 — Quản lý thiết bị và lịch sử

Dữ liệu `classrooms`, `device_types`, `devices`, `device_images`, `transactions`, `transaction_images`, `users` · Dòng 456–533 và 755–1084.

- [ ] **No4** Tải đúng phòng, kiểm tra như No3. Cho sửa lại tại bước xác nhận. Không chọn ảnh mới thì giữ ảnh cũ. Kiểm tra dữ liệu sau khi lưu tại No2.
- [ ] **No8** Tìm theo mã, tên hoặc mô tả. Lọc loại, khả dụng và tình trạng mượn riêng biệt. Hiện ảnh đại diện. Chặn sửa khi đang mượn và chặn xóa nếu có lịch sử. Cho ngừng sử dụng thiết bị rảnh bằng cách bỏ chọn Khả dụng.
  - Đã kiểm tra từ danh sách No8 vào Sửa, bỏ Khả dụng, lưu qua No10 và thấy Đang hỏng khi trở lại No8. Còn đối chiếu trên màn hình User No16 và luồng mượn thực tế No17. [API và kiểm thử No10](api-device.md#no10)
- [x] **No9** Chọn loại từ DB. Gợi ý mã loại + số lớn nhất kế tiếp, cho sửa. Mã duy nhất dài 6 ký tự A–Z/0–9, hai ký tự đầu trùng mã loại. Tên bắt buộc tối đa 100, mô tả bắt buộc tối đa 1.000, mặc định khả dụng. Lưu một ảnh trong `web/device` và tên tệp vào `device_images`. [Nghiệm thu và bàn giao cho C](api-device.md#ban-giao-c)
- [x] **No10** Dùng lại điều kiện No9, loại trừ bản ghi đang sửa khi xét trùng. Kiểm tra thiết bị vẫn rảnh khi lưu. Giữ ảnh nếu không thay, cho đổi ảnh, bảo đảm còn ít nhất một ảnh.
- [ ] **No11** Ghép dữ liệu theo lượt mượn. Lọc mã/tên thiết bị và tên/email người mượn. Hiển thị phòng, thời gian dự kiến, thời điểm trả, ghi chú và ảnh đúng từng thời điểm. Tránh nhân đôi lượt khi có nhiều ảnh.
- [ ] **Kiểm tra** tạo thiết bị, thử sai tiền tố và mã trùng. Đối chiếu lịch sử với No17/18 của C trước và sau khi trả. Thiết bị hỏng phải biến mất khỏi No16.

### C · No7, No16–No18 — Loại thiết bị và mượn trả

Dữ liệu `device_types`, `devices`, `device_images`, `classrooms`, `users`, `transactions`, `transaction_images` · Dòng 680–754 và 1370–1529.

- [ ] **No7 · Admin** Nạp loại theo ID, kiểm tra như No6, loại trừ chính bản ghi khi xét trùng. Không đổi mã nếu loại đã có thiết bị. Kiểm tra giới hạn mới ở lần mượn tiếp theo.
- [ ] **No16 · User** Chỉ lấy `available_flag=1`. Tìm mã/tên/mô tả, lọc rảnh/đang mượn và “Thiết bị tôi đang mượn”. Hiện Mượn nếu rảnh, Trả nếu chính mình mượn, ẩn cả hai nếu người khác mượn. API kiểm tra session User hoạt động.
- [ ] **No17 · Form mượn** Hiển thị thiết bị, ảnh và số giờ tối đa. Người mượn lấy từ session, phòng phải tồn tại. Bắt buộc hai mốc thời gian hợp lệ, kết thúc sau bắt đầu và thời lượng không vượt `max_hours`. Ghi chú tùy chọn tối đa 1.000 ký tự và một ảnh bắt buộc.
- [ ] **No17 · Ghi DB** Trong transaction, khóa dòng thiết bị bằng `SELECT ... FOR UPDATE`, kiểm tra lại khả dụng và chưa có lượt mở. Ghi lượt và ảnh loại 1. Mỗi thiết bị chỉ có một lượt chưa trả, kể cả khi hai khoảng giờ dự kiến khác nhau.
- [ ] **No18 · Trả** Hiển thị thông tin lúc mượn ở chế độ chỉ đọc. Nhận ghi chú tùy chọn tối đa 1.000 ký tự và một ảnh bắt buộc. Trong transaction, chỉ cập nhật đúng ID lượt, đúng User và `returned_date IS NULL`. Dùng giờ server, kiểm tra số dòng cập nhật rồi lưu ảnh loại 2.
- [ ] **Cả hai thao tác** Lưu tệp ở `web/borrow`. Lỗi lưu ảnh thì rollback và dọn tệp vừa tạo. Hủy không ghi dữ liệu. Thành công tải lại No16. Lỗi hiển thị tại form và giữ dữ liệu để sửa.
- [ ] **Kiểm tra** chạy bốn trường hợp bắt buộc ở [bảng nghiệm thu](#test) ngay tại T4. Thử thêm phòng sai, thiếu ảnh, lỗi ghi tệp và thời lượng bằng đúng giới hạn.

### Chốt T4

- [ ] Ghép PHP và Vue, chạy lại chức năng T2 và demo luồng T4. Nộp mã nguồn tích hợp, SQL cập nhật, checklist A/B/C và danh sách lỗi còn lại. Các nghiệp vụ khó phải chạy được ở mốc này.

<a id="t5"></a>
## T5 — Cuối tuần 5 · 25% còn lại

### A · No15 — Hồ sơ giáo viên

- [ ] Dùng ID từ session. Email chỉ đọc. Sửa tên, giới thiệu và avatar theo giới hạn No13. Giữ ảnh khi không thay, dọn ảnh cũ khi thay thành công, cập nhật session và header.
- [ ] Form đổi mật khẩu riêng. Xác minh mật khẩu cũ, kiểm tra mật khẩu mới khác cũ, 8–32 ký tự có chữ và số, xác nhận khớp. Lưu hash, đổi ID phiên. Thử sai mật khẩu cũ và xác minh tài khoản khác không bị sửa.

### B · Tích hợp và kiểm thử lại

- [ ] B không có màn BB mới. Sửa lỗi phòng, thiết bị, ảnh và lịch sử. Đối chiếu một lượt đang mượn, một lượt quá hạn và một lượt đã trả giữa No11 và tổng quan của C. Kiểm tra bộ lọc, phân trang và lịch sử sau khi trả.

### C · Tổng quan hôm nay trên Home Admin

- [ ] Tích hợp vào khung của A bốn thẻ gồm thiết bị khả dụng/hỏng, đang mượn, quá hạn và lượt mượn hôm nay. Số quá hạn dẫn sang lịch sử No11.
- [ ] Lượt quá hạn phải chưa trả và có `end_transaction_plan < NOW()`. Hiện tối đa 5 lượt quá hạn lâu nhất trước, gồm mã và tên thiết bị, người mượn, phòng, hạn trả và thời gian quá hạn theo giờ/ngày. Thử trả một thiết bị quá hạn và đối chiếu lại số liệu.

<a id="nc"></a>
## T5 · Nâng cao tùy chọn

- [ ] **A · 1 điểm** Chạy `delete_inactive_users.php` bằng PHP CLI đầu mỗi giờ. Trong transaction chỉ xóa User trạng thái 0 tạo quá một ngày, kiểm tra lại điều kiện khi xóa. Sau commit dọn avatar. Ghi log và rollback khi lỗi. Thử tài khoản 25 giờ, tài khoản mới và tài khoản vừa kích hoạt.
- [ ] **B · No9 · 1 điểm** Hỗ trợ 1–10 ảnh thiết bị, ảnh có `sort_order` nhỏ nhất làm đại diện.
- [ ] **B · No10 · 1 điểm** Cho thêm và xóa từng ảnh. Kiểm tra tổng ảnh còn lại và mới từ 1–10, dọn đúng tệp.
- [ ] **B · No11 · 1 điểm** Xuất toàn bộ kết quả đúng bộ lọc và thứ tự qua `history_csv.php`, chỉ Admin. Tên `borrow_history_YYYYmmdd_His.csv`, UTF-8 BOM, dùng `fputcsv`, bảo vệ ô bắt đầu bằng dấu công thức.
- [ ] **C · No17 · 1 điểm** Popup mượn tại No16, nhận 1–5 ảnh. Gửi FormData, lỗi giữ popup, thành công đóng và cập nhật danh sách.
- [ ] **C · No18 · 1 điểm** Popup trả tại No16. Đặc tả đầy đủ cho phép 1–5 ảnh trả. Bảng phân công tính điểm NC No18 cho popup, không cộng riêng nhiều ảnh.
- [ ] **C · 2 điểm** Chạy `remind_overdue.php` bằng PHP CLI lúc 08:00 và 13:00. Chỉ lấy User hoạt động, lượt quá hạn có `reminded_at` rỗng hoặc cách hơn một ngày. Gom theo người mượn, gửi bằng hàm của A. Chỉ cập nhật thời điểm khi gửi thành công. Ghi lỗi và tiếp tục người sau. Chạy hai lần liên tiếp để kiểm tra không gửi lặp.

<a id="test"></a>
## Review chéo và nghiệm thu cuối kỳ

| Người kiểm tra | Phần được kiểm tra | Trọng tâm đề xuất |
|---|---|---|
| A | C | Giới hạn giờ, thao tác đồng thời, quyền trả, số liệu tổng quan |
| B | A | Phiên, khóa tài khoản, email thật, kích hoạt và reset |
| C | B | Mã loại, ảnh, xóa có điều kiện, lịch sử và bộ lọc |

**Quy trình Git đề xuất của nhóm** · Mỗi người dùng nhánh riêng. Nếu áp dụng yêu cầu hai phê duyệt, cả hai thành viên còn lại duyệt PR, trong đó người ở bảng trên kiểm tra chính. Xác nhận hai job `PHP and MariaDB` và `Vue build` chạy trên PR. Quy trình này tách biệt với yêu cầu review chéo của đề.

**Demo xuyên suốt** · Admin chọn loại và phòng, tạo thiết bị. Giáo viên mượn. Admin xem lịch sử và tổng quan. Giáo viên trả. Admin đối chiếu lại trạng thái, ảnh, thời gian và số lượt.

| Ca bắt buộc | Cách thực hiện | Điều kiện đạt |
|---|---|---|
| Mượn đồng thời | Hai giáo viên ở hai phiên cùng mượn một thiết bị rảnh | Chỉ một lần thành công và DB có đúng một lượt mở |
| Vượt giờ | Loại cho mượn 8 giờ, nhập 8 giờ 1 phút | Từ chối, không tạo giao dịch hay ảnh |
| Trả hộ | Giáo viên thứ hai thử trả lượt của người thứ nhất | Từ chối, lượt ban đầu vẫn mở |
| Trả lặp | Gửi lại thao tác trả cho lượt đã đóng | Từ chối, giữ nguyên thời điểm trả và ảnh lần đầu |

### Hồ sơ nộp T5

- [ ] Toàn bộ BB đã ghép và kiểm thử. Ghi rõ NC đã làm hoặc bỏ qua.
- [ ] Mã nguồn cuối, SQL và dữ liệu mẫu, hướng dẫn cài/chạy và tài khoản demo.
- [ ] Checklist BB/NC theo người, kết quả kiểm thử, báo cáo cuối kỳ và đóng góp từng thành viên.
- [ ] Demo luồng nghiệm thu và bốn trường hợp bắt buộc. Ghi nhận riêng ngày nộp và người nộp.
