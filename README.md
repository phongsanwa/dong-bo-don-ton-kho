# Đồng bộ đơn hàng và tồn kho đa kênh

Nạp đơn từ Shopee, TikTok Shop và website, trừ/cộng tồn ở 2 kho Hà Nội và
Hồ Chí Minh, và hiển thị kết quả trên web. Laravel 12, Blade, PostgreSQL.

## Cài đặt

Cần PHP 8.2 trở lên, Composer và PostgreSQL. Bật `pdo_pgsql` trong `php.ini`
(với XAMPP: bỏ dấu `;` trước `extension=pdo_pgsql`), kiểm tra bằng `php -m`.

```
composer install
cp .env.example .env
php artisan key:generate
docker compose up -d
php artisan migrate --seed
php artisan orders:import
php artisan serve
```

Mở http://localhost:8000 và đăng nhập bằng `DEMO_EMAIL`, `DEMO_PASSWORD` trong `.env`.

`docker compose` tạo PostgreSQL trên máy. Nếu dùng Supabase thì bỏ qua lệnh đó và
điền phần Supabase trong `.env`. Dùng session pooler, cổng 5432.

## Nạp đơn

`php artisan orders:import {thư mục}` đọc `don_shopee.json`, `don_tiktok.json` và
`don_web.json`; không ghi thư mục thì dùng `database/data`. Lệnh đọc cả 3 file
rồi mới xử lý, vì chạy riêng từng kênh sẽ sai thứ tự thời gian và sai tồn.

Chạy lại lệnh không làm thay đổi tồn. Muốn làm lại từ đầu (xoá toàn bộ dữ liệu):
`php artisan migrate:fresh --seed`.

## Quy tắc nghiệp vụ và chỗ xử lý

| Quy tắc trong `DOC_TRUOC.md` | Chỗ xử lý | Test |
|---|---|---|
| 3 cấu trúc về một mẫu chung | `app/Channels` | `ChannelAdapterTest` |
| 1. Gộp 3 kênh theo thời gian | `ImportOrders::handle` | `SampleDataTest` |
| 2. Gửi trùng chỉ trừ một lần | `OrderProcessor::handleNew`, `UNIQUE (channel, external_id)` | `test_duplicate_order_takes_stock_once` |
| 3. Thiếu một dòng thì từ chối cả đơn, tồn không âm | `OrderProcessor::handleNew`, `CHECK (qty >= 0)` | `test_order_is_rejected_whole_when_one_line_is_short`, `test_database_refuses_negative_stock` |
| 4. Huỷ/hoàn cộng lại tồn, trừ đơn đã bị từ chối | `OrderProcessor::handleClose` | `test_cancel_and_return_restock_exactly_once`, `test_cancelling_a_rejected_order_does_not_restock` |
| 5. Cảnh báo theo từng mã tại từng kho | view `low_stock` | `test_alert_appears_below_minimum_per_warehouse` |

Mỗi lượt gửi được xử lý trong một transaction có khoá dòng tồn. `stock_movements`
ghi mọi lần tồn thay đổi, kể cả tồn đầu kỳ, nên cộng sổ luôn ra tồn hiện tại.

## Kết quả với dữ liệu mẫu

| | |
|---|---|
| Lượt gửi / số đơn | 250 / 210 |
| Đơn được nhận | 187, trong đó sau này 16 huỷ và 7 hoàn |
| Đơn bị từ chối | 23 |
| Lượt gửi trùng | 12 |
| Huỷ/hoàn đơn đã bị từ chối, không cộng tồn | 5 |
| Cảnh báo cuối kỳ | 4: SP005 và SP011 ở cả hai kho, đều còn 0 |

Tồn cuối kỳ của từng mã nằm trong `tests/Feature/SampleDataTest.php`. Các số này
khớp với một bản mô phỏng viết riêng, chưa được đối chiếu với đáp án của công ty.

## Cách hiểu những điểm đề bài không nói rõ

- Giờ trong file website không có múi giờ: hiểu là giờ Việt Nam.
- Hai lượt gửi trùng thời gian: xử lý Shopee, TikTok, rồi website.
- Cảnh báo là trạng thái hiện tại (tồn < tối thiểu). SP005 và SP011 đã dưới mức
  tối thiểu từ đầu kỳ, nên nếu chỉ bắt lúc tồn tụt qua ngưỡng thì sẽ bỏ sót.
- Đơn đã bị từ chối mà gửi lại thì vẫn bị từ chối, kể cả khi đã có thêm hàng.
- Huỷ/hoàn một đơn chưa từng nhận, trạng thái lạ, kho lạ hoặc mã lạ: không đổi
  tồn, ghi vào `import_log`.
- Doanh thu tính theo ngày đặt, không tính đơn bị từ chối, huỷ, hoàn.

Giới hạn: thứ tự thời gian chỉ đúng trong một lần nạp. Đơn cũ đến ở lần nạp sau
được xử lý sau các đơn đã nạp.

## Test

```
php artisan test
```

Test chạy trên database riêng `dong_bo_test` ở `127.0.0.1` (có sẵn khi dùng
`docker compose`) và không bao giờ dùng kết nối trong `.env`.

## Triển khai

1. Tạo dự án Supabase, điền kết nối vào `.env` trên máy và đổi `DEMO_PASSWORD`.
2. Chạy `php artisan migrate --seed --force`, rồi `php artisan orders:import`.
3. Tạo Web Service từ `Dockerfile` trên Render hoặc tương đương, đặt các biến:
   `APP_KEY` (lấy từ `php artisan key:generate --show`), `APP_URL`, `DB_CONNECTION`,
   `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_SSLMODE`,
   `SESSION_DRIVER=database`, `CACHE_STORE=file`.

Cloudflare Pages không chạy được PHP nên dùng host chạy Docker.
Mọi bảng đều bật RLS và không có policy, nên API công khai của Supabase không đọc
được dữ liệu; chỉ ứng dụng này truy cập được.

Đường dẫn web: _điền sau khi triển khai_

## Công cụ AI

Claude Code: phân tích đề bài, viết mã nguồn, test và tài liệu. Nội dung Facebook
và prompt tạo ảnh ở [docs/facebook.md](docs/facebook.md).
