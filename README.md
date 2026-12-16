# Đồng bộ đơn hàng và tồn kho đa kênh

Nạp đơn từ Shopee, TikTok Shop và website, trừ/cộng tồn ở 2 kho Hà Nội và
Hồ Chí Minh, xem kết quả trên web. Dùng Laravel 12, Blade, PostgreSQL.

- **Chạy thử:** https://dong-bo-don-ton-kho.onrender.com (tài khoản demo gửi trong email).
  Máy chủ miễn phí ngủ khi không có người dùng, lần mở đầu có thể chờ khoảng một phút.
- **Đặc tả yêu cầu (SRS):** [docs/SRS.md](docs/SRS.md), [bản soạn thảo trên Google Docs](https://docs.google.com/document/d/1iEyXgSkZpW2-ykdB5k50w0Il9cKkxkTAdEhCUh0uNL8/edit)
- **Thiết kế kỹ thuật:** [docs/DESIGN.md](docs/DESIGN.md)

## Kết quả với dữ liệu mẫu

**23 đơn bị từ chối** vì thiếu tồn, 12 lượt gửi trùng bị bỏ qua, 4 cặp (mã, kho) dưới mức tối thiểu
(SP005 HCM, SP005 HN, SP011 HCM, SP011 HN). Chưa đối chiếu với đáp án của công ty.

Tồn cuối kỳ:

| Mã | Sản phẩm | Hà Nội | Hồ Chí Minh |
|---|---|---:|---:|
| SP001 | Quạt điều hoà 40L | 18 | 24 |
| SP002 | Quạt điều hoà 60L | 36 | 16 |
| SP003 | Quạt đứng 5 cánh | 20 | 14 |
| SP004 | Quạt tháp | 24 | 36 |
| SP005 | Máy hút ẩm 12L | 0 | 0 |
| SP006 | Máy hút ẩm 20L | 39 | 39 |
| SP007 | Máy sưởi dầu 11 lá | 32 | 42 |
| SP008 | Máy sưởi gốm | 27 | 25 |
| SP009 | Nồi chiên không dầu 6L | 40 | 36 |
| SP010 | Nồi chiên không dầu 12L | 11 | 32 |
| SP011 | Bếp từ đôi | 0 | 0 |
| SP012 | Bếp từ đơn | 37 | 26 |
| SP013 | Máy lọc không khí | 30 | 11 |
| SP014 | Máy xay sinh tố | 19 | 16 |
| SP015 | Ấm siêu tốc 1.8L | 14 | 29 |
| SP016 | Nồi cơm điện 1.8L | 35 | 35 |
| SP017 | Máy hút bụi cầm tay | 20 | 24 |
| SP018 | Bàn là hơi nước | 16 | 15 |
| SP019 | Lò vi sóng 25L | 16 | 9 |
| SP020 | Máy làm sữa hạt | 18 | 31 |

Hai chương trình Python trong `verification`, không dùng code Laravel, cho cùng kết quả. Cả hai do AI viết.
Xem nhanh bằng `python verification/calc.py`; `make_expected.py` đã tạo ra [tests/expected.json](tests/expected.json)
để test so lại.

## Cách chạy

**Cần có:** PHP 8.2 trở lên đã bật `pdo_pgsql`, Composer, và Docker hoặc một dự án Supabase.
Với XAMPP: bỏ dấu `;` trước `extension=pdo_pgsql` trong `php.ini`.

1. Lấy mã nguồn, cài thư viện và tạo cấu hình:

   ```
   git clone https://github.com/phongsanwa/dong-bo-don-ton-kho.git
   cd dong-bo-don-ton-kho
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

2. Chuẩn bị database, chọn một trong hai:
   - **Trên máy (nên dùng):** `docker compose up -d`. `.env.example` đã điền sẵn kết nối này,
     nạp 250 lượt gửi mất khoảng 2 giây.
   - Supabase: điền kết nối **session pooler, cổng 5432** vào `.env` theo mẫu có sẵn trong file.
     Nạp từ Việt Nam lên Supabase ở châu Âu mất **khoảng 40 phút** do độ trễ mạng.

3. Tạo bảng, nạp dữ liệu và mở web:

   ```
   php artisan migrate --seed
   php artisan orders:import
   php artisan serve
   ```

4. Mở http://localhost:8000, đăng nhập bằng `DEMO_EMAIL` và `DEMO_PASSWORD` trong `.env`.

5. Chạy test:

   ```
   php artisan test
   ```

   Test luôn dùng database `dong_bo_test` trên máy (đặt trong `phpunit.xml`), không dùng database trong `.env`.
   `docker compose` đã tạo sẵn database này.

Nạp file đơn ở thư mục khác: `php artisan orders:import {thư mục}`. Chạy lại lệnh nạp không làm đổi tồn.

## Cách xử lý

- Mỗi kênh có một adapter trong `app/Channels` đưa đơn về một mẫu chung. Ba kênh được gộp lại, sắp theo thời gian.
- `app/Services/OrderProcessor.php` xử lý từng lượt gửi trong một transaction có khoá dòng tồn.
- **Đơn gửi trùng** chỉ trừ tồn một lần. **Thiếu bất kỳ dòng nào** thì từ chối cả đơn.
- **Huỷ/hoàn** cộng lại tồn một lần, chỉ khi đơn đã trừ tồn.
- Database có `CHECK (qty >= 0)` nên tồn không thể âm.

Sơ đồ và lý do thiết kế ở [docs/DESIGN.md](docs/DESIGN.md).

Giả định đáng chú ý, bản đầy đủ ở [SRS](docs/SRS.md#giả-định-và-quyết-định):

- Giờ đơn website không ghi múi giờ, coi là giờ Việt Nam (AS-01).
- Đơn đã bị từ chối mà gửi lại thì coi là bản trùng, không thử trừ tồn lại (AS-03).
- Huỷ/hoàn đến trước lượt tạo thì lưu đơn là đã huỷ/hoàn, không trừ tồn (AS-04).
- Doanh thu là giá bán × số lượng của đơn còn hiệu lực, tính vào ngày tạo đơn (AS-07).

## Triển khai

Web chạy trên Render từ `Dockerfile`, database ở Supabase. Khi triển khai: đặt `APP_KEY`, `APP_URL`, các biến `DB_*`,
`SESSION_DRIVER=database`, `CACHE_STORE=file`; **đổi `DEMO_PASSWORD`** trước khi chạy
`php artisan migrate --seed --force` và `php artisan orders:import`.

## Phần AI làm / phần tôi kiểm tra và sửa

Yêu cầu nằm ở [docs/SRS.md](docs/SRS.md), quy tắc cho AI ở [CLAUDE.md](CLAUDE.md). AI (Claude Code) làm
từng bước theo câu lệnh của tôi, trình diff, tôi duyệt rồi mới commit. SRS bản 1.0 được viết sau khi có bản chạy
đầu tiên, để đối chiếu lại với mã nguồn.

**Tôi làm:**

- Phân tích đề, chọn Laravel, viết SRS bản 1.0–1.1, quyết định quy tắc nghiệp vụ và quy tắc làm việc cho AI.
- Thiết kế từ đầu, trước khi AI viết code: luồng xử lý, mô hình dữ liệu và các quyết định chính. Bản hiện tại ở
  [DESIGN](docs/DESIGN.md).
- Xác định tình huống rủi ro cần kiểm tra: sai múi giờ, SP005 và SP011, đơn trùng, đơn bị từ chối rồi huỷ, BOM,
  giá dạng chuỗi, sự kiện đến sai thứ tự.
- Review code do AI viết: xem thay đổi trước khi duyệt commit; kiểm quy đổi múi giờ, từ chối cả đơn, chống trừ trùng,
  không cộng tồn khi huỷ đơn bị từ chối; rà `@csrf` ở form POST và truy vấn N+1; yêu cầu AI chứng minh test chạy
  song song và cố tình phá quy tắc để xem test có bắt được không.
- Cung cấp `calc.py` (do AI viết) làm nguồn đối chiếu thứ hai.
- Đề xuất trang Sự kiện bị bỏ qua.
- Tạo và cấu hình GitHub, Supabase, Render.
- Nghiệm thu trên bản chạy thử: đăng nhập, tìm kiếm, tốc độ tải 5 trang, khởi động lại máy chủ.

**AI làm:**

- Viết toàn bộ mã nguồn, giao diện, 177 test ([báo cáo](docs/unit-test.md)) và hai chương trình đối chiếu.
- Đối chiếu thiết kế của tôi với code, chỉ ra chỗ khác nhau, rồi soạn thành DESIGN và sơ đồ.
- Soạn README, CLAUDE.md, nội dung Facebook; cập nhật SRS 1.2–1.9 theo yêu cầu của tôi.
- Tìm ra lỗi đọc dữ liệu hỏng và đơn `5800000061` bị từ chối rồi mới huỷ.

**Lỗi đã sửa và chỗ đã kiểm tra:**

| Tình huống | Kết quả |
|---|---|
| Huỷ đến trước lượt tạo | Code cũ trừ tồn sai, đã sửa và thêm test (commit `84c4188`) |
| Cố tình phá quy tắc để thử test | Huỷ sau hoàn chưa có test, đã bổ sung |
| 23 đơn bị từ chối | 19 đơn có thêm mã còn đủ hàng nhưng không mã nào bị trừ tồn |
| Huỷ/hoàn đơn đã bị từ chối | Cả 5 đơn đều không cộng tồn |

## Tổng thời gian thực làm

Khoảng **5 giờ** tôi đọc, ra yêu cầu, review và kiểm tra.
