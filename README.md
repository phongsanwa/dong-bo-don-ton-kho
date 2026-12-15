# Đồng bộ đơn hàng và tồn kho đa kênh

Nạp đơn từ Shopee, TikTok Shop và website, trừ/cộng tồn ở 2 kho Hà Nội và
Hồ Chí Minh, xem kết quả trên web. Dùng Laravel 12, Blade, PostgreSQL.

## Cách chạy

**Cần có:** PHP 8.2 trở lên đã bật `pdo_pgsql`, Composer, và Docker hoặc một dự án Supabase.
Với XAMPP: bỏ dấu `;` trước `extension=pdo_pgsql` trong `php.ini`.

1. Cài thư viện và tạo cấu hình:

   ```
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

2. Chuẩn bị database, chọn một trong hai:
   - Trên máy: `docker compose up -d`
   - Supabase: điền kết nối **session pooler, cổng 5432** vào `.env` theo mẫu có sẵn trong file

3. Tạo bảng, nạp dữ liệu và mở web:

   ```
   php artisan migrate --seed
   php artisan orders:import
   php artisan serve
   ```

4. Mở http://localhost:8000, đăng nhập bằng `DEMO_EMAIL` và `DEMO_PASSWORD` trong `.env`.

| Việc khác | Lệnh |
|---|---|
| Nạp file đơn ở thư mục khác | `php artisan orders:import {thư mục}` |
| Xoá hết và làm lại từ đầu | `php artisan migrate:fresh --seed` |
| Chạy test (cần database trên máy, không đụng tới `.env`) | `php artisan test` |

## Luồng chạy

```mermaid
flowchart TD
    A[san_pham.csv, ton_kho_dau_ky.csv] -->|migrate --seed| DB[(PostgreSQL)]
    B[3 file đơn JSON] -->|orders:import| C[Adapter từng kênh<br>đưa về một mẫu chung]
    C --> D[Gộp 3 kênh, sắp theo thời gian]
    D --> E[OrderProcessor<br>xử lý từng lượt gửi]
    E --> DB
    DB --> F[Trang web: tồn kho, đơn hàng,<br>đơn bị từ chối, cảnh báo, doanh thu]
```

`OrderProcessor` xử lý mỗi lượt gửi trong một transaction có khoá dòng tồn:

| Lượt gửi | Tình trạng đơn | Kết quả |
|---|---|---|
| Đơn mới | Chưa có, đủ tồn | Trừ tồn, lưu đơn |
| Đơn mới | Chưa có, thiếu bất kỳ dòng nào | Từ chối cả đơn, không trừ tồn |
| Đơn mới | Đã có | Bỏ qua, không trừ lần nữa |
| Huỷ/hoàn | Đã trừ tồn | Cộng lại tồn một lần |
| Huỷ/hoàn | Bị từ chối, đã huỷ/hoàn hoặc chưa từng có | Không cộng |

Mọi lượt gửi đều được ghi vào `import_log`, mọi lần tồn thay đổi ghi vào
`stock_movements`. Database có `CHECK (qty >= 0)` nên tồn không thể âm.
Chạy lại lệnh nạp không làm đổi tồn.

## Code nằm ở đâu

| Phần | Vị trí |
|---|---|
| Chuẩn hoá đơn từng kênh | `app/Channels` |
| Quy tắc trừ/cộng tồn | `app/Services/OrderProcessor.php` |
| Lệnh nạp đơn | `app/Console/Commands/ImportOrders.php` |
| Bảng, view cảnh báo và doanh thu | `database/migrations` |
| Trang web | `app/Http/Controllers`, `resources/views` |
| Test từng quy tắc và dữ liệu mẫu | `tests`, báo cáo ở [docs/unit-test.md](docs/unit-test.md) |

## Kết quả với dữ liệu mẫu

250 lượt gửi, 210 đơn: 187 đơn được nhận, **23 đơn bị từ chối**. Có 12 lượt gửi trùng,
23 đơn được cộng lại tồn (16 huỷ, 7 hoàn) và **4 cảnh báo**: SP005, SP011 ở cả hai kho.
Tồn cuối kỳ từng mã nằm trong `tests/Feature/SampleDataTest.php`. Số liệu khớp với một bản
mô phỏng viết riêng, chưa đối chiếu với đáp án của công ty.

## Cách hiểu những điểm đề không nói rõ

- Giờ trong file website là giờ Việt Nam.
- Cảnh báo là mọi mã đang dưới mức tối thiểu tại từng kho, kể cả mã đã thấp từ đầu kỳ.
- Đơn đã bị từ chối mà gửi lại thì vẫn bị từ chối.
- Trạng thái, kho hoặc mã lạ: không đổi tồn, ghi lỗi vào `import_log`.
- Doanh thu tính theo ngày đặt, không tính đơn bị từ chối, huỷ, hoàn.
- Thứ tự thời gian chỉ đúng trong một lần nạp; đơn cũ đến ở lần sau được xử lý sau.

## Triển khai

1. Trên máy: điền Supabase vào `.env`, **đổi `DEMO_PASSWORD`**, rồi chạy
   `php artisan migrate --seed --force` và `php artisan orders:import`.
2. Trên Render hoặc host chạy Docker: tạo Web Service từ `Dockerfile`, đặt `APP_KEY`, `APP_URL`,
   các biến `DB_*`, `SESSION_DRIVER=database`, `CACHE_STORE=file`.

Đường dẫn web: _điền sau khi triển khai_

## Công cụ AI

Claude Code: phân tích đề, viết mã nguồn, test và tài liệu. Nội dung Facebook và prompt tạo
ảnh ở [docs/facebook.md](docs/facebook.md).
